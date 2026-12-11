# Gmail relay for invitation emails

Render's free tier blocks outbound SMTP ports (25, 465, 587), so the platform
falls back to a tiny Google Apps Script web app that sends through Gmail over
plain HTTPS. When an Apps Script URL is configured, it takes priority over SMTP.
The SMTP settings stay stored and become active again if the relay URL field is
cleared (for example after moving to shared hosting).

## One-time setup

1. Open https://script.google.com and create a **New project**.
2. Replace the contents of `Code.gs` with [deploy/gmail-relay/Code.gs](../deploy/gmail-relay/Code.gs).
3. Change `const SECRET = 'CHANGE_ME';` to a long random string (at least 32 characters).
4. Click **Deploy → New deployment**, choose **Web app**:
   - Description: `Fahari relay`
   - Execute as: **Me**
   - Who has access: **Anyone**
5. Click **Deploy** and authorise the script with the Gmail account that should send.
6. Copy the web app URL; it ends in `/exec`.
7. In the admin app open **Platform settings → Gmail relay** and paste:
   - Apps Script web app URL: the `/exec` URL
   - Relay secret: the same string used for `SECRET`
8. Save, then send one test invitation.

## Notes

- A personal Gmail account allows roughly 100 recipients per day. Larger events
  will need a Workspace account or the SMTP path on shared hosting.
- To rotate the secret: change `SECRET`, publish a new version of the
  deployment, then update the value in Platform settings.
- To switch back to SMTP: clear the Apps Script web app URL. SMTP settings are
  already stored under **Email SMTP**.
- The relay receives the full HTML body and the invitation card as base64; keep
  the secret private so only the platform can send through it.
