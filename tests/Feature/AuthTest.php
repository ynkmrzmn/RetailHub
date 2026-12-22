<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cashier = User::factory()->cashier()->forBranch(Branch::factory()->create())->create([
            'email' => 'cashier@retailhub.test',
        ]);
    }

    public function test_staff_can_log_in_and_receive_a_token(): void
    {
        $response = $this->postJson('/api/login', [
            'email' => 'CASHIER@retailhub.test',   // email is case-insensitive
            'password' => 'password',
        ]);

        $response->assertOk()
            ->assertJsonStructure(['token', 'expires_at', 'user' => ['id', 'name', 'role', 'branch']])
            ->assertJsonPath('user.role', 'cashier');

        // Sanctum tokens look like "{id}|rh_..."; the prefix makes leaked tokens easy for secret scanners to spot.
        $this->assertMatchesRegularExpression('/^\d+\|rh_\w+$/', $response->json('token'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.login', 'user_id' => $this->cashier->id]);
        $this->assertNotNull($this->cashier->fresh()->last_login_at);
    }

    public function test_wrong_password_is_rejected_and_logged(): void
    {
        $this->postJson('/api/login', ['email' => 'cashier@retailhub.test', 'password' => 'wrong-password'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $log = AuditLog::where('action', 'auth.failed')->sole();
        $this->assertNull($log->user_id);
        $this->assertSame('cashier@retailhub.test', $log->new_values['email']);
    }

    public function test_unknown_email_gets_the_same_error_as_a_wrong_password(): void
    {
        $unknown = $this->postJson('/api/login', ['email' => 'nobody@retailhub.test', 'password' => 'password']);
        $wrong = $this->postJson('/api/login', ['email' => 'cashier@retailhub.test', 'password' => 'nope']);

        $this->assertSame($wrong->json('errors.email'), $unknown->json('errors.email'));
    }

    public function test_deactivated_staff_cannot_log_in(): void
    {
        $this->cashier->update(['is_active' => false]);

        $this->postJson('/api/login', ['email' => 'cashier@retailhub.test', 'password' => 'password'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'This account has been deactivated. Please contact your manager.');
    }

    public function test_login_is_rate_limited_after_five_attempts(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/login', ['email' => 'cashier@retailhub.test', 'password' => 'guess'.$i])
                ->assertUnprocessable();
        }

        $this->postJson('/api/login', ['email' => 'cashier@retailhub.test', 'password' => 'password'])
            ->assertTooManyRequests();
    }

    public function test_api_requires_a_token(): void
    {
        $this->getJson('/api/me')->assertUnauthorized();
    }

    public function test_a_token_stops_working_once_the_account_is_deactivated(): void
    {
        $token = $this->cashier->createToken('test')->plainTextToken;

        $this->withToken($token)->getJson('/api/me')->assertOk();

        $this->cashier->update(['is_active' => false]);
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/me')->assertForbidden();
    }

    public function test_logout_revokes_the_token(): void
    {
        $token = $this->postJson('/api/login', ['email' => 'cashier@retailhub.test', 'password' => 'password'])
            ->json('token');

        $this->withToken($token)->postJson('/api/logout')->assertOk();
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
    }

    public function test_pages_are_served_with_security_headers(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Security-Policy');
    }
}
