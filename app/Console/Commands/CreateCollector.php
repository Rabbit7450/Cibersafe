<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use App\Models\Collector;

class CreateCollector extends Command
{
    protected $signature = 'collector:create {name?}';
    protected $description = 'Create a collector entry and print a token to use with X-Collector-Token header';

    public function handle()
    {
        $name = $this->argument('name') ?: 'collector-' . time();
        $token = bin2hex(random_bytes(20));

        Collector::create([
            'name' => $name,
            'token' => Hash::make($token),
            'active' => true,
        ]);

        $this->info('Collector created: ' . $name);
        $this->line('Token (plain - store securely): ' . $token);
        $this->line('Use header: X-Collector-Token: <token>');

        return 0;
    }
}
