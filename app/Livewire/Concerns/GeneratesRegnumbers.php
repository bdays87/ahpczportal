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

    /** Where the letters go: none, prefix (E528197) or suffix (528197E). */
    public string $generate_position = 'none';

    public string $generate_number = '';

    /** Starts as the profession's prefix; staff can write it the way they want it. */
    public string $generate_letters = '';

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
        $this->generate_position = 'none';
        $this->generate_number = trim((string) $profession->customer?->regnumber);
        $this->generate_letters = trim((string) $profession->profession?->prefix);
        $this->generatemodal = true;
    }

    /** Choosing prefix or suffix, or changing the letters, rewrites the suggested number. */
    public function updatedGeneratePosition()
    {
        // The profession prefix is a sensible start in front, but not at the end: a suffix is typed
        $prefix = trim((string) Customerprofession::with('profession')->find($this->generate_id)?->profession?->prefix);
        if ($this->generate_position === 'suffix' && trim($this->generate_letters) === $prefix) {
            $this->generate_letters = '';
        } elseif ($this->generate_position === 'prefix' && $this->generate_letters === '') {
            $this->generate_letters = $prefix;
        }
        $this->suggestnumber();
    }

    public function updatedGenerateLetters()
    {
        $this->suggestnumber();
    }

    private function suggestnumber(): void
    {
        $base = trim((string) Customerprofession::with('customer')->find($this->generate_id)?->customer?->regnumber);
        if ($base === '') {
            return;
        }
        // Spaces or dashes typed between the letters and the number are kept: they are part of how it looks
        $this->generate_number = match ($this->generate_position) {
            'prefix' => ltrim($this->generate_letters).$base,
            'suffix' => $base.rtrim($this->generate_letters),
            default => $base,
        };
    }

    public function generatenumber(icustomerprofessionInterface $professions)
    {
        if (! self::maygenerate() || ! $this->generatable()->whereKey($this->generate_id)->exists()) {
            $this->error('You do not have permission to generate registration numbers.');

            return;
        }

        $this->resetValidation();
        $response = $professions->generateregnumber($this->generate_id, $this->generate_position, $this->generate_number, $this->generate_letters);

        if ($response['status'] !== 'success') {
            $this->addError('generate_number', $response['message']);

            return;
        }

        $this->generatemodal = false;
        $this->reset(['generate_id', 'generate_for', 'generate_number', 'generate_position', 'generate_letters']);
        $this->success($response['message']);
        $this->aftergenerated();
    }

    protected function aftergenerated(): void {}
}
