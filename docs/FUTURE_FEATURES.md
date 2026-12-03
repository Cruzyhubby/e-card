# Future Features

## E-Card Studio — Requirements from the Voice Note (2026-12-03)

Collected while the user re-listened to `maelezo.ogg`. To be confirmed point by point.

1. **Design made outside the system, uploaded for overlays.** The card is designed externally
   (e.g. Canva / Photoshop by the graphic designer) and uploaded into the system. The system
   then places the QR code, guest info (e.g. the guest name) and the card label on top
   **without degrading the quality of the uploaded design** (no crop, no downscale; overlays
   rendered at the artwork's native resolution / as vectors).
   **Status: done (2026-12-03).** `EcardRendererService::renderArtwork` now sizes the output
   SVG to the upload's intrinsic dimensions (raster via `getimagesizefromstring`, SVG via its
   `width`/`height` or `viewBox`), fills it with `preserveAspectRatio="none"` so nothing is
   cropped, and scales the 480×680 overlay grid inside that canvas. The PNG download saves at
   native size (2× only for the built-in vector layout, capped to 2400 px on the long side for
   mobile canvas limits). Raster uploads below 960×1200 px are rejected so printed cards stay
   sharp. Verified locally with a 1080×1530 upload: page and download keep native size, no
   crop, QR decodes from the PNG.

## Canva-like E-Card Studio (Konva.js)

**Status:** Planned — not started.
**Decision:** Build on Konva.js / react-konva (free, MIT, React bindings, drag/resize/rotate via `Transformer`, layers, PNG export via `toDataURL`). UI (toolbar, property panel, layers panel) is built in-house.

### Goal

An in-app editor close to Canva for e-cards: free-form canvas, movable/resizable text, images and shapes, template gallery, layers, undo/redo — while every saved design still renders personalised cards per guest with a scannable QR.

### Core constraint that shapes the design

Cards are fixed at **480×680** (the size the gate QR and existing renderer expect). The editor therefore edits that canvas only, not arbitrary page sizes.

Two kinds of elements:

1. **Baked into the background PNG** — title, date, venue, static text, images, shapes, background. Exported client-side and stored through the existing design-file flow (`DesignVersion.file_data`, format `png`).
2. **Personalization zones** — `Guest name`, optional `Table label`, and `QR`. These stay as movable/resizable placeholders in the editor; their positions/styles are saved into `ecard_config`, and `EcardRendererService` draws the real guest name and QR per guest at dispatch time.

This keeps designs fully editable/free-form while guaranteeing every WhatsApp/Email card carries the right guest data and a scannable QR.

### Required backend work

- Extend `ecard_config` with name position (x/y), font size/colour/alignment, and QR position (x/y) instead of the current coarse `name_y` / `qr_position` defaults.
- Update `EcardRendererService` (`guestBlock`, `qrBlock`) to honour the extended config for both the default SVG design and the uploaded-artwork path.
- Validate QR placement on save (must stay inside a safe zone and above a minimum size so it remains scannable).

### Phased plan

| Phase | Scope | Effort |
| --- | --- | --- |
| 1 — MVP | 480×680 Konva canvas with zoom/fit, 3–4 Fahari templates (with/without photo), elements (background, text, image, shapes), drag/resize/rotate, personalization zones (name + QR), PNG export into the existing design flow, dispatch works end to end | ~5–10 working days |
| 2 — Editing depth | Layers panel (lock/hide/reorder), grouping, alignment guides/snapping, full undo/redo, copy/duplicate, keyboard shortcuts | ~1–2 weeks |
| 3 — Content | Rich text, font library, letter spacing/line height, image crop/masks, icons/assets | ~1–2 weeks |
| 4 — Delivery polish | Template gallery expansion, autosave, mobile/touch support, QA/polish | ~1–2 weeks |

Full Canva-like scope: roughly **6–10 weeks** of sustained work (realistically 2–3 months with QA). Each phase is a checkpoint — stop or continue based on value.

### Non-goals (for now)

- Arbitrary page sizes / print formats (A4, banners).
- Shared asset library spanning users.
- Guest-side editing: guests pick a template and upload their own photo only if that is explicitly wanted later.

## E-Card as Dispatch Attachment

**Status:** Deferred.

Send the rendered e-card itself as an attachment instead of a link:

- WhatsApp: image message with the personalised e-card.
- Email: attach the card PNG alongside the existing inline preview.

**Blocker:** current runtime (php:8.3-fpm-alpine + GD) has no SVG rasteriser (no Imagick, no rsvg, no headless Chrome). Options to revisit: vendor `resvg`/librsvg into the Docker image with TTF versions of the Fahari fonts, or build a GD-based PNG renderer. Fallback behavior must remain the current text + QR image if rasterisation fails.

## Template Gallery (Photo / No Photo)

**Status:** Folded into the Canva-like editor phases.

Sample designs in two families — with photo and without photo — that the organizer browses, previews with their event data, and chooses before per-guest generation.

## Guest Photo Upload

**Status:** Deferred, needs product confirmation.

Guest replaces the placeholder photo with their own before the card is generated/sent. Open questions: who uploads (guest vs organizer) and how the photo reaches the server-side renderer.
