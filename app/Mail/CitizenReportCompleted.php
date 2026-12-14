<?php

namespace App\Mail;

use App\Models\CitizenReport;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class CitizenReportCompleted extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public CitizenReport $report) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Aduan Anda telah diselesaikan');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.citizen-report-completed');
    }
}
