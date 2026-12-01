<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class Banktransaction extends Model
{
    protected $fillable = [
        'currency_id',
        'bank_id',
        'customer_id',
        'statement_reference',
        'account_number',
        'source_reference',
        'description',
        'transaction_date',
        'amount',
        'status',
    ];

    /**
     * Both columns are stored as text, so a badly typed or imported value is possible. It reads as null
     * (and is shown for correction) rather than breaking every screen that lists the transaction.
     */
    protected function amount(): Attribute
    {
        return Attribute::get(function ($value) {
            $number = self::cleanAmount($value);

            return $number === null ? null : number_format((float) $number, 2, '.', '');
        });
    }

    protected function transactionDate(): Attribute
    {
        return Attribute::make(
            get: function ($value) {
                try {
                    return trim((string) $value) === '' ? null : Carbon::parse($value)->startOfDay();
                } catch (\Throwable $e) {
                    return null;
                }
            },
            set: fn ($value) => $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value,
        );
    }

    /** "USD 1,250.50" -> "1250.50"; null when the text is not clearly one number (e.g. "50,00"). */
    public static function cleanAmount($value): ?string
    {
        $text = preg_replace('/[\s\x{00A0}]+|US\$|USD|ZWG|ZWL|ZIG|\$/iu', '', (string) $value);
        if (preg_match('/^-?\d{1,3}(,\d{3})+(\.\d+)?$/', $text)) {
            $text = str_replace(',', '', $text);
        }

        return preg_match('/^-?\d+(\.\d+)?$/', $text) ? $text : null;
    }

    public function bank(){
        return $this->belongsTo(Bank::class);
    }
    
    public function currency(){
        return $this->belongsTo(Currency::class);
    }
    
    public function customer(){
        return $this->belongsTo(Customer::class);
    }
}
