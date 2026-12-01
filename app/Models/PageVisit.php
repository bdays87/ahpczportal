<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PageVisit extends Model
{
    public $timestamps = false;

    protected $casts = ['started_at' => 'datetime', 'last_seen_at' => 'datetime'];
}
