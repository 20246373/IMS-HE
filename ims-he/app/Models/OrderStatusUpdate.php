<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One step in an online order's tracking timeline (Placed, Confirmed, Packed, ...), with when it happened. */
class OrderStatusUpdate extends Model
{
    protected $table = 'order_status_updates';

    protected $primaryKey = 'update_id';

    public $timestamps = false;              // created_at is filled by the database default

    protected $guarded = [];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function invoice()
    {
        return $this->belongsTo(Invoice::class, 'invoice_id', 'invoice_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }
}
