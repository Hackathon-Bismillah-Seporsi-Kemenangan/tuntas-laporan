<?php

namespace App\Mail;

use App\Models\CitizenReport;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class CitizenReportReceived extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public CitizenReport $report, public string $code) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Aduan Anda diterima');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.citizen-report-received');
    }
}
