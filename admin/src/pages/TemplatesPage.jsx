import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import {
  Image as ImageIcon,
  LayoutTemplate,
  PencilLine,
  RefreshCw,
  Search,
  Trash2,
  Upload,
} from 'lucide-react';
import Badge from '../components/ui/Badge';
import ConfirmDialog from '../components/ui/ConfirmDialog';
import EmptyState from '../components/ui/EmptyState';
import { Field, Input, Select } from '../components/ui/Field';
import Modal from '../components/ui/Modal';
import { PageLoader } from '../components/ui/Skeleton';
import { useToast } from '../context/ToastContext';
import { api } from '../lib/api';
import { categoryByValue, EVENT_CATEGORIES } from '../lib/constants';
import { cn, formatDate } from '../lib/utils';

const ACCEPT = '.svg,.png,.jpg,.jpeg,image/svg+xml,image/png,image/jpeg';

export default function TemplatesPage() {
  const toast = useToast();
  const [templates, setTemplates] = useState([]);
  const [categories, setCategories] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [search, setSearch] = useState('');
  const [category, setCategory] = useState('all');

  const [uploadOpen, setUploadOpen] = useState(false);
  const [uploadForm, setUploadForm] = useState({ name: '', category: 'wedding' });
  const [uploadFile, setUploadFile] = useState(null);
  const [uploadError, setUploadError] = useState('');
  const [uploading, setUploading] = useState(false);

  const [editOpen, setEditOpen] = useState(false);
  const [editTemplate, setEditTemplate] = useState(null);
  const [editForm, setEditForm] = useState({ name: '', category: 'wedding' });
  const [editFile, setEditFile] = useState(null);
  const [editError, setEditError] = useState('');
  const [editSaving, setEditSaving] = useState(false);

  const [confirm, setConfirm] = useState(null);
  const [confirmBusy, setConfirmBusy] = useState(false);

  const uploadInput = useRef(null);
  const editInput = useRef(null);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const payload = await api.templates.list();
      setTemplates(payload?.data ?? []);
      setCategories(payload?.categories ?? []);
      setError('');
    } catch (apiError) {
      setError(apiError.message || 'Unable to load the template library.');
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    load();
  }, [load]);

  const mine = templates.filter((template) => template.owned);

  const filtered = useMemo(() => {
    const query = search.trim().toLowerCase();
    return templates.filter((template) => {
      if (category !== 'all' && template.category !== category) return false;
      if (!query) return true;
      return [template.name, template.owner, template.original_name].some((value) =>
        String(value || '').toLowerCase().includes(query),
      );
    });
  }, [templates, search, category]);

  const resetUpload = () => {
    setUploadForm({ name: '', category: 'wedding' });
    setUploadFile(null);
    setUploadError('');
    if (uploadInput.current) uploadInput.current.value = '';
  };

  const openUpload = () => {
    resetUpload();
    setUploadOpen(true);
  };

  const submitUpload = async (submitEvent) => {
    submitEvent.preventDefault();
    if (!uploadFile) {
      setUploadError('Choose an SVG, PNG, or JPG design to upload.');
      return;
    }
    setUploading(true);
    setUploadError('');
    try {
      const form = new FormData();
      form.append('name', uploadForm.name.trim());
      form.append('category', uploadForm.category);
      form.append('file', uploadFile);
      await api.templates.create(form);
      toast.success('Sample template added', 'Every organizer can now use it from the e-card studio library.');
      setUploadOpen(false);
      resetUpload();
      load();
    } catch (apiError) {
      setUploadError(apiError.message || 'Could not upload the template.');
    } finally {
      setUploading(false);
    }
  };

  const openEdit = (template) => {
    setEditTemplate(template);
    setEditForm({ name: template.name || '', category: template.category || 'wedding' });
    setEditFile(null);
    setEditError('');
    setEditOpen(true);
  };

  const submitEdit = async (submitEvent) => {
    submitEvent.preventDefault();
    if (!editTemplate) return;
    setEditSaving(true);
    setEditError('');
    try {
      const form = new FormData();
      form.append('name', editForm.name.trim());
      form.append('category', editForm.category);
      if (editFile) form.append('file', editFile);
      await api.templates.update(editTemplate.id, form);
      toast.success('Template updated', 'The new details are live in the shared library.');
      setEditOpen(false);
      setEditTemplate(null);
      if (editInput.current) editInput.current.value = '';
      load();
    } catch (apiError) {
      setEditError(apiError.message || 'Could not update the template.');
    } finally {
      setEditSaving(false);
    }
  };

  const confirmDelete = async () => {
    if (!confirm) return;
    setConfirmBusy(true);
    try {
      await api.templates.remove(confirm.id);
      toast.success('Template removed', `"${confirm.name}" was deleted from the shared library.`);
      setConfirm(null);
      load();
    } catch (apiError) {
      toast.error('Could not remove the template', apiError.message);
    } finally {
      setConfirmBusy(false);
    }
  };

  if (loading) return <PageLoader label="Loading sample templates" />;

  return (
    <div className="space-y-6">
      <section className="flex flex-col gap-5 sm:flex-row sm:items-end sm:justify-between">
        <div>
          <p className="flex items-center gap-2 text-[11px] font-semibold uppercase tracking-[0.16em] text-slate-500">
            <span className="h-1.5 w-1.5 rounded-full bg-accent-400" />
            Shared design library
          </p>
          <h1 className="mt-3 text-balance text-[30px] font-bold leading-tight tracking-[-0.03em] text-white sm:text-[38px]">
            Sample <span className="font-serif font-normal italic text-accent-300">templates</span>
          </h1>
          <p className="mt-2 max-w-2xl text-sm leading-relaxed text-slate-400">
            Upload customer-ready artwork once and every organizer can reuse it from the E-card studio. You can edit
            or delete the templates you uploaded.
          </p>
        </div>
        <button type="button" onClick={openUpload} className="btn-primary self-start">
          <Upload className="h-4 w-4" />
          Upload sample
        </button>
      </section>

      {error ? (
        <div className="flex items-center justify-between gap-3 rounded-2xl border border-rose-400/25 bg-rose-500/10 px-4 py-3.5">
          <p className="text-xs text-rose-200">{error}</p>
          <button type="button" onClick={load} className="btn-secondary shrink-0 !px-2.5 !py-1.5 text-[10px]">
            <RefreshCw className="h-3.5 w-3.5" />
            Retry
          </button>
        </div>
      ) : null}

      <div className="grid gap-3 sm:grid-cols-3">
        {[
          { label: 'Templates', value: templates.length, tone: 'text-accent-300 border-accent-400/20 bg-accent-500/10' },
          { label: 'Uploaded by you', value: mine.length, tone: 'text-emerald-300 border-emerald-400/20 bg-emerald-500/10' },
          {
            label: 'Categories in use',
            value: new Set(templates.map((template) => template.category)).size,
            tone: 'text-sky-300 border-sky-400/20 bg-sky-500/10',
          },
        ].map((card) => (
          <div key={card.label} className="panel flex items-center gap-3 p-4">
            <span className={cn('flex h-10 w-10 items-center justify-center rounded-xl border', card.tone)}>
              <LayoutTemplate className="h-4 w-4" />
            </span>
            <div>
              <p className="text-[10px] font-semibold uppercase tracking-[0.12em] text-slate-500">{card.label}</p>
              <p className="tabular mt-0.5 text-2xl font-bold text-white">{card.value}</p>
            </div>
          </div>
        ))}
      </div>

      <div className="panel p-4">
        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
          <div>
            <p className="text-xs font-bold text-white">Library</p>
            <p className="text-[10px] text-slate-500">Templates appear in every event&apos;s E-card studio.</p>
          </div>
          <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
            <div className="relative w-full sm:w-56">
              <Search className="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-500" />
              <input
                type="search"
                value={search}
                onChange={(changeEvent) => setSearch(changeEvent.target.value)}
                placeholder="Search templates…"
                className="field pl-10"
                aria-label="Search templates"
              />
            </div>
            <Select
              value={category}
              onChange={(changeEvent) => setCategory(changeEvent.target.value)}
              aria-label="Filter by category"
              className="sm:w-44"
            >
              <option value="all">All categories</option>
              {categories.map((value) => (
                <option key={value} value={value}>
                  {categoryByValue(value).label}
                </option>
              ))}
            </Select>
          </div>
        </div>

        {filtered.length ? (
          <div className="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4">
            {filtered.map((template) => (
              <div
                key={template.id}
                className="flex flex-col overflow-hidden rounded-2xl border border-white/[0.07] bg-white/[0.02]"
              >
                <div className="flex h-32 items-center justify-center bg-black/30">
                  {['svg', 'png', 'jpg', 'jpeg'].includes(template.format) ? (
                    <img
                      src={template.file_url}
                      alt={template.name}
                      className="h-full w-full object-cover"
                      loading="lazy"
                    />
                  ) : (
                    <ImageIcon className="h-6 w-6 text-slate-600" />
                  )}
                </div>
                <div className="flex flex-1 flex-col gap-2 p-3">
                  <div>
                    <p className="truncate text-xs font-bold text-white" title={template.name}>
                      {template.name}
                    </p>
                    <p className="mt-0.5 truncate text-[10px] text-slate-500">
                      {categoryByValue(template.category).label} · {template.format.toUpperCase()}
                    </p>
                  </div>
                  <p className="text-[10px] text-slate-500">
                    {template.owned ? 'Uploaded by you' : `By ${template.owner ?? 'Library'}`}
                    {template.created_at ? ` · ${formatDate(template.created_at)}` : ''}
                  </p>
                  <div className="mt-auto flex items-center gap-1.5">
                    {template.owned ? (
                      <>
                        <button
                          type="button"
                          onClick={() => openEdit(template)}
                          className="flex flex-1 items-center justify-center gap-1 rounded-lg border border-white/10 bg-white/[0.04] py-1.5 text-[10px] font-semibold text-slate-200 transition hover:bg-white/[0.08]"
                        >
                          <PencilLine className="h-3 w-3" />
                          Edit
                        </button>
                        <button
                          type="button"
                          onClick={() => setConfirm(template)}
                          className="rounded-lg border border-rose-400/25 bg-rose-400/10 p-1.5 text-rose-300 transition hover:bg-rose-400/20"
                          title="Delete template"
                        >
                          <Trash2 className="h-3 w-3" />
                        </button>
                      </>
                    ) : (
                      <Badge tone="slate" className="!px-2 !py-0.5 !text-[9px]">
                        Shared
                      </Badge>
                    )}
                  </div>
                </div>
              </div>
            ))}
          </div>
        ) : (
          <div className="mt-4">
            <EmptyState
              icon={LayoutTemplate}
              title={templates.length ? 'No templates match this filter' : 'No sample templates yet'}
              description={
                templates.length
                  ? 'Try a different search term or category.'
                  : 'Upload an SVG, PNG, or JPG design once and every organizer can reuse it in the e-card studio.'
              }
              action={
                templates.length ? null : (
                  <button type="button" onClick={openUpload} className="btn-primary">
                    <Upload className="h-4 w-4" />
                    Upload sample
                  </button>
                )
              }
            />
          </div>
        )}
      </div>

      <Modal
        open={uploadOpen}
        onClose={() => setUploadOpen(false)}
        title="Upload a sample template"
        description="Add artwork that every organizer can apply from the E-card studio library."
        size="sm"
        footer={
          <>
            <button type="button" onClick={() => setUploadOpen(false)} className="btn-secondary">
              Cancel
            </button>
            <button type="submit" form="template-upload-form" className="btn-primary" disabled={uploading}>
              {uploading ? 'Uploading…' : 'Upload template'}
            </button>
          </>
        }
      >
        <form id="template-upload-form" onSubmit={submitUpload} className="space-y-4">
          <Field label="Template name" htmlFor="template-name" required>
            <Input
              id="template-name"
              value={uploadForm.name}
              onChange={(changeEvent) => setUploadForm((current) => ({ ...current, name: changeEvent.target.value }))}
              placeholder="Golden wedding frame"
              required
              autoFocus
            />
          </Field>
          <Field label="Category" htmlFor="template-category" required>
            <Select
              id="template-category"
              value={uploadForm.category}
              onChange={(changeEvent) =>
                setUploadForm((current) => ({ ...current, category: changeEvent.target.value }))
              }
            >
              {EVENT_CATEGORIES.map((option) => (
                <option key={option.value} value={option.value}>
                  {option.label}
                </option>
              ))}
            </Select>
          </Field>
          <Field label="Design file" htmlFor="template-file" hint="SVG, PNG or JPG · at least 960×1200 px · max 5 MB." required>
            <Input
              ref={uploadInput}
              id="template-file"
              type="file"
              accept={ACCEPT}
              onChange={(changeEvent) => setUploadFile(changeEvent.target.files?.[0] ?? null)}
              required
            />
          </Field>
          {uploadError ? (
            <p className="rounded-xl border border-rose-400/25 bg-rose-500/10 px-3.5 py-2.5 text-xs text-rose-200">
              {uploadError}
            </p>
          ) : null}
        </form>
      </Modal>

      <Modal
        open={editOpen}
        onClose={() => setEditOpen(false)}
        title="Edit sample template"
        description="Rename the template, move it to another category, or replace the artwork."
        size="sm"
        footer={
          <>
            <button type="button" onClick={() => setEditOpen(false)} className="btn-secondary">
              Cancel
            </button>
            <button type="submit" form="template-edit-form" className="btn-primary" disabled={editSaving}>
              {editSaving ? 'Saving…' : 'Save changes'}
            </button>
          </>
        }
      >
        <form id="template-edit-form" onSubmit={submitEdit} className="space-y-4">
          <Field label="Template name" htmlFor="template-edit-name" required>
            <Input
              id="template-edit-name"
              value={editForm.name}
              onChange={(changeEvent) => setEditForm((current) => ({ ...current, name: changeEvent.target.value }))}
              required
              autoFocus
            />
          </Field>
          <Field label="Category" htmlFor="template-edit-category" required>
            <Select
              id="template-edit-category"
              value={editForm.category}
              onChange={(changeEvent) => setEditForm((current) => ({ ...current, category: changeEvent.target.value }))}
            >
              {EVENT_CATEGORIES.map((option) => (
                <option key={option.value} value={option.value}>
                  {option.label}
                </option>
              ))}
            </Select>
          </Field>
          <Field
            label="Replace artwork"
            htmlFor="template-edit-file"
            hint={editTemplate?.original_name ? `Current file: ${editTemplate.original_name}. Leave blank to keep it.` : 'Leave blank to keep the current artwork.'}
          >
            <Input
              ref={editInput}
              id="template-edit-file"
              type="file"
              accept={ACCEPT}
              onChange={(changeEvent) => setEditFile(changeEvent.target.files?.[0] ?? null)}
            />
          </Field>
          {editError ? (
            <p className="rounded-xl border border-rose-400/25 bg-rose-500/10 px-3.5 py-2.5 text-xs text-rose-200">
              {editError}
            </p>
          ) : null}
        </form>
      </Modal>

      <ConfirmDialog
        open={Boolean(confirm)}
        onClose={() => setConfirm(null)}
        onConfirm={confirmDelete}
        busy={confirmBusy}
        title="Delete this template?"
        description={`"${confirm?.name ?? 'This template'}" will be removed from the shared library for every organizer. Events that already applied it keep their artwork.`}
        confirmLabel="Delete template"
      />
    </div>
  );
}
