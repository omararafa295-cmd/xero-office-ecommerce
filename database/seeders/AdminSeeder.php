<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AdminSeeder extends Seeder
{
    /**
     * Create (or update) the admin account.
     *
     * The password used to be hardcoded to a weak default in this
     * file, which is in the public repo — anyone could log in as
     * admin. It now comes from the environment:
     *
     *   ADMIN_EMAIL     (default: admin@xero.com)
     *   ADMIN_PASSWORD  (no default)
     *
     * If ADMIN_PASSWORD is not set and the admin does not exist yet,
     * a random 16-character password is generated, hashed, and
     * printed to the console exactly once — log in with it and
     * change it immediately. It is never written to a file.
     *
     * If the admin already exists and ADMIN_PASSWORD is not set, the
     * existing password is left untouched: re-running the seeder
     * must never rotate the password out from under you.
     */
    public function run(): void
    {
        $email = env('ADMIN_EMAIL', 'admin@xero.com');
        $envPassword = env('ADMIN_PASSWORD');
        $envPassword = is_string($envPassword) && $envPassword !== '' ? $envPassword : null;

        $admin = User::where('email', $email)->first();

        if ($admin && $envPassword === null) {
            $this->line("Admin {$email} already exists — password left unchanged.");

            return;
        }

        $generated = false;

        if ($envPassword === null) {
            $envPassword = Str::random(16);
            $generated = true;
        }

        User::updateOrCreate(
            ['email' => $email], // لو الإيميل ده موجود هيحدثه، لو مش موجود هيكريته
            [
                'name' => 'المدير العام',
                'password' => Hash::make($envPassword),
                'is_admin' => true, // إعطاء صلاحية الإدارة
            ]
        );

        if ($generated) {
            $this->line("Admin account created for {$email}.");
            $this->line("Generated admin password (shown once — save it and change it after first login): {$envPassword}");
        } else {
            $this->line("Admin account ready for {$email}.");
        }
    }

    protected function line(string $message): void
    {
        if ($this->command) {
            $this->command->line($message);
        }
    }
}
