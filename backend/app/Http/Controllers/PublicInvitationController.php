<?php

namespace App\Http\Controllers;

use App\Models\Guest;
use App\Services\EcardRendererService;
use Illuminate\Http\Response;

class PublicInvitationController extends Controller
{
    public function show(string $token, EcardRendererService $renderer): Response
    {
        $guest = Guest::query()
            ->with('event')
            ->whereQrToken($token)
            ->where('status', '!=', 'cancelled')
            ->firstOrFail();
        $event = $guest->event;

        return response()
            ->view('invitation', [
                'guest' => $guest,
                'event' => $event,
                'ecardSvg' => $renderer->render($guest, $event, request()->attributes->get('csp_nonce')),
            ])
            // Guests often reopen links from WhatsApp; never let an old page cache keep serving the SVG download.
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache');
    }
}
