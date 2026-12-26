<?php

declare(strict_types=1);

namespace App\Livewire\Staff;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Component;

final class Login extends Component
{
    public string $email = '';

    public string $password = '';

    public function login(): void
    {
        $this->validate(
            ['email' => ['required', 'email'], 'password' => ['required', 'string']],
            ['email.*' => 'Confira o e-mail.', 'password.*' => 'Digite a senha.'],
        );

        $email = mb_strtolower(mb_trim($this->email));
        $key = 'staff-login:'.hash('sha256', $email).':'.request()->ip();
        $password = $this->password;
        $this->reset('password');

        if (RateLimiter::tooManyAttempts($key, (int) config('seatline.limits.login_per_minute'))) {
            $this->addError('email', 'Muitas tentativas. Espere '.RateLimiter::availableIn($key).' segundos.');

            return;
        }

        RateLimiter::hit($key);

        if (! Auth::attempt(['email' => $email, 'password' => $password])) {
            $this->addError('email', 'E-mail ou senha não conferem.');

            return;
        }

        RateLimiter::clear($key);
        session()->regenerate();
        $this->redirectIntended(route('staff.floor'));
    }

    public function render(): View
    {
        return view('livewire.staff.login');
    }
}
