<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Applicationtype extends Model
{
    /** What people see. The stored name (RENEWAL) is a code the system relies on; the Council calls it a subscription. */
    public function getLabelAttribute(): string
    {
        return match (strtoupper(trim((string) $this->name))) {
            'RENEWAL' => 'SUBSCRIPTION',
            default => (string) $this->name,
        };
    }
}
