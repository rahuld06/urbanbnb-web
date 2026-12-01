<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * The same trip sheet, calendar file and invoices as the website, reached
 * through short-lived signed links the mobile apps request over the API.
 * The signature is the permission: the apps have no browser session.
 */
class SignedDocumentController extends Controller
{
    public function tripSheet(Booking $booking): View
    {
        return view('trips.sheet', [
            'booking' => $booking->load(['listing.host', 'escrowTransaction', 'invoices']),
            'showAddress' => in_array($booking->status->value, ['confirmed', 'checked_in', 'completed'], true),
        ]);
    }

    /** A chat photo or video. Video players ask for byte ranges, which the file response supports. */
    public function messageMedia(\App\Models\Message $message): \Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        $disk = \Illuminate\Support\Facades\Storage::disk(\App\Services\Messaging\MessageMedia::DISK);
        abort_unless($message->attachment_path && $disk->exists($message->attachment_path), 404);

        return response()->file($disk->path($message->attachment_path), [
            'Content-Type' => $message->attachment_mime ?? 'application/octet-stream',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    /** A check-out inspection photo. */
    public function inspectionPhoto(\App\Models\StayInspection $inspection, int $index): \Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        $path = $inspection->photos[$index] ?? null;
        $disk = \Illuminate\Support\Facades\Storage::disk('local');
        abort_unless($path && $disk->exists($path), 404);

        return response()->file($disk->path($path), ['Cache-Control' => 'private, max-age=3600']);
    }

    public function invoice(Invoice $invoice): View
    {
        return view('invoices.show', ['invoice' => $invoice->load('booking.listing')]);
    }

    public function tripCalendar(Request $request, Booking $booking): Response
    {
        // Reuse the website's generator; it only needs the owner check bypassed.
        $request->setUserResolver(fn () => $booking->customer);

        return app(TripDocumentController::class)->calendar($request, $booking);
    }
}
