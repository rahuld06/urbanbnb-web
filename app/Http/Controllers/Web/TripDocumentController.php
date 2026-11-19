<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class TripDocumentController extends Controller
{
    /**
     * A printable trip sheet. Rendered as a page with print styles rather than
     * generated as a PDF, so it needs no PDF library and the browser's own
     * "Save as PDF" produces the file.
     */
    public function show(Request $request, Booking $booking): View
    {
        abort_unless($booking->customer_id === $request->user()->id, 403);

        return view('trips.sheet', [
            'booking' => $booking->load(['listing.host', 'escrowTransaction', 'invoices']),
            // The address is only ours to share once the booking is confirmed.
            'showAddress' => in_array($booking->status->value, ['confirmed', 'checked_in', 'completed'], true),
        ]);
    }

    /** The stay as a calendar event, for the guest's own diary. */
    public function calendar(Request $request, Booking $booking): Response
    {
        abort_unless($booking->customer_id === $request->user()->id, 403);

        $listing = $booking->listing;
        $confirmed = in_array($booking->status->value, ['confirmed', 'checked_in', 'completed'], true);

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//UrbanBNB//Trip//EN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:'.$booking->reference.'@urbanbnb.in',
            'DTSTAMP:'.now()->utc()->format('Ymd\THis\Z'),
            'DTSTART;VALUE=DATE:'.$booking->check_in_date->format('Ymd'),
            'DTEND;VALUE=DATE:'.$booking->check_out_date->format('Ymd'),
            'SUMMARY:'.$this->escape($listing->title),
            'LOCATION:'.$this->escape($confirmed ? $listing->fullAddress() : $listing->area),
            'DESCRIPTION:'.$this->escape(
                'Booking '.$booking->reference.'. '
                .$booking->guests_count.' guests. '
                .($confirmed
                    ? 'Your check-in code is on your trips page.'
                    : 'Waiting for the host to confirm.')
            ),
            'URL:'.route('trips'),
            'END:VEVENT',
            'END:VCALENDAR',
        ];

        return response(implode("\r\n", $lines)."\r\n", 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="urbanbnb-'.$booking->reference.'.ics"',
        ]);
    }

    private function escape(string $value): string
    {
        return str_replace(['\\', ';', ',', "\n"], ['\\\\', '\\;', '\\,', '\\n'], $value);
    }
}
