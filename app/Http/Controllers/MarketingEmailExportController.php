<?php

namespace App\Http\Controllers;

use App\Support\MarketingEmailExport;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV of the whole base's emails for the Brevo, generated on the spot and never stored.
 * The audience page exports the filtered cut by its own action; the rule is the same.
 */
class MarketingEmailExportController extends Controller
{
    public function __invoke(): StreamedResponse
    {
        return response()->streamDownload(
            MarketingEmailExport::stream(),
            MarketingEmailExport::fileName(null),
            ['Content-Type' => 'text/csv; charset=UTF-8'],
        );
    }
}
