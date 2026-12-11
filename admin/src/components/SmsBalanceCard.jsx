import { useCallback, useEffect, useState } from 'react';
import { RefreshCw, Smartphone } from 'lucide-react';
import Badge from './ui/Badge';
import { api } from '../lib/api';
import { cn, formatNumber } from '../lib/utils';

function useSmsBalance() {
  const [loading, setLoading] = useState(true);
  const [data, setData] = useState(null);
  const [error, setError] = useState('');

  const refresh = useCallback(async (fresh = false) => {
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
    refresh();
  }, [refresh]);

  const ready = Boolean(data?.ok) && typeof data?.total_sms === 'number';

  return { loading, data, error, ready, remaining: ready ? data.total_sms : null, refresh };
}

export function SmsBalancePill({ className }) {
  const { loading, data, error, ready, remaining, refresh } = useSmsBalance();

  return (
    <button
      type="button"
      onClick={() => refresh(true)}
      disabled={loading}
      title={error || data?.message || 'Kilakona SMS balance — click to refresh'}
      className={cn(
        'inline-flex shrink-0 items-center gap-2 rounded-full border px-3 py-1.5 text-[11px] font-semibold transition disabled:opacity-60',
        ready && remaining > 0
          ? 'border-gold/25 bg-gold/[0.08] text-gold hover:border-gold/40'
          : ready
            ? 'border-amber-400/25 bg-amber-500/10 text-amber-200 hover:border-amber-400/40'
            : 'border-white/[0.08] bg-white/[0.03] text-slate-400 hover:border-white/[0.14] hover:text-slate-200',
        className,
      )}
    >
      <Smartphone className="h-3.5 w-3.5" aria-hidden="true" />
      {loading && !data ? (
        'Checking SMS…'
      ) : ready ? (
        <>
          <span className="text-[13px] font-bold text-white">{formatNumber(remaining)}</span>
          {remaining > 0 ? 'SMS left' : 'SMS left · top up'}
        </>
      ) : (
        'SMS balance n/a'
      )}
      <RefreshCw className={cn('h-3 w-3 opacity-60', loading && 'animate-spin')} aria-hidden="true" />
    </button>
  );
}

export default function SmsBalanceCard({ className }) {
  const { loading, data, error, ready, remaining, refresh } = useSmsBalance();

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
          onClick={() => refresh(true)}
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
                {formatNumber(remaining)}
              </p>
              <Badge tone={remaining > 0 ? 'emerald' : 'rose'} dot>
                {remaining > 0 ? 'SMS available' : 'Empty'}
              </Badge>
            </div>
            <p className="mt-2 text-[10px] leading-relaxed text-slate-500">
              {remaining > 0
                ? `Enough for about ${formatNumber(remaining)} one-page invitations.`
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
