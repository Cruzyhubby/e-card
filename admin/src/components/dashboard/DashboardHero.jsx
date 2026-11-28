export const todayLabel = new Intl.DateTimeFormat('en-GB', {
  weekday: 'long',
  day: 'numeric',
  month: 'long',
  year: 'numeric',
}).format(new Date());

export default function DashboardHero({ eyebrow, roleLabel = 'organizer', subtitle, capabilities = [], actions }) {

  return (
    <section className="relative">
      <div className="pointer-events-none absolute -left-10 -top-12 h-44 w-80 rounded-full bg-accent-500/[0.07] blur-3xl" />
      <div className="relative flex flex-col gap-5 lg:flex-row lg:items-end lg:justify-between">
        <div className="min-w-0">
          <p className="flex flex-wrap items-center gap-2 text-[11px] font-semibold uppercase tracking-[0.16em] text-slate-500">
            <span className="h-1.5 w-1.5 rounded-full bg-accent-400" />
            {eyebrow ?? todayLabel}
          </p>
          <h1 className="mt-3 text-balance text-[30px] font-bold leading-tight tracking-[-0.03em] text-white sm:text-[38px]">
            Hello{' '}
            <span className="font-serif font-normal italic text-accent-300">{roleLabel}.</span>
          </h1>
          {subtitle ? (
            <p className="mt-2 max-w-2xl text-sm leading-relaxed text-slate-400">{subtitle}</p>
          ) : null}
          {capabilities.length ? (
            <div className="mt-4 flex flex-wrap items-center gap-1.5">
              {capabilities.map(({ icon: Icon, label }) => (
                <span
                  key={label}
                  className="inline-flex items-center gap-1.5 rounded-full border border-white/[0.08] bg-white/[0.025] px-2.5 py-1 text-[10px] font-semibold text-slate-400"
                >
                  <Icon className="h-3 w-3 text-accent-300" aria-hidden="true" />
                  {label}
                </span>
              ))}
            </div>
          ) : null}
        </div>
        {actions ? <div className="flex shrink-0 flex-wrap items-center gap-2">{actions}</div> : null}
      </div>
    </section>
  );
}
