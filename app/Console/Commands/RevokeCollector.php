<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Collector;

class RevokeCollector extends Command
{
    protected $signature = 'collector:revoke {idOrName}';
    protected $description = 'Revoke (deactivate) a collector by id or name';

    public function handle()
    {
        $key = $this->argument('idOrName');

        $collector = Collector::where('id', $key)->orWhere('name', $key)->first();
        if (! $collector) {
            $this->error('Collector not found');
            return 1;
        }

        $collector->active = false;
        $collector->save();

        $this->info('Collector revoked: ' . $collector->id . ' (' . $collector->name . ')');
        return 0;
    }
}
