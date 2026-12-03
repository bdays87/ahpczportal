<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Profession extends Model
{
    public function tires(){
        return $this->hasMany(ProfessionTire::class);
    }
    public function conditions(){
        return $this->hasMany(Professioncondition::class);
    }

    /**
     * The heading printed on a registration certificate.
     * Clinical Scientists carry no area of specialisation; every Medical Scientist is titled the same way.
     */
    public function getCertificatetitleAttribute(): string
    {
        $name = strtoupper(trim(preg_replace('/\s+/', ' ', (string) $this->name)));

        if (str_starts_with($name, 'CLINICAL SCIENTIST')) {
            return 'CLINICAL SCIENTISTS';
        }
        if (str_starts_with($name, 'MEDICAL SCIENTIST')) {
            return 'MEDICAL SCIENTISTS – ACADEMIC AND RESEARCH';
        }

        return $name;
    }
}
