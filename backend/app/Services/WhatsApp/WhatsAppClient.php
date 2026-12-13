<?php

namespace App\Services\WhatsApp;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

class WhatsAppClient
{
    private const MAX_ATTEMPTS = 3;

    public function __construct(
        private readonly string $token,
        private readonly string $phoneNumberId,
        private readonly string $apiVersion = 'v21.0',
    ) {
        if (trim($this->token) === '' || trim($this->phoneNumberId) === '') {
            throw new InvalidArgumentException('WhatsApp credentials are not configured.');
        }
    }

    /**
     * Send a plain text message. Only works inside the 24-hour customer
     * service window, or to a number in the allowed test list.
     */
    public function sendText(string $to, string $body, bool $previewUrl = true): ?string
    {
        $payload = $this->post('/messages', [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
            'type' => 'text',
            'text' => [
                'preview_url' => $previewUrl,
                'body' => $body,
            ],
        ], 15, 'text');

        return $this->messageId($payload);
    }

    /**
     * Send an image previously uploaded with uploadMedia().
     */
    public function sendImage(string $to, string $mediaId, ?string $caption = null): ?string
    {
        $image = ['id' => $mediaId];

        if ($caption !== null && $caption !== '') {
            $image['caption'] = mb_substr($caption, 0, 1024);
        }

        $payload = $this->post('/messages', [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
            'type' => 'image',
            'image' => $image,
        ], 20, 'image');

        return $this->messageId($payload);
    }

    /**
     * Send an approved template, optionally with an image header either from
     * an uploaded media id or a public HTTPS link.
     *
     * @param  list<string>  $bodyParams
     */
    public function sendTemplate(
        string $to,
        string $name,
        string $language,
        array $bodyParams = [],
        ?string $headerImageId = null,
        ?string $headerImageLink = null,
    ): ?string {
        $components = [];

        $image = $headerImageId !== null && $headerImageId !== ''
            ? ['id' => $headerImageId]
            : ($headerImageLink !== null && $headerImageLink !== '' ? ['link' => $headerImageLink] : null);

        if ($image !== null) {
            $components[] = [
                'type' => 'header',
                'parameters' => [
                    ['type' => 'image', 'image' => $image],
                ],
            ];
        }

        if ($bodyParams !== []) {
            $components[] = [
                'type' => 'body',
                'parameters' => array_map(
                    fn (string $value): array => ['type' => 'text', 'text' => $value],
                    array_values($bodyParams)
                ),
            ];
        }

        $template = [
            'name' => $name,
            'language' => ['code' => $language],
        ];

        if ($components !== []) {
            $template['components'] = $components;
        }

        $payload = $this->post('/messages', [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
            'type' => 'template',
            'template' => $template,
        ], 20, 'template');

        return $this->messageId($payload);
    }

    /**
     * Upload a binary image and return Meta's media id. WhatsApp fetches
     * media by id, so the card never needs a public URL.
     */
    public function uploadMedia(string $binary, string $filename = 'invitation-card.png', string $mime = 'image/png'): string
    {
        for ($attempt = 1; ; $attempt++) {
            $response = $this->request()
                ->timeout(30)
                ->attach('file', $binary, $filename, ['Content-Type' => $mime])
                ->post($this->baseUrl().'/media', [
                    'messaging_product' => 'whatsapp',
                    'type' => $mime,
                ]);

            if ($response->successful()) {
                $id = $response->json('id');

                if (! is_string($id) || $id === '') {
                    throw new WhatsAppApiException(
                        'WhatsApp media upload did not return a media id.',
                        null,
                        null,
                        null,
                        $response->status(),
                        'media'
                    );
                }

                return $id;
            }

            $this->throwOrRetry($response, $attempt, 'media');
        }
    }

    /**
     * Check that the token works without sending a message.
     *
     * Meta answers 200 for tokens that can read the phone number, and 400/403
     * with a permission-shaped error for send-only tokens. Only OAuth-style
     * codes (190/102/463/467) mean the token itself is unusable.
     *
     * @return array{ok: bool, status: string, message: string, display_phone_number?: string|null, verified_name?: string|null, quality_rating?: string|null, api_code?: int|null}
     */
    public function verify(): array
    {
        $response = $this->request()->timeout(15)->get($this->baseUrl(), [
            'fields' => 'display_phone_number,verified_name,quality_rating',
        ]);

        if ($response->successful()) {
            return [
                'ok' => true,
                'status' => 'verified',
                'message' => 'Token is valid and can read this WhatsApp phone number.',
                'display_phone_number' => $response->json('display_phone_number'),
                'verified_name' => $response->json('verified_name'),
                'quality_rating' => $response->json('quality_rating'),
                'api_code' => null,
            ];
        }

        $exception = WhatsAppApiException::fromResponse($response, 'verify');
        $tokenRejected = in_array($exception->apiCode, [102, 190, 463, 467], true);

        if ($exception->apiCode === 100 && $exception->apiSubcode === 33) {
            return [
                'ok' => false,
                'status' => 'account_unavailable',
                'message' => $exception->friendlyMessage(),
                'api_code' => 100,
            ];
        }

        if (! $tokenRejected && in_array($response->status(), [400, 403], true) && $exception->apiCode !== null) {
            return [
                'ok' => true,
                'status' => 'valid_limited',
                'message' => 'Token was accepted, but it cannot read phone number details. Sending may still work.',
                'api_code' => $exception->apiCode,
            ];
        }

        return [
            'ok' => false,
            'status' => $tokenRejected ? 'invalid_token' : 'error',
            'message' => $exception->friendlyMessage(),
            'api_code' => $exception->apiCode,
        ];
    }

    private function baseUrl(): string
    {
        return sprintf(
            'https://graph.facebook.com/%s/%s',
            trim($this->apiVersion, '/'),
            trim($this->phoneNumberId)
        );
    }

    private function request(): PendingRequest
    {
        return Http::withToken($this->token)->acceptJson();
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function post(string $path, array $payload, int $timeout, string $stage): array
    {
        for ($attempt = 1; ; $attempt++) {
            $response = $this->request()->timeout($timeout)->post($this->baseUrl().$path, $payload);

            if ($response->successful()) {
                $json = $response->json();

                return is_array($json) ? $json : [];
            }

            $this->throwOrRetry($response, $attempt, $stage);
        }
    }

    /**
     * Retry only 429 and 5xx responses; auth and validation errors are final.
     */
    private function throwOrRetry(Response $response, int $attempt, string $stage): void
    {
        $retryable = $response->status() === 429 || $response->status() >= 500;

        if (! $retryable || $attempt >= self::MAX_ATTEMPTS) {
            throw WhatsAppApiException::fromResponse($response, $stage);
        }

        usleep(250_000 * (2 ** ($attempt - 1)));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function messageId(array $payload): ?string
    {
        $id = $payload['messages'][0]['id'] ?? null;

        return is_string($id) && $id !== '' ? $id : null;
    }
}
