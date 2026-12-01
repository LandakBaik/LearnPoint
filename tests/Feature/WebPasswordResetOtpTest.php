<?php

namespace Tests\Feature;

use App\Mail\OtpVerificationMail;
use App\Models\Siswa;
use App\Models\User;
use App\Models\WaliMurid;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class WebPasswordResetOtpTest extends TestCase
{
    use RefreshDatabase;

    private function createSiswaUser(string $nis, ?string $emailGoogle = null, bool $verified = false): User
    {
        $wali = WaliMurid::create([
            'nama' => 'Wali '.$nis,
            'nomor_hp' => '08123456'.$nis,
        ]);

        $siswa = Siswa::create([
            'nis' => $nis,
            'nama_siswa' => 'Siswa '.$nis,
            'angkatan' => 2026,
            'alamat' => 'Jl. Pendidikan No. 10',
            'tanggal_lahir' => '2013-02-02',
            'jenis_kelamin' => 'L',
            'agama' => 'Islam',
            'wali_murid_id' => $wali->id,
            'email_google' => $emailGoogle,
            'email_google_verified_at' => $verified ? now() : null,
            'status' => 'aktif',
        ]);

        return User::create([
            'name' => 'Siswa '.$nis,
            'username' => $nis,
            'email' => $nis.'@siswa.learnpoint.sch.id',
            'password' => Hash::make('siswa1234'),
            'role' => 'siswa',
            'status' => 'aktif',
            'siswa_id' => $siswa->id,
        ]);
    }

    public function test_login_page_shows_forgot_password_link_and_page_renders(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee(route('password.request'))
            ->assertSee('Lupa sandi?');

        $this->get(route('password.request'))
            ->assertOk()
            ->assertSee('Lupa Kata Sandi')
            ->assertSee('Kirim Kode OTP');
    }

    public function test_siswa_can_reset_password_via_web_otp_using_nis(): void
    {
        Mail::fake();
        $user = $this->createSiswaUser('3001', 'siswa3001@gmail.com', true);
        RateLimiter::clear('password-otp-cooldown:3001');
        RateLimiter::clear('password-otp-web:127.0.0.1');

        $capturedCode = null;

        $this->post(route('password.otp.send'), ['identifier' => '3001'])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('status')
            ->assertSessionHas('password_reset_nis', '3001');

        Mail::assertSent(OtpVerificationMail::class, function (OtpVerificationMail $mail) use (&$capturedCode) {
            $capturedCode = $mail->code;

            return $mail->hasTo('siswa3001@gmail.com') && $mail->purpose === 'password_reset';
        });

        $this->assertNotNull($capturedCode);

        // Step 2: Reloading /forgot-password shows OTP-only form (no password input yet)
        $this->get(route('password.request'))
            ->assertOk()
            ->assertSee('Verifikasi Kode OTP')
            ->assertDontSee('Simpan Kata Sandi Baru');

        // Cannot bypass Step 2 by posting directly to reset
        $this->post(route('password.reset.submit'), [
            'password' => 'barusekali123',
            'password_confirmation' => 'barusekali123',
        ])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('error');

        // Step 2: Wrong OTP stays on OTP step with error
        $wrongCode = $capturedCode === '000000' ? '111111' : '000000';
        $this->post(route('password.otp.verify'), ['otp' => $wrongCode])
            ->assertRedirect(route('password.request'))
            ->assertSessionHasErrors('otp');

        // Step 2: Valid OTP advances to Step 3 (New Password form)
        $this->post(route('password.otp.verify'), ['otp' => $capturedCode])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('password_reset_verified_otp_id');

        $this->get(route('password.request'))
            ->assertOk()
            ->assertSee('Buat Kata Sandi Baru')
            ->assertSee('Simpan Kata Sandi Baru')
            ->assertDontSee('Verifikasi Kode OTP');

        // Step 3: Submit new password resets password and redirects to login with status
        $this->post(route('password.reset.submit'), [
            'password' => 'barusekali123',
            'password_confirmation' => 'barusekali123',
        ])
            ->assertRedirect(route('login'))
            ->assertSessionHas('status');

        $this->assertTrue(Hash::check('barusekali123', $user->fresh()->password));
    }

    public function test_siswa_can_request_otp_using_linked_google_email(): void
    {
        Mail::fake();
        $this->createSiswaUser('3002', 'linked3002@gmail.com', true);
        RateLimiter::clear('password-otp-cooldown:3002');
        RateLimiter::clear('password-otp-web:127.0.0.1');

        $this->post(route('password.otp.send'), ['identifier' => 'LINKED3002@GMAIL.COM'])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('password_reset_nis', '3002');

        Mail::assertSent(OtpVerificationMail::class, fn (OtpVerificationMail $mail) => $mail->hasTo('linked3002@gmail.com'));
    }

    public function test_unverified_siswa_gets_clear_error_without_sending_mail(): void
    {
        Mail::fake();
        $this->createSiswaUser('3003', null, false);
        RateLimiter::clear('password-otp-web:127.0.0.1');

        $this->post(route('password.otp.send'), ['identifier' => '3003'])
            ->assertRedirect(route('password.request'))
            ->assertSessionHasErrors('identifier');

        Mail::assertNothingSent();
    }

    public function test_api_three_step_password_reset_flow_and_contact_admin_fallback(): void
    {
        Mail::fake();
        $unlinked = $this->createSiswaUser('4001', null, false);
        $linked = $this->createSiswaUser('4002', 'siswa4002@gmail.com', true);
        RateLimiter::clear('password-otp-ip:127.0.0.1');
        RateLimiter::clear('password-otp-cooldown:4002');

        // Unlinked account returns 422 with contact_admin = true
        $this->postJson('/api/password/otp', ['nis' => $unlinked->username])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('data.contact_admin', true)
            ->assertJsonPath('data.reason', 'email_not_linked');

        Mail::assertNothingSent();

        // Linked account sends OTP
        $capturedCode = null;
        $this->postJson('/api/password/otp', ['nis' => $linked->username])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.nis', '4002')
            ->assertJsonPath('data.resend_after_seconds', 60);

        Mail::assertSent(OtpVerificationMail::class, function (OtpVerificationMail $mail) use (&$capturedCode) {
            $capturedCode = $mail->code;

            return $mail->hasTo('siswa4002@gmail.com') && $mail->purpose === 'password_reset';
        });

        $this->assertNotNull($capturedCode);

        // Step 2: Wrong OTP rejected
        $wrongCode = $capturedCode === '000000' ? '111111' : '000000';
        $this->postJson('/api/password/verify-otp', [
            'nis' => '4002',
            'otp' => $wrongCode,
        ])->assertStatus(422);

        // Step 2: Valid OTP succeeds without consuming yet
        $this->postJson('/api/password/verify-otp', [
            'nis' => '4002',
            'otp' => $capturedCode,
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.verified', true);

        // Step 3: Reset password with verified OTP
        $this->postJson('/api/password/reset', [
            'nis' => '4002',
            'otp' => $capturedCode,
            'password' => 'sandibaru123',
            'password_confirmation' => 'sandibaru123',
        ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertTrue(Hash::check('sandibaru123', $linked->fresh()->password));
    }
}
