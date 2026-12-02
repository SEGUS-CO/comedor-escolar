<?php

namespace App\Mail;

use App\Models\School;
use App\Models\Student;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class LowBalanceAlert extends Mailable
{
    use Queueable;

    public function __construct(public School $school, public Student $student, public string $guardianName, public int $balance) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('alerts.subject', ['student' => $this->student->full_name]));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.low-balance');
    }
}
