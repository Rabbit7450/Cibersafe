<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Collector;

class ListCollectors extends Command
{
    protected $signature = 'collector:list';
    protected $description = 'List all configured collectors';

    public function handle()
    {
        $collectors = Collector::orderBy('id', 'asc')->get(['id', 'name', 'active', 'allowed_ips', 'created_at']);

        $this->table(
            ['ID', 'Name', 'Active', 'Allowed IPs', 'Created'],
            $collectors->map(function ($c) {
                return [
                    $c->id,
                    $c->name,
                    $c->active ? 'yes' : 'no',
                    $c->allowed_ips ?? '-',
                    $c->created_at->toDateTimeString(),
                ];
            })->toArray()
        );

        return 0;
    }
}
