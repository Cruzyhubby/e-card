<?php

namespace App\Services\WhatsApp;

use Illuminate\Http\Client\Response;
use RuntimeException;

class WhatsAppApiException extends RuntimeException
{
    /**
     * Actionable translations for the Meta error codes we can hit in practice.
     * Anything else falls back to Meta's own message.
     *
     * @var array<int, string>
     */
    private const EXPLANATIONS = [
        100 => 'Meta rejected the request parameters.',
        102 => 'The access token is invalid or expired. Generate a new System User token in Meta Business Settings.',
        190 => 'The access token is invalid or expired. Generate a new System User token in Meta Business Settings.',
        368 => 'The WhatsApp Business Account is temporarily restricted by Meta.',
        463 => 'The access token has expired. Generate a new System User token in Meta Business Settings.',
        467 => 'The access token is invalid. Generate a new System User token in Meta Business Settings.',
        131026 => 'The recipient cannot receive this message (not on WhatsApp, or the number is blocked).',
        131030 => 'The recipient is not in the allowed test recipient list.',
        131031 => 'The WhatsApp Business Account is locked.',
        131047 => 'The recipient is outside the 24-hour reply window; an approved template is required.',
        131051 => 'This message type needs an approved template for business-initiated delivery.',
        131056 => 'WhatsApp rate limit reached; try again shortly.',
        132000 => 'The template parameter count does not match the approved template.',
        132001 => 'The template name or language is not approved in this WhatsApp Business Account.',
        132005 => 'A template parameter is missing or too long.',
        132007 => 'The template is paused by Meta.',
        133010 => 'The phone number is not registered with the Cloud API.',
        130429 => 'WhatsApp rate limit reached; try again shortly.',
        80007 => 'WhatsApp rate limit reached; try again shortly.',
    ];

    public function __construct(
        string $message,
        public readonly ?int $apiCode = null,
        public readonly ?int $apiSubcode = null,
        public readonly ?string $fbtraceId = null,
        public readonly ?int $httpStatus = null,
        public readonly string $stage = 'request',
    ) {
        parent::__construct($message);
    }

    public static function fromResponse(Response $response, string $stage): self
    {
        $error = $response->json('error');
        $error = is_array($error) ? $error : [];

        $code = isset($error['code']) && is_numeric($error['code']) ? (int) $error['code'] : null;
        $subcode = isset($error['error_subcode']) && is_numeric($error['error_subcode'])
            ? (int) $error['error_subcode']
            : null;
        $trace = is_string($error['fbtrace_id'] ?? null) ? $error['fbtrace_id'] : null;
        $message = is_string($error['message'] ?? null)
            ? mb_substr($error['message'], 0, 300)
            : 'HTTP '.$response->status();

        return new self($message, $code, $subcode, $trace, $response->status(), $stage);
    }

    public function friendlyMessage(): string
    {
        $prefix = match ($this->stage) {
            'media' => 'WhatsApp media upload error',
            'image' => 'WhatsApp card delivery error',
            'template' => 'WhatsApp template delivery error',
            'text' => 'WhatsApp text delivery error',
            default => 'WhatsApp request error',
        };

        $detail = self::EXPLANATIONS[$this->apiCode ?? 0] ?? $this->getMessage();

        // 100/33 means the Graph object itself cannot be loaded: the WABA or
        // phone number is disabled/restricted, not that a parameter is wrong.
        if ($this->apiCode === 100 && $this->apiSubcode === 33) {
            $detail = 'Meta cannot load this WhatsApp business account or phone number (code 100/33). The account is likely disabled or restricted; check Business Support Home for its status.';
        }

        $detail = rtrim($detail, '.').'.';

        if ($this->fbtraceId !== null && $this->fbtraceId !== '') {
            $detail .= " (fbtrace {$this->fbtraceId})";
        }

        return $prefix.': '.$detail;
    }
}
