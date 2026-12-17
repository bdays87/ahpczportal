<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A notice shown to everyone on the landing page until its last day. */
class Notice extends Model
{
    protected $fillable = ['title', 'message', 'image_path', 'expires_on', 'is_active'];

    protected function casts(): array
    {
        return ['expires_on' => 'date', 'is_active' => 'boolean'];
    }

    /** Switched on and not past its last day, newest first. */
    public function scopeCurrent(Builder $query): Builder
    {
        return $query->where('is_active', true)->whereDate('expires_on', '>=', today())->latest('id');
    }

    /** Built on the address the visitor is using, so it works on any domain. */
    public function imageUrl(): string
    {
        return asset('storage/'.$this->image_path);
    }
}
