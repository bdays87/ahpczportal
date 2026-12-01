<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerSageStatement;
use App\Models\Customerprofession;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Sage statements shown on the customer profile. The portal cannot reach Sage (it is on the office
 * network), so it records a request which the connector picks up and answers.
 */
class SageStatements
{
    /** The customer's Sage account codes: the code Sage gave, otherwise the registration number. */
    public function codes(Customer $customer): Collection
    {
        return Customerprofession::where('customer_id', $customer->id)->orderBy('id')->get()
            ->map(fn ($p) => trim((string) ($p->sage_customer_code ?: $p->registrationnumber)))
            ->filter()->unique()->values();
    }

    /** What is held for the customer's current codes. */
    public function accounts(Customer $customer): Collection
    {
        return CustomerSageStatement::where('customer_id', $customer->id)
            ->whereIn('sage_customer_code', $this->codes($customer))
            ->orderBy('id')->get();
    }

    /** Ask the connector for fresh figures. Returns the number of accounts asked for. */
    public function request(Customer $customer, ?string $from = null, ?string $to = null): int
    {
        $from = $this->date($from) ?? now()->startOfYear();
        $to = $this->date($to) ?? now();
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        $codes = $this->codes($customer);
        foreach ($codes as $code) {
            CustomerSageStatement::updateOrCreate(
                ['customer_id' => $customer->id, 'sage_customer_code' => $code],
                ['requested_at' => now(), 'request_from' => $from->toDateString(), 'request_to' => $to->toDateString(), 'sage_error' => null],
            );
        }

        return $codes->count();
    }

    private function date(?string $value): ?Carbon
    {
        return $value && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? Carbon::parse($value) : null;
    }
}
