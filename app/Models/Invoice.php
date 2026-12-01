<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Invoice extends Model
{
    /** Every invoice number is this prefix followed by a running number: 1, 2, 3, ... */
    public const NUMBER_PREFIX = 'INV20261114';

    public static function numberFor($sequence): string
    {
        return self::NUMBER_PREFIX.$sequence;
    }

    /** Take the next number from the counter. The row lock keeps simultaneous invoices from sharing a number. */
    public static function nextSequence(): int
    {
        return DB::transaction(function () {
            $row = DB::table('invoice_sequences')->where('name', 'invoice')->lockForUpdate()->first();
            if (! $row) {
                DB::table('invoice_sequences')->insert(['name' => 'invoice', 'last_number' => 0, 'created_at' => now(), 'updated_at' => now()]);
                $row = (object) ['last_number' => 0];
            }
            $next = (int) $row->last_number + 1;
            DB::table('invoice_sequences')->where('name', 'invoice')->update(['last_number' => $next, 'updated_at' => now()]);

            return $next;
        });
    }

    protected static function booted()
    {
        // Whatever number the caller supplied is replaced right after creation with the next in sequence.
        static::created(function (Invoice $invoice) {
            $invoice->invoice_number = self::numberFor(self::nextSequence());
            $invoice->saveQuietly();
        });
    }

    public function currency(){
        return $this->belongsTo(Currency::class);
    }
    public function customer(){
        return $this->belongsTo(Customer::class);
    }
    /** The profession this invoice was raised for; null for invoices not tied to one. */
    public function professionId(): ?int
    {
        $id = match ($this->source) {
            'customerprofession' => $this->source_id,
            'customerapplication' => Customerapplication::whereKey($this->source_id)->value('customerprofession_id'),
            default => null,
        };

        // An invoice whose application or profession was removed counts as not tied to one
        return $id && Customerprofession::whereKey($id)->exists() ? (int) $id : null;
    }

    /**
     * The Sage account the invoice posts to: that of its own profession, otherwise (an invoice not
     * tied to a profession) the customer's first account. Null until that account is in Sage.
     */
    public function sageAccount(?array $codes = null): ?Customerprofession
    {
        $professionId = $this->professionId();

        return Customerprofession::inSage($codes)
            ->where('customer_id', $this->customer_id)
            ->when($professionId, fn ($q) => $q->whereKey($professionId))
            ->orderBy('id')
            ->first();
    }

    /** Invoices whose Sage account (see sageAccount) already exists. */
    public function scopeWithSageAccount($query, ?array $codes = null)
    {
        $accounts = fn () => Customerprofession::inSage($codes)->select('id');
        $tied = ['customerprofession', 'customerapplication'];

        return $query->where(fn ($q) => $q
            ->where(fn ($w) => $w->where('source', 'customerprofession')->whereIn('source_id', $accounts()))
            ->orWhere(fn ($w) => $w->where('source', 'customerapplication')
                ->whereIn('source_id', Customerapplication::whereIn('customerprofession_id', $accounts())->select('id')))
            ->orWhere(fn ($w) => $w
                // Not tied to a profession, or tied to one that has since been removed
                ->where(fn ($s) => $s->whereNull('source')->orWhereNotIn('source', $tied)
                    ->orWhere(fn ($o) => $o->where('source', 'customerprofession')->whereNotIn('source_id', Customerprofession::select('id')))
                    ->orWhere(fn ($o) => $o->where('source', 'customerapplication')->whereNotIn('source_id',
                        Customerapplication::whereIn('customerprofession_id', Customerprofession::select('id'))->select('id'))))
                ->whereHas('customer.customerprofessions', fn ($p) => $p->inSage($codes))));
    }

    /**
     * Invoices that became relevant since the date: raised or paid, or the registration or
     * application they paid for was decided (approval can come long after payment).
     */
    public function scopeActiveSince($query, $since)
    {
        return $query->where(fn ($q) => $q->where('created_at', '>=', $since)
            ->orWhereHas('receipts', fn ($r) => $r->where('created_at', '>=', $since))
            ->orWhere(fn ($w) => $w->where('source', 'customerapplication')
                ->whereIn('source_id', Customerapplication::where('status', 'APPROVED')->where('updated_at', '>=', $since)->select('id')))
            ->orWhere(fn ($w) => $w->where('source', 'customerprofession')
                ->where(fn ($p) => $p
                    ->whereIn('source_id', Customerregistration::where('status', 'APPROVED')->where('updated_at', '>=', $since)->select('customerprofession_id'))
                    // 1 = the new application raised with the registration
                    ->orWhereIn('source_id', Customerapplication::where('status', 'APPROVED')->where('applicationtype_id', 1)
                        ->where('updated_at', '>=', $since)->select('customerprofession_id')))));
    }

    public function settlementsplit(){
        return $this->belongsTo(Settlementsplit::class,'settlementsplit_id','id');
    }
    public function proofofpayment(){
        return $this->hasMany(Proofofpayment::class);
    }
    public function receipts(){
        return $this->hasMany(Receipt::class);
    }
}
