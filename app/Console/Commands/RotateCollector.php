<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use App\Models\Collector;
use App\Models\CollectorRotation;
use Illuminate\Support\Facades\Mail;
use App\Mail\CollectorTokenRotated;

class RotateCollector extends Command
{
    protected $signature = 'collector:rotate {idOrName}';
    protected $description = 'Rotate token for a collector and print the new plain token';

    public function handle()
    {
        $key = $this->argument('idOrName');
        $collector = Collector::where('id', $key)->orWhere('name', $key)->first();
        if (! $collector) {
            $this->error('Collector not found');
            return 1;
        }

        $token = bin2hex(random_bytes(20));
        $collector->token = Hash::make($token);
        $collector->save();

        // record rotation
        CollectorRotation::create([
            'collector_id' => $collector->id,
            'rotated_by' => null,
            'note' => 'Rotated via CLI',
        ]);

        $this->info('Collector token rotated for: ' . $collector->id . ' (' . $collector->name . ')');
        $this->line('New token (plain): ' . $token);
        $this->line('Remember to update clients to use the new token.');

        // try to email to MAIL_FROM_ADDRESS as fallback
        $recipient = config('mail.from.address');
        if ($recipient) {
            try {
                Mail::to($recipient)->send(new CollectorTokenRotated($collector->name, $token, null));
                $this->info('Notification email sent to ' . $recipient);
            } catch (\Throwable $e) {
                $this->error('Failed to send email: ' . $e->getMessage());
            }
        }

        return 0;
    }
}
