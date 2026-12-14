import { AGENT_WHATSAPP_NUMBER } from '../config';
import { toWhatsAppDigits } from './phone';

// wa.me deep link to the agent's WhatsApp, optionally with a pre-filled message.
export function agentWhatsAppLink(message) {
  const base = `https://wa.me/${toWhatsAppDigits(AGENT_WHATSAPP_NUMBER)}`;
  return message ? `${base}?text=${encodeURIComponent(message)}` : base;
}
