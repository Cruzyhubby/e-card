import { useCallback, useEffect, useState } from 'react';
import {
  Copy,
  KeyRound,
  MessageCircle,
  Plus,
  RefreshCw,
  ShieldCheck,
  Trash2,
  Wifi,
  WifiOff,
} from 'lucide-react';
import Badge from '../ui/Badge';
import { Input } from '../ui/Field';
import { api } from '../../lib/api';
import { useToast } from '../../context/ToastContext';
import { cn } from '../../lib/utils';

const apiBase = (() => {
  const env = (import.meta.env.VITE_API_URL || '').trim().replace(/\/+$/, '').replace(/\/api$/, '');
  return env || window.location.origin;
})();

const statusTone = (status) => {
  if (status === 'verified') return 'emerald';
  if (status === 'valid_limited') return 'gold';
  return 'rose';
};

const statusLabel = (status) => {
  if (status === 'verified') return 'Verified';
  if (status === 'valid_limited') return 'Send-only token';
  if (status === 'invalid_token') return 'Token expired';
  if (status === 'account_unavailable') return 'Account unavailable';
  return 'Check failed';
};

export default function WhatsAppApiPanel() {
  const toast = useToast();
  const [verifying, setVerifying] = useState(false);
  const [verification, setVerification] = useState(null);
  const [testNumber, setTestNumber] = useState('');
  const [testing, setTesting] = useState(false);
  const [testResult, setTestResult] = useState(null);

  const [clients, setClients] = useState([]);
  const [loadingClients, setLoadingClients] = useState(true);
  const [name, setName] = useState('');
  const [creating, setCreating] = useState(false);
  const [newKey, setNewKey] = useState('');
  const [revoking, setRevoking] = useState(null);

  const loadClients = useCallback(async () => {
    setLoadingClients(true);
    try {
      const payload = await api.admin.apiClients.list();
      setClients(payload.clients || []);
    } catch (error) {
      toast.error('Could not load API clients', error.message);
    } finally {
      setLoadingClients(false);
    }
  }, [toast]);

  useEffect(() => {
    loadClients();
  }, [loadClients]);

  const verify = async () => {
    setVerifying(true);
    setVerification(null);
    try {
      const payload = await api.admin.whatsapp.verify();
      setVerification(payload.result);
      if (payload.result?.ok) {
        toast.success('WhatsApp connection checked', payload.result.message);
      } else {
        toast.error('WhatsApp connection failed', payload.result?.message || 'Check the saved token.');
      }
    } catch (error) {
      setVerification({ ok: false, status: 'error', message: error.message });
      toast.error('Could not verify WhatsApp', error.message);
    } finally {
      setVerifying(false);
    }
  };

  const sendTest = async () => {
    if (!testNumber.trim()) return;
    setTesting(true);
    setTestResult(null);
    try {
      const payload = await api.admin.whatsapp.test(testNumber);
      setTestResult({ ok: true, detail: `Sent · ${payload.id || 'accepted by Meta'}` });
      toast.success('Test message sent', 'Check the recipient phone.');
    } catch (error) {
      setTestResult({ ok: false, detail: error.message });
      toast.error('Test message failed', error.message);
    } finally {
      setTesting(false);
    }
  };

  const createClient = async () => {
    if (name.trim().length < 2) return;
    setCreating(true);
    try {
      const payload = await api.admin.apiClients.create(name);
      setNewKey(payload.key);
      setName('');
      await loadClients();
      toast.success('API key created', 'Copy it now — it is shown only once.');
    } catch (error) {
      toast.error('Could not create API key', error.message);
    } finally {
      setCreating(false);
    }
  };

  const revoke = async (client) => {
    if (!window.confirm(`Revoke the key for "${client.name}"? Requests using it stop immediately.`)) {
      return;
    }
    setRevoking(client.id);
    try {
      await api.admin.apiClients.revoke(client.id);
      await loadClients();
      toast.success('API key revoked', client.name);
    } catch (error) {
      toast.error('Could not revoke key', error.message);
    } finally {
      setRevoking(null);
    }
  };

  const copyKey = async () => {
    try {
      await navigator.clipboard.writeText(newKey);
      toast.success('Copied', 'API key copied to the clipboard.');
    } catch {
      toast.error('Copy failed', 'Select the key and copy it manually.');
    }
  };

  return (
    <div className="space-y-5">
      <section className="panel overflow-hidden">
        <div className="flex items-start justify-between gap-3 border-b border-white/[0.06] px-5 py-4">
          <div className="flex items-start gap-3">
            <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-emerald-400/20 bg-emerald-500/10 text-emerald-300">
              <MessageCircle className="h-4 w-4" />
            </span>
            <div>
              <h2 className="text-sm font-bold text-white">WhatsApp connection</h2>
              <p className="mt-0.5 text-[11px] leading-relaxed text-slate-500">
                Checks the saved token against Meta without sending a message. The token itself never leaves the
                server.
              </p>
            </div>
          </div>
          <button type="button" onClick={verify} className="btn-secondary shrink-0 !px-2.5 !py-2 text-[11px]" disabled={verifying}>
            <RefreshCw className={cn('h-3.5 w-3.5', verifying && 'animate-spin')} />
            {verifying ? 'Checking…' : 'Verify'}
          </button>
        </div>
        <div className="space-y-3 p-5">
          {verification ? (
            <div
              className={cn(
                'rounded-xl border p-3.5 text-xs',
                verification.ok
                  ? 'border-emerald-400/20 bg-emerald-500/[0.07] text-emerald-200'
                  : 'border-rose-400/20 bg-rose-500/[0.07] text-rose-200',
              )}
            >
              <div className="flex items-center gap-2">
                {verification.ok ? <Wifi className="h-4 w-4" /> : <WifiOff className="h-4 w-4" />}
                <Badge tone={statusTone(verification.status)}>{statusLabel(verification.status)}</Badge>
                {verification.api_code ? (
                  <span className="font-mono text-[10px] text-slate-400">code {verification.api_code}</span>
                ) : null}
              </div>
              <p className="mt-2 break-words">{verification.message}</p>
              {verification.display_phone_number ? (
                <p className="mt-1 text-[11px] text-slate-300">
                  {verification.verified_name} · {verification.display_phone_number}
                  {verification.quality_rating ? ` · quality ${verification.quality_rating}` : ''}
                </p>
              ) : null}
            </div>
          ) : (
            <p className="text-[11px] text-slate-500">
              Run a check after saving the token. Expired Meta tokens surface here as code 190.
            </p>
          )}

          <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
            <Input
              value={testNumber}
              onChange={(event) => setTestNumber(event.target.value)}
              onKeyDown={(event) => {
                if (event.key === 'Enter') sendTest();
              }}
              placeholder="Test recipient, e.g. 0712 345 678"
              autoComplete="off"
              className="flex-1"
            />
            <button
              type="button"
              onClick={sendTest}
              className="btn-secondary shrink-0 !px-3 !py-2 text-[11px]"
              disabled={testing || !testNumber}
            >
              {testing ? 'Sending…' : 'Send test text'}
            </button>
          </div>
          <p className="text-[10px] leading-relaxed text-slate-600">
            Test texts only arrive if the number has messaged this WhatsApp number in the last 24 hours, or is on the
            Meta test list. Cold invitations use the approved template instead.
          </p>
          {testResult ? (
            <p className={cn('break-words text-[11px]', testResult.ok ? 'text-emerald-300' : 'text-rose-300')}>
              {testResult.detail}
            </p>
          ) : null}
        </div>
      </section>

      <section className="panel overflow-hidden">
        <div className="flex items-start gap-3 border-b border-white/[0.06] px-5 py-4">
          <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-accent-400/20 bg-accent-500/10 text-accent-300">
            <KeyRound className="h-4 w-4" />
          </span>
          <div>
            <h2 className="text-sm font-bold text-white">WhatsApp API clients</h2>
            <p className="mt-0.5 text-[11px] leading-relaxed text-slate-500">
              Let your booking system or automations send through Fahari with an hashed API key. Keys are shown once
              and can be revoked instantly.
            </p>
          </div>
        </div>
        <div className="space-y-4 p-5">
          <div className="rounded-xl border border-white/[0.07] bg-white/[0.02] p-3.5">
            <p className="text-[10px] uppercase tracking-[0.12em] text-slate-600">Endpoint</p>
            <p className="mt-1 break-all font-mono text-xs text-slate-300">POST {apiBase}/api/whatsapp/messages</p>
            <p className="mt-1 text-[10px] text-slate-500">
              Header: <span className="font-mono text-slate-400">X-Api-Key: fh_live_…</span> · optional{' '}
              <span className="font-mono text-slate-400">Idempotency-Key</span> · JSON body with{' '}
              <span className="font-mono text-slate-400">to</span> plus <span className="font-mono text-slate-400">text</span> or{' '}
              <span className="font-mono text-slate-400">template</span>.
            </p>
          </div>

          <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
            <Input
              value={name}
              onChange={(event) => setName(event.target.value)}
              onKeyDown={(event) => {
                if (event.key === 'Enter') createClient();
              }}
              placeholder="Client name, e.g. Booking system"
              autoComplete="off"
              maxLength={100}
              className="flex-1"
            />
            <button
              type="button"
              onClick={createClient}
              className="btn-primary shrink-0 !px-3 !py-2 text-[11px]"
              disabled={creating || name.trim().length < 2}
            >
              <Plus className="h-3.5 w-3.5" />
              {creating ? 'Creating…' : 'Create key'}
            </button>
          </div>

          {newKey ? (
            <div className="rounded-xl border border-gold/30 bg-gold/[0.06] p-3.5">
              <p className="flex items-center gap-1.5 text-[11px] font-semibold text-gold">
                <ShieldCheck className="h-3.5 w-3.5" />
                Copy this key now — it will not be shown again.
              </p>
              <div className="mt-2 flex items-center gap-2">
                <code className="min-w-0 flex-1 break-all rounded-lg border border-white/[0.08] bg-ink-950/70 px-2.5 py-2 font-mono text-[11px] text-slate-200">
                  {newKey}
                </code>
                <button type="button" onClick={copyKey} className="btn-secondary shrink-0 !px-2.5 !py-2 text-[11px]">
                  <Copy className="h-3.5 w-3.5" />
                  Copy
                </button>
              </div>
              <button
                type="button"
                onClick={() => setNewKey('')}
                className="mt-2 text-[10px] text-slate-500 underline-offset-2 hover:text-slate-300 hover:underline"
              >
                I have saved it
              </button>
            </div>
          ) : null}

          {loadingClients ? (
            <p className="text-[11px] text-slate-500">Loading keys…</p>
          ) : clients.length === 0 ? (
            <p className="text-[11px] text-slate-500">No API clients yet. Create one to connect another system.</p>
          ) : (
            <div className="space-y-2">
              {clients.map((client) => (
                <div
                  key={client.id}
                  className="flex flex-col gap-2 rounded-xl border border-white/[0.07] bg-white/[0.02] px-3.5 py-3 sm:flex-row sm:items-center sm:justify-between"
                >
                  <div className="min-w-0">
                    <p className="flex items-center gap-2 text-xs font-semibold text-slate-200">
                      {client.name}
                      <Badge tone={client.active ? 'emerald' : 'slate'}>{client.active ? 'Active' : 'Revoked'}</Badge>
                    </p>
                    <p className="mt-0.5 font-mono text-[10px] text-slate-500">
                      {client.key_prefix}… · last used {client.last_used_at ? new Date(client.last_used_at).toLocaleString() : 'never'}
                    </p>
                  </div>
                  {client.active ? (
                    <button
                      type="button"
                      onClick={() => revoke(client)}
                      className="btn-secondary shrink-0 !border-rose-400/20 !px-2.5 !py-2 text-[11px] !text-rose-300"
                      disabled={revoking === client.id}
                    >
                      <Trash2 className="h-3.5 w-3.5" />
                      {revoking === client.id ? 'Revoking…' : 'Revoke'}
                    </button>
                  ) : null}
                </div>
              ))}
            </div>
          )}
        </div>
      </section>
    </div>
  );
}
