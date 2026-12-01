<?php

namespace Tests\Feature;

use App\Mail\OtpVerificationMail;
use App\Models\PasswordOtp;
use App\Models\Siswa;
use App\Models\User;
use App\Models\WaliMurid;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class GoogleEmailOtpLinkTest extends TestCase
{
    use RefreshDatabase;

    private function createSiswaUser(string $nis = '2026001', string $nama = 'Budi Santoso'): User
    {
        $wali = WaliMurid::create([
            'nama' => 'Wali '.$nama,
            'nomor_hp' => '081234567890',
        ]);

        $siswa = Siswa::create([
            'nis' => $nis,
            'nama_siswa' => $nama,
            'angkatan' => 2026,
            'alamat' => 'Jl. Pendidikan No. 1',
            'tanggal_lahir' => '2013-05-10',
            'jenis_kelamin' => 'L',
            'agama' => 'Islam',
            'wali_murid_id' => $wali->id,
            'status' => 'aktif',
        ]);

        return User::create([
            'name' => $nama,
            'username' => $nis,
            'email' => $nis.'@siswa.learnpoint.sch.id',
            'password' => Hash::make('siswa1234'),
            'role' => 'siswa',
            'status' => 'aktif',
            'siswa_id' => $siswa->id,
        ]);
    }

    public function test_web_siswa_can_request_reload_handle_wrong_otp_and_verify_google_email(): void
    {
        Mail::fake();
        $user = $this->createSiswaUser();
        RateLimiter::clear('email-link-cooldown:'.$user->siswa->id);

        $capturedCode = null;

        $response = $this->actingAs($user)
            ->post(route('profile.google-email.request'), [
                'email_google' => '  Budi.Test@Gmail.com ',
            ]);

        $response->assertRedirect(route('profile.google-email.edit'));
        $response->assertSessionHas('success');

        Mail::assertSent(OtpVerificationMail::class, function (OtpVerificationMail $mail) use (&$capturedCode) {
            $capturedCode = $mail->code;

            return $mail->hasTo('budi.test@gmail.com')
                && $mail->purpose === 'email_link'
                && preg_match('/^\d{6}$/', $mail->code) === 1;
        });

        $this->assertNotNull($capturedCode);
        $this->assertDatabaseHas('password_otps', [
            'siswa_id' => $user->siswa->id,
            'destination' => 'budi.test@gmail.com',
            'purpose' => 'email_link',
            'consumed_at' => null,
        ]);

        // Reloading the page must still show the OTP verification step from DB state
        $this->actingAs($user)
            ->get(route('profile.google-email.edit'))
            ->assertOk()
            ->assertSee('Kode OTP 6 Digit')
            ->assertSee('budi.test@gmail.com');

        // Wrong OTP must keep user on OTP verification step with validation error
        $wrongCode = $capturedCode === '000000' ? '111111' : '000000';
        $this->actingAs($user)
            ->post(route('profile.google-email.verify'), ['otp' => $wrongCode])
            ->assertRedirect(route('profile.google-email.edit'))
            ->assertSessionHasErrors('otp');

        $this->actingAs($user)
            ->get(route('profile.google-email.edit'))
            ->assertOk()
            ->assertSee('Kode OTP 6 Digit');

        // Valid OTP verifies and links Google email
        $this->actingAs($user)
            ->post(route('profile.google-email.verify'), ['otp' => $capturedCode])
            ->assertRedirect(route('profile.show'))
            ->assertSessionHas('success');

        $user->siswa->refresh();
        $this->assertSame('budi.test@gmail.com', $user->siswa->email_google);
        $this->assertNotNull($user->siswa->email_google_verified_at);
    }

    public function test_web_cooldown_and_cancel_pending_email_work_correctly(): void
    {
        Mail::fake();
        $user = $this->createSiswaUser('2026002', 'Siti Rahma');
        RateLimiter::clear('email-link-cooldown:'.$user->siswa->id);

        $this->actingAs($user)
            ->post(route('profile.google-email.request'), ['email_google' => 'siti@gmail.com'])
            ->assertRedirect(route('profile.google-email.edit'));

        // Immediate second request hits cooldown without sending another mail
        $this->actingAs($user)
            ->post(route('profile.google-email.request'), ['email_google' => 'siti@gmail.com'])
            ->assertRedirect(route('profile.google-email.edit'))
            ->assertSessionHas('warning');

        Mail::assertSentTimes(OtpVerificationMail::class, 1);

        // Cancel clears pending OTP and returns to email input form
        $this->actingAs($user)
            ->post(route('profile.google-email.cancel'))
            ->assertRedirect(route('profile.google-email.edit'));

        $this->assertDatabaseMissing('password_otps', [
            'siswa_id' => $user->siswa->id,
            'purpose' => 'email_link',
            'consumed_at' => null,
        ]);

        $this->actingAs($user)
            ->get(route('profile.google-email.edit'))
            ->assertOk()
            ->assertSee('Alamat Email Google');
    }

    public function test_web_mail_delivery_failure_rolls_back_otp_and_shows_error(): void
    {
        $user = $this->createSiswaUser('2026003', 'Andi Pratama');
        RateLimiter::clear('email-link-cooldown:'.$user->siswa->id);

        Mail::shouldReceive('to')
            ->once()
            ->with('andi@gmail.com')
            ->andThrow(new \RuntimeException('SMTP connection refused'));

        $this->actingAs($user)
            ->post(route('profile.google-email.request'), ['email_google' => 'andi@gmail.com'])
            ->assertRedirect(route('profile.google-email.edit'))
            ->assertSessionHas('error');

        $this->assertDatabaseCount('password_otps', 0);
    }

    public function test_api_siswa_can_link_and_verify_google_email(): void
    {
        Mail::fake();
        $user = $this->createSiswaUser('2026004', 'Dina Putri');
        RateLimiter::clear('email-link-cooldown:'.$user->siswa->id);
        Sanctum::actingAs($user);

        $capturedCode = null;

        $this->postJson('/api/profile/google-email/link', [
            'email_google' => 'dina.putri@gmail.com',
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.destination_email', 'dina.putri@gmail.com')
            ->assertJsonPath('data.resend_after_seconds', 60);

        Mail::assertSent(OtpVerificationMail::class, function (OtpVerificationMail $mail) use (&$capturedCode) {
            $capturedCode = $mail->code;

            return $mail->hasTo('dina.putri@gmail.com');
        });

        // Second immediate call returns 429 cooldown
        $this->postJson('/api/profile/google-email/link', [
            'email_google' => 'dina.putri@gmail.com',
        ])->assertStatus(429);

        // Wrong OTP returns 422
        $wrongCode = $capturedCode === '000000' ? '111111' : '000000';
        $this->postJson('/api/profile/google-email/verify', ['otp' => $wrongCode])
            ->assertStatus(422);

        // Valid OTP returns 200 and updates detail
        $this->postJson('/api/profile/google-email/verify', ['otp' => $capturedCode])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.detail.email_google', 'dina.putri@gmail.com');

        $this->assertNotNull(PasswordOtp::where('siswa_id', $user->siswa->id)->first()?->consumed_at);
    }

    public function test_api_mail_delivery_failure_returns_502_and_rolls_back_otp(): void
    {
        $user = $this->createSiswaUser('2026005', 'Rudi Hartono');
        RateLimiter::clear('email-link-cooldown:'.$user->siswa->id);
        Sanctum::actingAs($user);

        Mail::shouldReceive('to')
            ->once()
            ->with('rudi@gmail.com')
            ->andThrow(new \RuntimeException('SMTP timeout'));

        $this->postJson('/api/profile/google-email/link', [
            'email_google' => 'rudi@gmail.com',
        ])
            ->assertStatus(502)
            ->assertJsonPath('success', false);

        $this->assertDatabaseCount('password_otps', 0);
    }
}
