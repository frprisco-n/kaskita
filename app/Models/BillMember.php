<?php

namespace App\Models;

use Database\Factories\BillMemberFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BillMember extends Model
{
    /** @use HasFactory<BillMemberFactory> */
    use HasFactory;

    protected $fillable = [
        'bill_id',
        'member_id',
    ];

    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
