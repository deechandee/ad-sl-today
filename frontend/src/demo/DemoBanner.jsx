import { useNavigate } from 'react-router-dom';
import { useAuth } from '../context/AuthContext';
import { DEMO_ACCOUNTS } from './demoAccounts';

/** Shown only in the portfolio demo: explains the sandbox and offers one-tap logins. */
export default function DemoBanner() {
  const { isAuthenticated, login } = useAuth();
  const navigate = useNavigate();

  const tryAs = async (role) => {
    await login(DEMO_ACCOUNTS[role].email, DEMO_ACCOUNTS[role].password);
    navigate(role === 'admin' ? '/admin' : '/dashboard');
  };

  return (
    <div className="flex flex-wrap items-center justify-center gap-x-3 gap-y-2 border-b border-border bg-surface px-4 py-2 text-center text-xs text-ink-light">
      <p>
        <strong>Portfolio demo</strong> — sample data, saved only in your browser. No real ads or payments.
      </p>
      {!isAuthenticated && (
        <span className="flex gap-2">
          <button type="button" onClick={() => tryAs('user')} className="btn-secondary btn-sm">
            Try as user
          </button>
          <button type="button" onClick={() => tryAs('admin')} className="btn-primary btn-sm">
            Try as admin
          </button>
        </span>
      )}
    </div>
  );
}
