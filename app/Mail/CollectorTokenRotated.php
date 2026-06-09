<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class CollectorTokenRotated extends Mailable
{
    use Queueable, SerializesModels;

    public $collectorName;
    public $plainToken;
    public $rotatedBy;

    public function __construct($collectorName, $plainToken, $rotatedBy = null)
    {
        $this->collectorName = $collectorName;
        $this->plainToken = $plainToken;
        $this->rotatedBy = $rotatedBy;
    }

    public function build()
    {
        return $this->subject('Collector token rotated: ' . $this->collectorName)
                    ->view('emails.collector_rotated')
                    ->with([
                        'collectorName' => $this->collectorName,
                        'plainToken' => $this->plainToken,
                        'rotatedBy' => $this->rotatedBy,
                    ]);
    }
}
