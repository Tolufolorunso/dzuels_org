<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

class MakeAdminCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:make-admin {--email= : Admin email address} {--name= : Admin full name} {--password= : Admin password}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create or promote a user to administrator';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $emailOption = $this->option('email');
        if ($emailOption !== null) {
            if (! is_string($emailOption) || filter_var(trim($emailOption), FILTER_VALIDATE_EMAIL) === false) {
                $this->error('Invalid --email option provided.');

                return self::FAILURE;
            }
            $email = trim($emailOption);
        } else {
            $email = text(
                label: 'Administrator email address',
                placeholder: 'admin@dzuelsfoundation.org',
                required: true,
                validate: fn ($val) => filter_var($val, FILTER_VALIDATE_EMAIL) ? null : 'Please enter a valid email address.'
            );
        }

        $nameOption = $this->option('name');
        if ($nameOption !== null) {
            if (! is_string($nameOption) || trim($nameOption) === '') {
                $this->error('The --name option cannot be empty.');

                return self::FAILURE;
            }
            $name = trim($nameOption);
        } else {
            $name = text(
                label: 'Administrator full name',
                placeholder: 'Foundation Admin',
                required: true
            );
        }

        $passwordOption = $this->option('password');
        if ($passwordOption !== null) {
            if (! is_string($passwordOption) || strlen($passwordOption) < 8) {
                $this->error('The --password option must be at least 8 characters.');

                return self::FAILURE;
            }
            $plainPassword = $passwordOption;
        } else {
            $plainPassword = password(
                label: 'Administrator password',
                required: true,
                validate: fn ($val) => strlen($val) >= 8 ? null : 'Password must be at least 8 characters.'
            );
        }

        $user = User::updateOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => Hash::make($plainPassword),
                'role' => 'super_admin',
                'is_active' => true,
            ]
        );

        $this->info("✓ Administrator account for [{$user->email}] successfully configured.");

        return self::SUCCESS;
    }
}
