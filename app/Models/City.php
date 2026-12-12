<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class City extends Model
{
    protected static function booted(): void
    {
        $flush = fn () => \App\Support\Lookups::flush();
        static::saved($flush);
        static::deleted($flush);
    }

    public function province()
    {
        return $this->belongsTo(Province::class);
    }
}
