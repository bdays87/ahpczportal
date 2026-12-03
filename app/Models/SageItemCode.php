<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SageItemCode extends Model
{
    protected $table = 'sage_item_codes';

    public function profession()
    {
        return $this->belongsTo(Profession::class);
    }

    public function otherservice()
    {
        return $this->belongsTo(Otherservice::class);
    }
}
