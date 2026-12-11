import { useCallback, useEffect, useState } from 'react';
import { RefreshCw, Smartphone } from 'lucide-react';
import Badge from './ui/Badge';
import { api } from '../lib/api';
import { cn } from '../lib/utils';

export default function SmsBalanceCard({ className }) {
  const [loading, setLoading] = useState(true);
  const [data, setData] = useState(null);
  const [error, setError] = useState('');

  const load = useCallback(async (fresh = false) => {
    setLoading(true);
    setError('');
    try {
      const payload = await api.messaging.smsBalance(fresh);
      setData(payload);
    } catch (apiError) {
      setData(null);
      setError(apiError.message || 'Unable to load the SMS balance.');
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    load();
  }, [load]);

  const ready = Boolean(data?.ok) && typeof data?.total_sms === 'number';
  const remaining = ready ? data.total_sms : null;
  const updated = data?.fetched_at
    ? new Date(data.fetched_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })
    : null;

  return (
    <section className={cn('panel p-5', className)}>
      <div className="flex items-start justify-between gap-3">
        <div className="flex items-start gap-3">
          <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-gold/20 bg-gold/10 text-gold">
            <Smartphone className="h-4 w-4" />
          </span>
          <div>
            <p className="text-[10px] font-bold uppercase tracking-[0.16em] text-slate-500">SMS balance</p>
            <p className="mt-0.5 text-[11px] text-slate-500">Kilakona gateway · shared by every dispatch</p>
          </div>
        </div>
        <button
          type="button"
          onClick={() => load(true)}
          disabled={loading}
          aria-label="Refresh SMS balance"
          className="shrink-0 rounded-lg border border-white/[0.08] bg-white/[0.03] p-2 text-slate-400 transition hover:border-white/[0.14] hover:text-white disabled:opacity-50"
        >
          <RefreshCw className={cn('h-3.5 w-3.5', loading && 'animate-spin')} />
        </button>
      </div>

      <div className="mt-4">
        {loading && !data ? (
          <p className="py-2 text-xs text-slate-500">Checking balance…</p>
        ) : ready ? (
          <>
            <div className="flex flex-wrap items-end justify-between gap-3">
              <p className="text-[34px] font-bold leading-none tracking-[-0.03em] text-white">
                {new Intl.NumberFormat('en-US').format(remaining)}
              </p>
              <Badge tone={remaining > 0 ? 'emerald' : 'rose'} dot>
                {remaining > 0 ? 'SMS available' : 'Empty'}
              </Badge>
            </div>
            <p className="mt-2 text-[10px] leading-relaxed text-slate-500">
              {remaining > 0
                ? `Enough for about ${new Intl.NumberFormat('en-US').format(remaining)} one-page invitations.`
                : 'Top up with Kilakona before sending invitations by SMS.'}
              {updated ? ` Updated ${updated}.` : ''}
            </p>
          </>
        ) : (
          <p className="rounded-xl border border-amber-400/20 bg-amber-500/[0.07] px-3.5 py-2.5 text-[11px] leading-relaxed text-amber-100/80">
            {error || data?.message || 'Balance unavailable right now.'}
          </p>
        )}
      </div>
    </section>
  );
}
