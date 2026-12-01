<?php

namespace App\Livewire\Concerns;

use App\Interfaces\icustomerprofessionInterface;
use App\Models\Customerprofession;
use Livewire\Attributes\Locked;

/**
 * The "Generate registration number" box, shared by the customer profile, the profession page and
 * the list of practitioners waiting for a number. Components using it must also use Mary's Toast.
 */
trait GeneratesRegnumbers
{
    public bool $generatemodal = false;

    #[Locked]
    public $generate_id = null;

    #[Locked]
    public string $generate_for = '';

    public bool $generate_prefix = false;

    public string $generate_number = '';

    /** Starts as the profession's prefix; staff can write it the way they want it. */
    public string $generate_prefixtext = '';

    public static function maygenerate(): bool
    {
        $user = auth()->user();

        return $user !== null && ($user->can('customers.modify') || $user->can('registrations.approve'));
    }

    /** Components limited to one customer override this. */
    protected function generatable(): \Illuminate\Database\Eloquent\Builder
    {
        return Customerprofession::query();
    }

    public function opengenerate($id)
    {
        if (! self::maygenerate()) {
            $this->error('You do not have permission to generate registration numbers.');

            return;
        }
        $profession = $this->generatable()->awaitingNumber()->with('customer', 'profession')->find($id);
        if (! $profession) {
            $this->error('This profession already has a number, or is not approved yet.');

            return;
        }

        $this->resetValidation();
        $this->generate_id = $profession->id;
        $this->generate_for = trim(($profession->customer->name ?? '').' '.($profession->customer->surname ?? '')).' - '.($profession->profession->name ?? '');
        $this->generate_prefix = false;
        $this->generate_number = trim((string) $profession->customer?->regnumber);
        $this->generate_prefixtext = trim((string) $profession->profession?->prefix);
        $this->generatemodal = true;
    }

    /** Ticking the box, or changing the prefix, rewrites the suggested number. */
    public function updatedGeneratePrefix()
    {
        $this->suggestnumber();
    }

    public function updatedGeneratePrefixtext()
    {
        $this->suggestnumber();
    }

    private function suggestnumber(): void
    {
        $base = trim((string) Customerprofession::with('customer')->find($this->generate_id)?->customer?->regnumber);
        if ($base === '') {
            return;
        }
        // Spaces or dashes typed after the prefix are kept: they are part of how the number looks
        $this->generate_number = ($this->generate_prefix ? ltrim($this->generate_prefixtext) : '').$base;
    }

    public function generatenumber(icustomerprofessionInterface $professions)
    {
        if (! self::maygenerate() || ! $this->generatable()->whereKey($this->generate_id)->exists()) {
            $this->error('You do not have permission to generate registration numbers.');

            return;
        }

        $this->resetValidation();
        $response = $professions->generateregnumber($this->generate_id, $this->generate_prefix, $this->generate_number, $this->generate_prefixtext);

        if ($response['status'] !== 'success') {
            $this->addError('generate_number', $response['message']);

            return;
        }

        $this->generatemodal = false;
        $this->reset(['generate_id', 'generate_for', 'generate_number', 'generate_prefix', 'generate_prefixtext']);
        $this->success($response['message']);
        $this->aftergenerated();
    }

    protected function aftergenerated(): void {}
}
