<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DesignVersion extends Model
{
    protected $fillable = [
        'event_id',
        'template_id',
        'version',
        'kind',
        'format',
        'status',
        'file_path',
        'file_data',
        'original_name',
        'config',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'config' => 'array',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(SharedTemplate::class, 'template_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
