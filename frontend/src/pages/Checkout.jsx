import { useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { startCheckout } from '../api/checkout';
import Alert from '../components/Alert';
import Spinner from '../components/Spinner';
import StatusBadge from '../components/StatusBadge';
import WhatsAppIcon from '../components/WhatsAppIcon';
import { AGENT_WHATSAPP_NUMBER } from '../config';
import { agentWhatsAppLink } from '../utils/agent';
import { getErrorMessage } from '../utils/errors';

export default function Checkout() {
  const { adId } = useParams();
  const [order, setOrder] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [copied, setCopied] = useState(false);

  useEffect(() => {
    let active = true;
    setLoading(true);
    setError('');
    // Idempotent — safe to call again on refresh/direct link even if this
    // ad's checkout was already started.
    startCheckout(adId)
      .then((data) => {
        if (!active) return;
        setOrder(data.order);
      })
      .catch((err) => {
        if (active) setError(getErrorMessage(err));
      })
      .finally(() => {
        if (active) setLoading(false);
      });
    return () => {
      active = false;
    };
  }, [adId]);

  const handleCopyCode = async () => {
    if (!order) return;
    await navigator.clipboard.writeText(order.userCode);
    setCopied(true);
    setTimeout(() => setCopied(false), 2000);
  };

  if (loading) {
    return (
      <div className="flex justify-center py-20">
        <Spinner />
      </div>
    );
  }

  if (error || !order) {
    return (
      <div className="mx-auto max-w-lg py-10">
        <Alert variant="error">{error || 'Checkout විස්තර පූරණය කළ නොහැක.'}</Alert>
        <Link to="/" className="mt-4 inline-block font-medium text-primary hover:underline">
          &larr; මුල් පිටුවට
        </Link>
      </div>
    );
  }

  const levelLine =
    order.price != null && order.adLevelName
      ? ` දැන්වීම් මට්ටම: ${order.adLevelName} (රු. ${order.price}).`
      : '';
  const message = `ආයුබෝවන්, මම AD SL Today හි දැන්වීමක් පළ කළා. මගේ පරිශීලක කේතය: ${order.userCode}.${levelLine} ගෙවීම් සඳහා බැංකු ගිණුම් විස්තර එවන්න.`;
  const whatsappLink = agentWhatsAppLink(message);
  const isConfirmed = order.status === 'confirmed';

  return (
    <div className="mx-auto max-w-xl space-y-6 pb-6">
      <div>
        <h1 className="text-xl font-bold text-ink">Checkout — ගෙවීම සම්පූර්ණ කරන්න</h1>
        <p className="mt-1 flex items-center gap-2 text-sm text-gray-500">
          තත්ත්වය: <StatusBadge status={isConfirmed ? 'confirmed' : 'pending_payment'} />
        </p>
        {!isConfirmed && (
          <p className="mt-2 text-sm text-gray-600">
            ඔබගේ දැන්වීම ලැබුණා. ගෙවීම තහවුරු වී අනුමත වන තුරු එය Pending තත්ත්වයේ පවතී.
          </p>
        )}
      </div>

      {/* User code: the single most important piece of info on this page. */}
      <div className="space-y-3 rounded-lg border-2 border-dashed border-primary bg-primary/5 p-5 text-center">
        <p className="text-sm font-medium text-ink-light">
          ඔබගේ අනන්‍ය පරිශීලක කේතය &mdash; ඒජන්ට්ට සහ රිසිට් පත සමඟ මෙය සඳහන් කරන්න
        </p>
        <p className="select-all break-all rounded-md bg-white py-3 font-mono text-3xl font-extrabold tracking-[0.2em] text-primary shadow-inner sm:text-4xl">
          {order.userCode}
        </p>
        <button
          type="button"
          onClick={handleCopyCode}
          aria-live="polite"
          className={copied ? 'btn-success mx-auto' : 'btn-outline mx-auto'}
        >
          {copied ? (
            <>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" className="h-4 w-4" aria-hidden="true">
                <path strokeLinecap="round" strokeLinejoin="round" d="M5 13l4 4L19 7" />
              </svg>
              පිටපත් කළා!
            </>
          ) : (
            <>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" className="h-4 w-4" aria-hidden="true">
                <rect x="9" y="9" width="11" height="11" rx="1.5" />
                <path d="M5 15H4a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v1" />
              </svg>
              කේතය පිටපත් කරන්න
            </>
          )}
        </button>
        {order.price != null && order.adLevelName && (
          <p className="border-t border-dashed border-primary/30 pt-3 text-sm font-semibold text-ink">
            දැන්වීම් මට්ටම: {order.adLevelName} &mdash; රු. {order.price}
          </p>
        )}
      </div>

      {/* The clear next step. */}
      {/* whitespace-normal + text-center override .btn-success's default
          whitespace-nowrap — this Sinhala label is long enough to risk
          overflowing a 360px-wide screen otherwise, so let it wrap to two
          lines instead. */}
      <div className="space-y-2">
        <a
          href={whatsappLink}
          target="_blank"
          rel="noopener noreferrer"
          className="btn-success w-full whitespace-normal text-center text-base leading-snug"
        >
          <WhatsAppIcon />
          Contact Agent &mdash; WhatsApp හරහා ඒජන්ට් සමඟ සම්බන්ධ වන්න
        </a>
        <p className="text-center text-xs text-gray-500">
          බොත්තම ක්‍රියා නොකරන්නේ නම් WhatsApp අංකය: {AGENT_WHATSAPP_NUMBER}
        </p>
      </div>

      <div className="space-y-2 rounded-lg border border-border bg-surface-muted/60 p-5 text-sm text-gray-600">
        <h2 className="text-sm font-semibold uppercase tracking-wide text-gray-500">
          මින් පසු සිදුවන්නේ කුමක්ද?
        </h2>
        <ol className="list-decimal space-y-1.5 pl-5">
          <li>
            ඉහත <span className="font-medium text-ink">Contact Agent</span> බොත්තම ඔබා WhatsApp හරහා
            ඒජන්ට් සමඟ සම්බන්ධ වන්න (ඔබගේ පරිශීලක කේතය ස්වයංක්‍රීයව ඇතුළත් වේ).
          </li>
          <li>ඒජන්ට් ඔබට බැංකු ගිණුම් විස්තර එවනු ඇත — එම ගිණුමට දැන්වීම් ගාස්තුව ට්‍රාන්ස්ෆර් කරන්න.</li>
          <li>ගෙවීම් රිසිට් පත (payment slip) සහ ඔබගේ පරිශීලක කේතය එම WhatsApp chat එකටම එවන්න.</li>
          <li>
            අපගේ කණ්ඩායම ඔබගේ ගෙවීම තහවුරු කර දැන්වීම අනුමත කරනු ඇත. අනුමත වූ පසු ඔබගේ දැන්වීම
            ප්‍රසිද්ධියේ පළ වේ.
          </li>
        </ol>
      </div>

      <Link to="/" className="inline-block text-sm font-medium text-primary hover:underline">
        &larr; මුල් පිටුවට
      </Link>
    </div>
  );
}
