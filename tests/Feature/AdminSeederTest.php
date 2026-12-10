<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\AdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminSeederTest extends TestCase
{
    use RefreshDatabase;

    protected mixed $originalEnvPassword = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalEnvPassword = $_ENV['ADMIN_PASSWORD'] ?? false;
    }

    protected function tearDown(): void
    {
        $this->setAdminPasswordEnv($this->originalEnvPassword === false ? null : $this->originalEnvPassword);

        parent::tearDown();
    }

    protected function setAdminPasswordEnv(?string $password): void
    {
        if ($password === null) {
            putenv('ADMIN_PASSWORD');
            unset($_ENV['ADMIN_PASSWORD'], $_SERVER['ADMIN_PASSWORD']);
        } else {
            putenv('ADMIN_PASSWORD='.$password);
            $_ENV['ADMIN_PASSWORD'] = $password;
            $_SERVER['ADMIN_PASSWORD'] = $password;
        }
    }

    protected function seedAdmin(): void
    {
        Artisan::call('db:seed', ['--class' => AdminSeeder::class]);
    }

    public function test_creates_admin_with_password_from_env(): void
    {
        $this->setAdminPasswordEnv('Str0ng-Test-Pass-1');
        $this->seedAdmin();

        $admin = User::where('email', 'admin@xero.com')->first();
        $this->assertNotNull($admin);
        $this->assertTrue($admin->is_admin);
        $this->assertTrue(Hash::check('Str0ng-Test-Pass-1', $admin->password));
        $this->assertFalse(Hash::check('password123', $admin->password));
    }

    public function test_generates_random_password_when_env_is_not_set(): void
    {
        $this->setAdminPasswordEnv(null);
        $this->seedAdmin();

        $admin = User::where('email', 'admin@xero.com')->first();
        $this->assertNotNull($admin);
        $this->assertTrue($admin->is_admin);
        // The old hardcoded password must never be used again, and
        // the generated one is random (we cannot know it here).
        $this->assertFalse(Hash::check('password123', $admin->password));
    }

    public function test_rerunning_without_env_does_not_rotate_the_password(): void
    {
        $this->setAdminPasswordEnv('Str0ng-Test-Pass-1');
        $this->seedAdmin();

        $this->setAdminPasswordEnv(null);
        $this->seedAdmin();

        $admin = User::where('email', 'admin@xero.com')->first();
        $this->assertNotNull($admin);
        $this->assertTrue(Hash::check('Str0ng-Test-Pass-1', $admin->password));
    }
}
