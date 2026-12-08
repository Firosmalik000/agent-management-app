<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class UserSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['seeding.user' => ['name' => 'Local Owner', 'email' => 'owner@example.test',
            'password' => 'local-test-only-password']]);
    }

    public function test_database_seeder_creates_login_user_without_resetting_existing_credentials(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = User::sole();
        $this->assertTrue(Hash::check('local-test-only-password', $user->password));
        $this->assertNull($user->email_verified_at);
        $this->assertNull($user->two_factor_secret);
        $original = $user->getAttributes();
        config(['seeding.user.name' => 'Changed', 'seeding.user.password' => 'different-test-password']);
        $this->seed(UserSeeder::class);
        $this->assertDatabaseCount('users', 1);
        $this->assertSame($original, $user->fresh()->getAttributes());
        $this->post('/login', ['email' => $user->email, 'password' => 'local-test-only-password'])
            ->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    public function test_missing_password_fails_without_creating_a_user(): void
    {
        config(['seeding.user.password' => null]);
        try {
            $this->seed(UserSeeder::class);
            $this->fail('Missing password must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('password', $exception->errors());
        }
        $this->assertDatabaseCount('users', 0);
    }

    public function test_production_seeding_is_rejected(): void
    {
        $this->app->instance('env', 'production');
        $this->expectException(RuntimeException::class);
        (new UserSeeder)->run();
    }
}
