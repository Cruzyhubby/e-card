<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WhatsAppWebhookEvent extends Model
{
    protected $table = 'whatsapp_webhook_events';

    protected $fillable = [
        'event_type',
        'wamid',
        'status',
        'recipient',
        'error_code',
        'error_title',
        'error_message',
        'payload',
    ];

    protected function casts(): array
    {
        return [
            'error_code' => 'integer',
            'payload' => 'array',
        ];
    }
}
