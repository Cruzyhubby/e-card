<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ApiClient extends Model
{
    protected $fillable = [
        'name',
        'key_hash',
        'key_prefix',
        'active',
        'last_used_at',
        'created_by',
    ];

    protected $hidden = [
        'key_hash',
    ];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'last_used_at' => 'datetime',
        ];
    }

    /**
     * @return array{0: string, 1: string, 2: string} plaintext key, hash, display prefix
     */
    public static function issueKey(): array
    {
        $plain = 'fh_live_'.bin2hex(random_bytes(20));

        return [$plain, hash('sha256', $plain), substr($plain, 0, 12)];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ApiWhatsAppMessage::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function toPublicArray(): array
    {
        return [
            'id' => (int) $this->id,
            'name' => $this->name,
            'key_prefix' => $this->key_prefix,
            'active' => (bool) $this->active,
            'last_used_at' => $this->last_used_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
