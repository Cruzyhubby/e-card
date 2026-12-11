/**
 * Fahari invitation relay.
 *
 * Deploy this file as a Google Apps Script web app so the platform can send
 * invitation emails over HTTPS while SMTP ports are blocked (e.g. Render free).
 *
 * 1. Replace CHANGE_ME with a long random secret.
 * 2. Deploy > New deployment > Web app.
 *    - Execute as: Me
 *    - Who has access: Anyone
 * 3. Authorise the script with the Gmail account that should send.
 * 4. Copy the /exec URL and the secret into Admin > Platform settings > Gmail relay.
 *
 * Quota: a personal Gmail account can send about 100 recipients per day.
 */
const SECRET = 'CHANGE_ME';

function doPost(e) {
  try {
    const body = JSON.parse(e.postData.contents);

    if (!body || body.secret !== SECRET) {
      return json({ ok: false, error: 'unauthorized' });
    }

    const options = {
      htmlBody: body.html,
      name: body.name || 'Fahari Creative',
    };

    if (body.card && body.cid) {
      const inlineImages = {};
      inlineImages[body.cid] = Utilities.newBlob(
        Utilities.base64Decode(body.card),
        'image/png',
        'invitation-card.png'
      );
      options.inlineImages = inlineImages;
    }

    GmailApp.sendEmail(
      body.to,
      body.subject,
      body.text || 'Please view this invitation in an HTML email client.',
      options
    );

    return json({ ok: true });
  } catch (error) {
    return json({ ok: false, error: String(error) });
  }
}

function json(payload) {
  return ContentService
    .createTextOutput(JSON.stringify(payload))
    .setMimeType(ContentService.MimeType.JSON);
}
