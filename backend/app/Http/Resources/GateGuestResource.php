<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Gate scanners only need to confirm a pass; contact details, notes, and the
 * stored QR credential never leave the server for usher sessions.
 */
class GateGuestResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'name' => $this->name,
            'table_number' => $this->table_number,
            'seat_number' => $this->seat_number,
            'is_vip' => (bool) $this->is_vip,
            'card_type' => $this->card_type,
            'attendees_count' => (int) $this->attendees_count,
            'ticket_number' => $this->ticket_number,
            'status' => $this->status,
            'checked_in_at' => $this->checked_in_at?->toIso8601String(),
        ];
    }
}
