<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PerformanceProfit extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'performance_id',
        'amount_minor',
        'currency',
    ];

    /**
     * @return BelongsTo<Performance, $this>
     */
    public function performance(): BelongsTo
    {
        return $this->belongsTo(Performance::class);
    }

    public function formatted(): string
    {
        return Money::toDecimal((int) $this->amount_minor, (string) $this->currency).' '.$this->currency;
    }
}
