<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One cashier's drawer (feature "cash_closing"). See CashClosingService.
 */
class CashSession extends Model
{
    public const STATUS_OPEN = 'open';
    public const STATUS_CLOSED = 'closed';
    public const STATUS_RECEIVED = 'received';

    protected $fillable = [
        'branch_id', 'user_id',
        'opened_at', 'opening_float', 'open_note',
        'closed_at', 'cash_in', 'cash_out', 'expected_cash', 'counted_cash', 'difference',
        'denominations', 'lines', 'close_note',
        'status', 'received_by', 'received_at', 'receive_note', 'reopen_count',
    ];

    protected $casts = [
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
        'received_at' => 'datetime',
        'opening_float' => 'decimal:2',
        'cash_in' => 'decimal:2',
        'cash_out' => 'decimal:2',
        'expected_cash' => 'decimal:2',
        'counted_cash' => 'decimal:2',
        'difference' => 'decimal:2',
        'denominations' => 'array',
        'lines' => 'array',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }
}
