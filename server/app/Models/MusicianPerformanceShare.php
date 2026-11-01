<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MusicianPerformanceShare extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'musician_id',
        'performance_id',
        'currency',
        'amount_minor',
        'invoiced_minor',
    ];

    /**
     * @return BelongsTo<Musician, $this>
     */
    public function musician(): BelongsTo
    {
        return $this->belongsTo(Musician::class);
    }

    /**
     * @return BelongsTo<Performance, $this>
     */
    public function performance(): BelongsTo
    {
        return $this->belongsTo(Performance::class);
    }

    /**
     * @return HasMany<MusicianWithdrawalInvoiceLine, $this>
     */
    public function invoiceLines(): HasMany
    {
        return $this->hasMany(MusicianWithdrawalInvoiceLine::class);
    }
}
