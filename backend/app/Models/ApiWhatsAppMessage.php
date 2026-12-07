<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApiWhatsAppMessage extends Model
{
    protected $table = 'api_whatsapp_messages';

    protected $fillable = [
        'api_client_id',
        'idempotency_key',
        'recipient',
        'message_type',
        'template_name',
        'status',
        'provider_message_id',
        'error',
        'api_code',
    ];

    protected function casts(): array
    {
        return [
            'api_code' => 'integer',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(ApiClient::class, 'api_client_id');
    }
}
