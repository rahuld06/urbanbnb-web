<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class InvoiceController extends Controller
{
    /** A printable document. Use the browser's "Save as PDF" to keep a copy. */
    public function show(Request $request, Invoice $invoice): View
    {
        abort_unless($invoice->user_id === $request->user()->id || $request->user()->isAdmin(), 403);

        return view('invoices.show', ['invoice' => $invoice->load('booking.listing')]);
    }
}
