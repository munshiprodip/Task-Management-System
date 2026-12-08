<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use App\Support\LoginIdentifier;
use App\Support\PasswordPolicy;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class CreateAdmin extends Command
{
    protected $signature = 'tms:create-admin
        {--name= : Full name of the administrator}
        {--email= : Email or username of the administrator}';

    protected $description = 'Provision an administrator account interactively without default credentials';

    public function handle(): int
    {
        $name = trim((string) ($this->option('name') ?: $this->ask('Administrator full name')));
        $email = LoginIdentifier::normalize((string) ($this->option('email') ?: $this->ask('Administrator email or username')));

        $password = (string) $this->secret('Administrator password (min 8 chars, hidden)');
        $passwordConfirmation = (string) $this->secret('Confirm password');

        $validator = Validator::make(
            [
                'name' => $name,
                'email' => $email,
                'password' => $password,
                'password_confirmation' => $passwordConfirmation,
            ],
            [
                'name' => ['required', 'string', 'max:150'],
                'email' => LoginIdentifier::rules(),
                'password' => ['required', 'string', 'confirmed', PasswordPolicy::rule()],
            ]
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = new User;
        $user->name = $name;
        $user->email = $email;
        $user->password = Hash::make($password);
        $user->role = Role::Admin;
        $user->is_active = true;
        $user->must_change_password = false;
        $user->save();

        $this->info("Administrator account created for {$user->email} (ID: {$user->id}).");

        return self::SUCCESS;
    }
}
