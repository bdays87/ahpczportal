<?php

namespace App\Livewire;

use App\Models\Notice;
use Livewire\Attributes\Layout;
use Livewire\Component;

class Welcome extends Component
{
    #[Layout('components.layouts.plain')]
    public function render()
    {
        return view('livewire.welcome', ['notices' => Notice::current()->get()]);
    }
}
