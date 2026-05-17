<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\RegistrationApprovalCodeMail;
use App\Models\PrintTenant;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    /**
     * Display the registration view.
     */
    public function create(): View
    {
        return view('auth.entry');
    }

    public function showConfirmation(Request $request): View|RedirectResponse
    {
        if (! $request->session()->has('registration.pending')) {
            return redirect()->route('register')->withErrors([
                'register' => 'Подайте заявку на реєстрацію ще раз.',
            ]);
        }

        return view('auth.register-confirm');
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $this->ensureIsNotRateLimited($request);

        $request->validate([
            'company_name' => ['required', 'string', 'max:255'],
            'tenant_code' => ['nullable', 'string', 'max:64', 'regex:/^[a-zA-Z0-9\-_]+$/'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $approvalCode = $this->generateApprovalCode();
        $expiresAt = now()->addMinutes((int) config('registration.code_ttl_minutes', 30));

        $registrationData = [
            'ip_address' => (string) $request->ip(),
            'company_name' => (string) $request->string('company_name'),
            'tenant_code' => $request->filled('tenant_code') ? (string) $request->string('tenant_code') : null,
            'name' => (string) $request->string('name'),
            'email' => (string) $request->string('email')->lower(),
            'password_hash' => Hash::make((string) $request->string('password')),
            'approval_code_hash' => Hash::make($approvalCode),
            'approval_code_expires_at' => $expiresAt->toIso8601String(),
        ];

        Mail::to((string) config('registration.admin_email'))
            ->send(new RegistrationApprovalCodeMail($registrationData, $approvalCode));

        $request->session()->put('registration.pending', $registrationData);
        $request->session()->put('registration.confirm_email', $registrationData['email']);
        RateLimiter::hit($this->registrationThrottleKey($request), 86400);

        return redirect()->route('register.confirm.show')->with([
            'registration_status' => 'Вам має надійти код від адміністрації сервісу.',
        ]);
    }

    public function confirm(Request $request): RedirectResponse
    {
        $pendingRegistration = $request->session()->get('registration.pending');

        if (! is_array($pendingRegistration)) {
            return redirect()->route('register')->withErrors([
                'register' => 'Подайте заявку на реєстрацію ще раз.',
            ]);
        }

        $expiresAt = now()->parse($pendingRegistration['approval_code_expires_at']);

        if ($expiresAt->isPast()) {
            $this->clearPendingRegistration($request);

            return redirect()->route('register')->withErrors([
                'register' => 'Термін дії коду минув. Подайте заявку ще раз.',
            ]);
        }

        if ($response = $this->ensureConfirmationIsNotRateLimited($request)) {
            return $response;
        }

        $approvalCode = (string) $request->string('approval_code');

        if (! preg_match('/^\d{6}$/', $approvalCode)) {
            return $this->handleInvalidConfirmationAttempt($request, 'Код має складатися з 6 цифр.');
        }

        if (! Hash::check($approvalCode, $pendingRegistration['approval_code_hash'])) {
            return $this->handleInvalidConfirmationAttempt($request, 'Невірний код підтвердження.');
        }

        if (User::query()->where('email', $pendingRegistration['email'])->exists()) {
            $this->clearPendingRegistration($request);

            return redirect()->route('register')->withErrors([
                'register' => 'Цей email вже зареєстрований.',
            ]);
        }

        $user = DB::transaction(function () use ($pendingRegistration): User {
            $tenantCode = $this->makeUniqueTenantCode((string) ($pendingRegistration['tenant_code'] ?: $pendingRegistration['company_name']));

            $tenant = PrintTenant::query()->create([
                'code' => $tenantCode,
                'name' => $pendingRegistration['company_name'],
                'is_active' => true,
            ]);

            $user = User::query()->create([
                'tenant_id' => $tenant->id,
                'name' => $pendingRegistration['name'],
                'email' => $pendingRegistration['email'],
                'password' => $pendingRegistration['password_hash'],
                'role' => 'owner',
                'is_active' => true,
            ]);

            $user->forceFill([
                'email_verified_at' => now(),
            ])->save();

            return $user;
        });

        RateLimiter::clear($this->confirmationThrottleKey($request));
        $this->clearPendingRegistration($request);

        event(new Registered($user));

        Auth::login($user);

        return redirect(route('dashboard', absolute: false));
    }

    private function makeUniqueTenantCode(string $raw): string
    {
        $base = Str::of($raw)->lower()->slug('-')->limit(48, '')->value();
        if ($base === '') {
            $base = 'tenant';
        }

        $code = $base;
        $i = 1;

        while (PrintTenant::query()->where('code', $code)->exists()) {
            $code = $base.'-'.$i;
            $i++;
        }

        return $code;
    }

    private function ensureIsNotRateLimited(Request $request): void
    {
        $maxAttempts = (int) config('registration.daily_ip_limit', 3);

        if (! RateLimiter::tooManyAttempts($this->registrationThrottleKey($request), $maxAttempts)) {
            return;
        }

        throw ValidationException::withMessages([
            'register' => 'Ви втомилися, спробуйте завтра.',
        ]);
    }

    private function registrationThrottleKey(Request $request): string
    {
        return 'registration-start|'.$request->ip();
    }

    private function confirmationThrottleKey(Request $request): string
    {
        return 'registration-code|'.$request->ip();
    }

    private function ensureConfirmationIsNotRateLimited(Request $request): ?RedirectResponse
    {
        if (! RateLimiter::tooManyAttempts($this->confirmationThrottleKey($request), 3)) {
            return null;
        }

        $this->clearPendingRegistration($request);

        return redirect()->route('register')->withErrors([
            'register' => 'Забагато невірних спроб. Подайте заявку ще раз.',
        ]);
    }

    private function clearPendingRegistration(Request $request): void
    {
        $request->session()->forget([
            'registration.pending',
            'registration.confirm_email',
        ]);
    }

    private function generateApprovalCode(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    private function handleInvalidConfirmationAttempt(Request $request, string $message): RedirectResponse
    {
        RateLimiter::hit($this->confirmationThrottleKey($request), 1800);

        if (RateLimiter::tooManyAttempts($this->confirmationThrottleKey($request), 3)) {
            $this->clearPendingRegistration($request);

            return redirect()->route('register')->withErrors([
                'register' => 'Забагато невірних спроб. Подайте заявку ще раз.',
            ]);
        }

        throw ValidationException::withMessages([
            'approval_code' => $message,
        ]);
    }
}
