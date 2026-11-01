<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MusicianWithdrawalInvoiceLine extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'musician_withdrawal_invoice_id',
        'musician_performance_share_id',
        'performance_id',
        'description',
        'amount_minor',
    ];

    /**
     * @return BelongsTo<MusicianWithdrawalInvoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(MusicianWithdrawalInvoice::class, 'musician_withdrawal_invoice_id');
    }

    /**
     * @return BelongsTo<MusicianPerformanceShare, $this>
     */
    public function share(): BelongsTo
    {
        return $this->belongsTo(MusicianPerformanceShare::class, 'musician_performance_share_id');
    }

    /**
     * @return BelongsTo<Performance, $this>
     */
    public function performance(): BelongsTo
    {
        return $this->belongsTo(Performance::class);
    }
}
