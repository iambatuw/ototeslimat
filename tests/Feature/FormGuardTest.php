<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\FormGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

class FormGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_honeypot_field_blocks_login(): void
    {
        $user = User::factory()->create(['email' => 'bot@example.test', 'password' => 'password123']);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password123',
            'company_url' => 'https://spam.example.test',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_too_fast_or_tampered_fguard_blocks_login(): void
    {
        $user = User::factory()->create(['email' => 'fast@example.test', 'password' => 'password123']);

        // 0 saniye (anında gönderim) reddedilir
        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password123',
            '_fguard' => FormGuard::token(),
        ])->assertSessionHasErrors('email');

        // Sahte token reddedilir
        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password123',
            '_fguard' => 'gecersiz-token',
        ])->assertSessionHasErrors('email');

        // 2 saniye önce oluşturulmuş geçerli token kabul edilir
        $validToken = Crypt::encryptString(json_encode(['t' => time() - 2, 'ip' => '127.0.0.1']));
        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password123',
            '_fguard' => $validToken,
            '_dfp' => 'deadbeef12345678',
        ])->assertRedirect('/kodlarim');

        $this->assertAuthenticatedAs($user);
    }

    public function test_session_invalidates_when_user_agent_changes(): void
    {
        $user = User::factory()->create(['email' => 'ua@example.test', 'password' => 'password123']);

        $this->withHeader('User-Agent', 'Mozilla/5.0 Chrome/120')
            ->post('/login', [
                'email' => $user->email,
                'password' => 'password123',
            ])->assertRedirect('/kodlarim');

        $this->withHeader('User-Agent', 'curl/8.0')
            ->get('/kodlarim')
            ->assertRedirect('/login');

        $this->assertGuest();
    }
}
