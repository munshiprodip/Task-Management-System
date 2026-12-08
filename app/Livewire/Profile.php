<?php

namespace App\Livewire;

use App\Support\PasswordPolicy;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('My Profile')]
class Profile extends Component
{
    public string $name = '';

    public string $theme = 'system';

    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(): void
    {
        $user = Auth::user();
        $this->name = $user->name;
        $this->theme = $user->theme ?? 'system';
    }

    public function updateProfile(): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:150'],
            'theme' => ['required', 'in:light,dark,system'],
        ]);

        $user = Auth::user();
        $user->name = trim($validated['name']);
        $user->theme = $validated['theme'];
        $user->save();

        $this->dispatch('theme-changed', theme: $user->theme);
        session()->flash('status', 'Profile preferences updated.');
    }

    public function updatePassword(): void
    {
        $validated = $this->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'confirmed', 'different:current_password', PasswordPolicy::rule()],
        ]);

        $user = Auth::user();
        $user->password = Hash::make($validated['password']);
        $user->save();

        $this->reset(['current_password', 'password', 'password_confirmation']);
        session()->flash('status', 'Password updated.');
    }

    public function render()
    {
        return view('livewire.profile', [
            'user' => Auth::user(),
        ]);
    }
}
