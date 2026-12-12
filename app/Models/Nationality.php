<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Nationality extends Model
{
    protected static function booted(): void
    {
        $flush = fn () => \App\Support\Lookups::flush();
        static::saved($flush);
        static::deleted($flush);
    }
}
