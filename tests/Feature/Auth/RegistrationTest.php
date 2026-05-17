<?php

namespace Tests\Feature\Auth;

use App\Mail\RegistrationApprovalCodeMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    public function test_registration_redirects_to_confirmation_and_sends_code_to_admin(): void
    {
        Mail::fake();

        $response = $this->post('/register', [
            'company_name' => 'Test Company',
            'tenant_code' => 'test-company',
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertGuest();
        $response->assertRedirect(route('register.confirm.show'));
        $response->assertSessionHas('registration.pending');
        $response->assertSessionHas('registration.confirm_email', 'test@example.com');

        Mail::assertSent(RegistrationApprovalCodeMail::class, function (RegistrationApprovalCodeMail $mail) {
            return $mail->hasTo(config('registration.admin_email'))
                && $mail->registrationData['email'] === 'test@example.com'
                && preg_match('/^\d{6}$/', $mail->approvalCode) === 1;
        });
    }

    public function test_confirmation_screen_requires_pending_registration_in_session(): void
    {
        $this->get('/register/confirm')
            ->assertRedirect(route('register'))
            ->assertSessionHasErrors([
                'register' => 'Подайте заявку на реєстрацію ще раз.',
            ]);
    }

    public function test_pending_registration_can_be_confirmed_with_valid_code(): void
    {
        Mail::fake();

        $this->post('/register', [
            'company_name' => 'Test Company',
            'tenant_code' => 'test-company',
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $sentMail = null;

        Mail::assertSent(RegistrationApprovalCodeMail::class, function (RegistrationApprovalCodeMail $mail) use (&$sentMail) {
            if ($mail->registrationData['email'] === 'test@example.com') {
                $sentMail = $mail;

                return true;
            }

            return false;
        });

        $response = $this->post('/register/confirm', [
            'approval_code' => $sentMail?->approvalCode,
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertDatabaseHas('users', [
            'email' => 'test@example.com',
            'name' => 'Test User',
        ]);
        $this->assertFalse(session()->has('registration.pending'));
    }

    public function test_registration_is_limited_after_three_attempts_per_ip(): void
    {
        Mail::fake();

        foreach (range(1, 3) as $attempt) {
            $response = $this->post('/register', [
                'company_name' => 'Test Company '.$attempt,
                'tenant_code' => 'test-company-'.$attempt,
                'name' => 'Test User '.$attempt,
                'email' => 'test'.$attempt.'@example.com',
                'password' => 'password',
                'password_confirmation' => 'password',
            ]);

            $response->assertSessionHasNoErrors();
        }

        $blocked = $this->post('/register', [
            'company_name' => 'Blocked Company',
            'tenant_code' => 'blocked-company',
            'name' => 'Blocked User',
            'email' => 'blocked@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $blocked->assertSessionHasErrors([
            'register' => 'Ви втомилися, спробуйте завтра.',
        ]);
    }

    public function test_confirmation_rejects_invalid_code(): void
    {
        Mail::fake();

        $this->post('/register', [
            'company_name' => 'Test Company',
            'tenant_code' => 'test-company',
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response = $this->post('/register/confirm', [
            'approval_code' => '654321',
        ]);

        $response->assertSessionHasErrors([
            'approval_code' => 'Невірний код підтвердження.',
        ]);
        $this->assertGuest();
        $this->assertTrue(session()->has('registration.pending'));
    }

    public function test_confirmation_is_blocked_after_three_invalid_codes(): void
    {
        Mail::fake();

        $this->post('/register', [
            'company_name' => 'Test Company',
            'tenant_code' => 'test-company',
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        foreach (range(1, 2) as $attempt) {
            $this->post('/register/confirm', [
                'approval_code' => '654321',
            ]);
        }

        $blocked = $this->post('/register/confirm', [
            'approval_code' => '654321',
        ]);

        $blocked->assertRedirect(route('register'));
        $blocked->assertSessionHasErrors([
            'register' => 'Забагато невірних спроб. Подайте заявку ще раз.',
        ]);
        $this->assertFalse(session()->has('registration.pending'));
    }

    public function test_confirmation_counts_malformed_codes_toward_limit(): void
    {
        Mail::fake();

        $this->post('/register', [
            'company_name' => 'Test Company',
            'tenant_code' => 'test-company',
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response = $this->post('/register/confirm', [
            'approval_code' => '21211',
        ]);

        $response->assertSessionHasErrors([
            'approval_code' => 'Код має складатися з 6 цифр.',
        ]);

        $this->post('/register/confirm', ['approval_code' => '11111']);
        $blocked = $this->post('/register/confirm', ['approval_code' => '22222']);

        $blocked->assertRedirect(route('register'));
        $blocked->assertSessionHasErrors([
            'register' => 'Забагато невірних спроб. Подайте заявку ще раз.',
        ]);
    }

    protected function tearDown(): void
    {
        RateLimiter::clear('registration-start|127.0.0.1');
        RateLimiter::clear('registration-code|127.0.0.1');

        parent::tearDown();
    }
}
