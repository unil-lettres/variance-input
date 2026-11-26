<?php

namespace App\Services;

use App\Mail\ReaderErrorReport;
use Illuminate\Support\Facades\Mail;

class ReaderErrorReporter
{
    public function capture(array $report): void
    {
        // Deliberately independent of MAIL_MAILER: no log or network transport.
        // A real delivery adapter and production route require separate qualification.
        abort_unless(app()->environment(['local', 'testing']), 404);
        Mail::mailer('array')->send(new ReaderErrorReport($report));
    }
}
