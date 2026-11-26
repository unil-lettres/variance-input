<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

class ReaderErrorReport extends Mailable
{
    public function __construct(public readonly array $report) {}

    public function build(): self
    {
        return $this->to('variance@unil.ch')
            ->replyTo($this->report['email'])
            ->subject('Variance — signalement d’une erreur de texte')
            ->text('public.reader-report-mail', ['report' => $this->report]);
    }
}
