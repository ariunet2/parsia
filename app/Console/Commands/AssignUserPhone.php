<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\UserPhone;
use Illuminate\Console\Command;

class AssignUserPhone extends Command
{
    protected $signature = 'crm:assign-user-phone {user : Existing user ID}';

    protected $description = 'Set the login phone of an existing CRM account';

    public function handle(): int
    {
        $user = User::query()->find($this->argument('user'));

        if ($user === null) {
            $this->error('User not found.');

            return self::FAILURE;
        }

        $phone = UserPhone::normalize((string) $this->secret('Phone'));

        if (! preg_match(UserPhone::PATTERN, $phone) || User::where('phone', $phone)->whereKeyNot($user->id)->exists()) {
            $this->error('Enter a valid mobile number that belongs to no other account.');

            return self::FAILURE;
        }

        $user->update(['phone' => $phone]);
        $this->info('Phone saved.');

        return self::SUCCESS;
    }
}
