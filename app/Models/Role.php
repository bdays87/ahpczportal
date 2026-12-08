<?php

namespace App\Models;

use Spatie\Permission\Models\Role as SpatieRole;

/** The package's role, plus the account type it belongs to. Kept here so composer cannot overwrite it. */
class Role extends SpatieRole
{
    public function accounttype()
    {
        return $this->belongsTo(Accounttype::class);
    }
}
