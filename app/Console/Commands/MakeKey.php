<?php

namespace App\Console\Commands;

use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Console\Command;

class MakeKey extends Command
{
    protected $signature = 'almirah:key {email} {--name=Command line} {--read-only}';

    protected $description = 'Makes a key for the API and shows it once';

    public function handle(): int
    {
        $user = User::query()->where('email', $this->argument('email'))->first();
        if (! $user) {
            $this->error('Nobody has this email address.');

            return self::FAILURE;
        }
        $this->line(ApiToken::issue($user, $this->option('name'), $this->option('read-only')));

        return self::SUCCESS;
    }
}
