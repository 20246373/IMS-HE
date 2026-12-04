<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderIssuePhoto extends Model
{
    protected $table = 'order_issue_photos';
    protected $primaryKey = 'photo_id';
    public $timestamps = false;
    protected $guarded = [];

    public function issue() { return $this->belongsTo(OrderIssue::class, 'issue_id', 'issue_id'); }
}
