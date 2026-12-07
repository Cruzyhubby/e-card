# WhatsApp setup — token, template and public API

This is the operational checklist for Fahari's WhatsApp delivery. The code side lives in `App\Services\WhatsApp\WhatsAppClient`; the admin UI is **Platform settings → Meta Cloud API / WhatsApp template / WhatsApp API clients**.

## 1. Long-lived System User token

Free-form messages and template messages both use one Meta Cloud API token. User tokens expire (the previous one failed with code 190 on 2026-12-07); System User tokens do not.

1. Open `https://business.facebook.com/settings/system-users` as a business admin.
2. **Add** → name `Fahari Server` → role **Admin** → create.
3. **Assign assets**:
   - your WhatsApp Business Account (full control),
   - the Meta app that owns the WhatsApp product (manage),
   - the phone number used for sending.
4. **Generate new token** → choose the app → **Token expiration: Never** → scopes:
   - `whatsapp_business_messaging`
   - `whatsapp_business_management`
5. Copy the token into **Platform settings → Meta Cloud API → Cloud API access token**, save, then press **Verify** in **WhatsApp connection**. A healthy result shows the verified name and phone number. Code 190 means the token was rejected.

Never paste the token into chat or tickets. It is encrypted at rest and never returned by the API.

## 2. Approved message template

Cold invitations (guests who have not messaged the business number in the last 24 hours) require an approved template. Create it in **WhatsApp Manager → Message templates → Create template** with exactly this shape:

- **Name:** `fahari_invitation`
- **Category:** Marketing (event invitations are promotional to Meta; if Meta insists on Utility, resubmit there)
- **Languages:** English (US) `en_US` and/or Swahili `sw`
- **Header:** Image — upload a sample card (1080×1530 PNG; the real card is uploaded per guest at send time)
- **Body (EN):**
  `Hello {{1}}, your invitation to {{2}} is ready. Table: {{3}}. Ticket: {{4}}. Open your invitation: {{5}}`
- **Body (SW):**
  `Habari {{1}}, mwaliko wako kwa {{2}} uko tayari. Meza: {{3}}. Tiketi: {{4}}. Fungua mwaliko wako: {{5}}`
- **Footer:** `Fahari Creative`
- **Buttons:** none

Sample values for review: `{{1}} Amina Hassan`, `{{2}} Harusi ya Amina na Juma`, `{{3}} 12`, `{{4}} ABCD-1234`, `{{5}} https://eclat-dbvv.onrender.com/i/example`.

The five body parameters are filled in this exact order by Fahari: guest name, event title, table number (or `TBA`), ticket number (or `N/A`), invitation link.

After approval, activate it in **Platform settings → WhatsApp template**:

| Setting | Value |
| --- | --- |
| Approved template name | `fahari_invitation` |
| Template language | `en_US` or `sw` |
| Template has an image header | `yes` |

While the template name is empty, Fahari sends the free-form card + text sequence. That only works for Meta test numbers or inside the 24-hour customer service window.

## 3. Public send API

Create a key in **Platform settings → WhatsApp API clients → Create key**. The key (`fh_live_…`) is shown once.

```bash
curl -X POST https://eclat-dbvv.onrender.com/api/whatsapp/messages \
  -H "X-Api-Key: fh_live_…" \
  -H "Content-Type: application/json" \
  -H "Idempotency-Key: invite-0001" \
  -d '{"to":"0712345678","text":"Habari Amina"}'
```

```bash
curl -X POST https://eclat-dbvv.onrender.com/api/whatsapp/messages \
  -H "X-Api-Key: fh_live_…" \
  -H "Content-Type: application/json" \
  -d '{
    "to": "255712345678",
    "template": {
      "name": "fahari_invitation",
      "language": "en_US",
      "body_params": ["Amina", "Gala Night", "6", "ABCD-1234", "https://eclat-dbvv.onrender.com/i/example"],
      "header_image_url": "https://eclat-dbvv.onrender.com/card.png"
    }
  }'
```

Success returns `201 {"id":"wamid…","status":"sent","type":"text"}`. Errors are structured: `401` bad key, `409` platform in log mode, `422` validation, `502` Meta rejection with `error.code` and `fbtrace_id`, `429` rate limit.

Idempotency: repeat the same `Idempotency-Key` to get the original result back without sending twice.

Rate limits: 60 requests/minute per API key, 120/minute per IP. Keys can be revoked instantly; revocation stops the key on the next request.

## 4. Failure playbook

| Meta code | Meaning | Fix |
| --- | --- | --- |
| `190`, `102`, `463`, `467` | token invalid/expired | generate a new System User token |
| `131047`, `131051` | outside the 24-hour window | create/activate the approved template |
| `131026` | recipient unreachable | confirm the number is on WhatsApp and not blocking the business |
| `131030` | not in the test list | add the number in WhatsApp Manager or use a template |
| `132001` | template name/language not approved | verify name and language code, wait for approval |
| `132000` | body parameter mismatch | send exactly 5 body parameters |
| `130429` | rate limit | slow down; the client retries 429/5xx three times with backoff |
