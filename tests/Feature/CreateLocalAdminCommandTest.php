<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateLocalAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_local_admin_can_be_created_from_environment_configuration(): void
    {
        $this->app->detectEnvironment(fn () => 'local');

        config([
            'app.env' => 'local',
            'clipypay.local_admin' => [
                'name' => 'ClipyPay Local Admin',
                'email' => 'admin@clipypay.test',
                'password' => 'test-only-generated-password-987',
            ],
        ]);

        $this->artisan('clipypay:admin:create')
            ->assertExitCode(0);

        $admin = User::query()->where('email', 'admin@clipypay.test')->firstOrFail();

        $this->assertTrue($admin->is_admin);
        $this->assertTrue(Hash::check('test-only-generated-password-987', $admin->password));
    }
}
