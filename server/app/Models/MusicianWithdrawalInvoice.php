<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MusicianWithdrawalInvoice extends Model
{
    public const STATUS_OPEN = 'open';

    public const STATUS_PAID = 'paid';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'public_id',
        'invoice_number',
        'musician_id',
        'currency',
        'amount_minor',
        'status',
        'recipient_email',
        'sent_at',
        'paid_at',
        'paid_by_user_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Musician, $this>
     */
    public function musician(): BelongsTo
    {
        return $this->belongsTo(Musician::class);
    }

    /**
     * @return HasMany<MusicianWithdrawalInvoiceLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(MusicianWithdrawalInvoiceLine::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function paidBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by_user_id');
    }

    public function isPaid(): bool
    {
        return $this->status === self::STATUS_PAID;
    }

    public function statusLabel(): string
    {
        return $this->isPaid() ? 'Paid' : 'Waiting for payment';
    }

    public function formattedAmount(): string
    {
        return Money::toDecimal((int) $this->amount_minor, (string) $this->currency).' '.$this->currency;
    }

    public function formatMinor(int $minor): string
    {
        return Money::toDecimal($minor, (string) $this->currency).' '.$this->currency;
    }
}
