<?php

namespace App\Models;

use App\Services\TicketCodes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Ticket extends Model
{
    protected $fillable = ['event_id', 'order_id', 'code', 'number'];

    protected function casts(): array
    {
        return [
            'checked_in_at' => 'datetime',
            'voided_at' => 'datetime',
            'number' => 'integer',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_in_by');
    }

    /** The text inside the QR code. */
    public function payload(): string
    {
        return app(TicketCodes::class)->payload($this->code);
    }

    public function status(): string
    {
        return match (true) {
            $this->voided_at !== null => 'voided',
            $this->checked_in_at !== null => 'used',
            default => 'valid',
        };
    }
}
