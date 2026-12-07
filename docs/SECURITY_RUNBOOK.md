# Security runbook

Operational security procedures for Éclat. Date-sensitive steps are called out;
everything else is safe to repeat.

## 1. Data access matrix

| Role | Guest contact data | Scope |
| --- | --- | --- |
| Organizer (event owner) | Full record in their own event: list, edit, export, send | Own events only |
| Usher (gate account) | Never returned by `/api/check-in/verify` — name, table, seat, card type, ticket number, status only | Assigned event only |
| Usher calling allocation | Phone number of the allocated guest only, via `/api/calling/mine` | Assigned event only |
| Super admin | No guest-level endpoint access (policies plus explicit 403 on gate verification) | Platform aggregates only |

Audit log entries never contain guest names, contacts, or QR tokens; they carry
event titles, numeric ids, and counts.

## 2. Enforced API protections

- `X-Request-Id` (ULID) on every response, added to log context.
- Unexpected API failures return `{"message":"Server error.","request_id":"…"}`;
  stack traces appear only when `APP_DEBUG=true` (never in production).
- `/api/*` responses send `Cache-Control: no-store, private` and
  `X-Robots-Tag: noindex, nofollow`.
- CSRF-protected cookie flows keep the `XSRF-TOKEN` cookie JS-readable by design;
  it is not a session secret.
- Sanctum bearer tokens expire after `SANCTUM_TOKEN_EXPIRATION` minutes
  (default 1440). Password change and reset revoke all other sessions; usher
  sign-in ends the previous gate session.

### Rate limits

| Endpoint | Limit |
| --- | --- |
| `POST /api/auth/login` | 5/min per identifier+IP, 20/min per IP (custom limiter, cleared only after full 2FA success) |
| `POST /api/auth/forgot-password`, `/auth/reset-password` | 6/min per IP |
| `POST /api/auth/password`, `/auth/logout-all` | 6/min |
| `PATCH /api/auth/account`, `/auth/profile` | 12/min |
| `POST /api/check-in/verify` | 120/min |
| Invitation page / RSVP / e-card | 60/min, 30/min, 60/min |

## 3. Weekly automated checks

`.github/workflows/security.yml` runs on every push/PR and every Monday 04:17 UTC:

1. `composer audit --locked` (backend).
2. `npm audit --omit=dev --audit-level=high` (admin and usher app).
3. Weekly OWASP ZAP baseline against `https://eclat-dbvv.onrender.com`
   (artifact upload; informational findings do not fail the run).

Review the Actions tab weekly; triage new High/Critical advisories the same day.

## 4. Supabase backup verification (monthly)

1. Open the Supabase project dashboard → Database → Backups.
2. Confirm a backup exists for every day of the past week (or PITR is enabled).
3. Note the plan retention window; anything shorter than 7 days needs a manual
   `pg_dump` fallback (step 5.2).
4. Record the check date and the newest backup timestamp in the ops log.

## 5. Restore drill (quarterly)

Never restore over production. Use a scratch project.

1. Create an empty scratch Supabase project.
2. Restore the newest backup through the dashboard, or dump production first:
   `pg_dump "$DATABASE_URL" --no-owner --no-privileges -Fc -f eclat-$(date +%F).dump`
   and load it into the scratch database:
   `pg_restore --no-owner --no-privileges -d "$SCRATCH_DATABASE_URL" eclat-$(date +%F).dump`
3. Point a local API `.env` at the scratch database and run:
   `php artisan migrate --pretend` (expect "Nothing to migrate"),
   `php artisan tinker --execute="echo App\Models\Guest::count();"` and compare
   counts with production for `users`, `events`, `guests`, `check_in_logs`.
4. Sign in to the local admin with a demo account and open one event’s studio.
5. Record: restore start/end time, newest backup used, row-count deltas, any
   missing rows. Delete the scratch project afterwards.
6. If the drill fails, treat it as an incident: fix the backup pipeline before
   the next release.

## 6. Secret rotation checklist

Rotate in this order, then redeploy: Meta/WhatsApp token → mail password →
`APP_KEY` (invalidates sessions and encrypted columns — see docs/DEPLOY_RENDER.md
for the lock-in caveat) → Supabase database password → Render API key.

After rotating `APP_KEY`, issue `php artisan config:clear` locally, redeploy, and
verify sign-in plus one invitation send.

## 7. Incident response (suspected token or account compromise)

1. Organizer: `POST /api/auth/logout-all` from any console session (or as the
   affected usher account) to revoke every token.
2. Admin (super admin): suspend the organizer via the admin console; ushers lose
   gate access when their assignment is removed or the event is ended.
3. Rotate the relevant secret (section 6) if credentials may have leaked.
4. Pull the audit trail: `GET /api/admin/audit-logs?action=auth.login_failed` and
   correlate with `X-Request-Id` values in the Render logs.
5. Record the timeline in the incident log; re-run the ZAP baseline after fixes.
