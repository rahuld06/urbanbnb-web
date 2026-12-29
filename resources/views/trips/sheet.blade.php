<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Trip {{ $booking->reference }}</title>
    <link rel="icon" type="image/png" href="{{ asset('urbanbnb-icon-32.png') }}">
    <style>
        * { box-sizing: border-box; }
        body { margin:0; padding:32px 20px; background:#F7F7F7; color:#222;
               font:14px/1.55 'Figtree', system-ui, sans-serif; }
        .sheet { max-width:760px; margin:0 auto; background:#fff; border:1px solid #E4E0D8;
                 border-radius:12px; padding:40px; }
        h1 { font-size:22px; margin:0 0 4px; }
        .muted { color:#6A6A6A; }
        .num { font-variant-numeric: tabular-nums; }
        .grid { display:grid; grid-template-columns:repeat(2,1fr); gap:18px 28px; margin-top:26px; }
        .label { font-size:12px; color:#6A6A6A; }
        .value { font-weight:700; margin-top:2px; }
        .band { margin-top:26px; padding:16px; border-radius:10px; background:#E7F7EC; color:#04280F; }
        .code { font-size:26px; letter-spacing:6px; font-weight:800; }
        table { width:100%; border-collapse:collapse; margin-top:26px; }
        td { padding:8px 0; border-bottom:1px solid #EEE; }
        td.r { text-align:right; }
        .actions { max-width:760px; margin:0 auto 16px; display:flex; gap:8px; }
        .btn { border:1px solid #222; background:#fff; color:#222; border-radius:8px;
               padding:8px 14px; font-weight:600; cursor:pointer; text-decoration:none; font-size:14px; }
        .btn-primary { background:#16C047; border-color:#16C047; color:#04280F; }
        @media print { body { background:#fff; padding:0; } .sheet { border:0; padding:0; } .actions { display:none; } }
    </style>
</head>
<body>

<div class="actions">
    <a class="btn" href="{{ route('trips') }}">Back to trips</a>
    <button class="btn btn-primary" onclick="window.print()">Print or save as PDF</button>
    <a class="btn" href="{{ $booking->googleCalendarUrl() }}" target="_blank" rel="noopener">Google Calendar</a>
    <a class="btn" href="{{ route('trips.calendar', $booking) }}">Apple or Outlook</a>
</div>

<div class="sheet">
    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:24px">
        <div>
            <img src="{{ asset('urbanbnb-logo.png') }}" alt="UrbanBNB" style="height:30px">
            <h1 style="margin-top:14px">{{ $booking->listing->title }}</h1>
            <p class="muted" style="margin:0">{{ $booking->listing->area }}</p>
        </div>
        <div style="text-align:right">
            <p class="num muted" style="margin:0">{{ $booking->reference }}</p>
            <p style="margin:6px 0 0;font-weight:700">{{ ucfirst(str_replace('_', ' ', $booking->status->value)) }}</p>
        </div>
    </div>

    <div class="grid">
        <div><p class="label">Check in</p>
            <p class="value num">{{ $booking->check_in_date->format('D, j M Y') }}</p>
            <p class="muted num">From {{ \Illuminate\Support\Str::substr($booking->listing->check_in_time ?? '14:00', 0, 5) }}</p></div>
        <div><p class="label">Check out</p>
            <p class="value num">{{ $booking->check_out_date->format('D, j M Y') }}</p>
            <p class="muted num">By {{ \Illuminate\Support\Str::substr($booking->listing->check_out_time ?? '11:00', 0, 5) }}</p></div>
        <div><p class="label">Guests</p><p class="value num">{{ $booking->guests_count }}</p></div>
        <div><p class="label">Nights</p><p class="value num">{{ $booking->nights }}</p></div>
        <div style="grid-column:1/-1">
            <p class="label">Address</p>
            <p class="value">
                @if ($showAddress)
                    {{ $booking->listing->fullAddress() }}
                @else
                    Shared once the host confirms your booking
                @endif
            </p>
        </div>
        <div style="grid-column:1/-1">
            <p class="label">Host</p>
            <p class="value">{{ $booking->listing->host->hostProfile->display_name ?? $booking->listing->host->name }}</p>
            <p class="muted">
                Reach them through UrbanBNB: {{ \App\Support\Company::support()['phone'] }}
                · <a href="mailto:{{ \App\Support\Company::guestEmail() }}">{{ \App\Support\Company::guestEmail() }}</a>
            </p>
        </div>
    </div>

    @if ($showAddress)
        <div class="band">
            <p style="margin:0;font-weight:700">Your check-in code</p>
            <p style="margin:6px 0 0">
                The code is shown on your trips page when you ask for it, and never printed here:
                a sheet left in a taxi should not let anyone check in as you.
            </p>
        </div>
    @endif

    <div style="overflow-x:auto"><table class="num">
        <tr><td>₹{{ number_format($booking->nightly_rate_minor / 100) }} × {{ $booking->nights }} nights</td>
            <td class="r">₹{{ number_format($booking->subtotal_minor / 100, 2) }}</td></tr>
        @if ($booking->extra_guest_fee_minor)
            <tr><td>Extra guests</td><td class="r">₹{{ number_format($booking->extra_guest_fee_minor / 100, 2) }}</td></tr>
        @endif
        @if ($booking->cleaning_fee_minor)
            <tr><td>Cleaning fee</td><td class="r">₹{{ number_format($booking->cleaning_fee_minor / 100, 2) }}</td></tr>
        @endif
        <tr><td>UrbanBNB service fee</td>
            <td class="r">₹{{ number_format($booking->guest_service_fee_minor / 100, 2) }}</td></tr>
        @if ($booking->fee_gst_minor)
            <tr><td>GST on service fee</td><td class="r">₹{{ number_format($booking->fee_gst_minor / 100, 2) }}</td></tr>
        @endif
        @if ($booking->room_gst_minor)
            <tr><td>GST on stay ({{ rtrim(rtrim(number_format($booking->room_gst_bps / 100, 2), '0'), '.') }}%)</td>
                <td class="r">₹{{ number_format($booking->room_gst_minor / 100, 2) }}</td></tr>
        @endif
        @if ($booking->security_deposit_minor)
            <tr><td>Refundable security deposit</td>
                <td class="r">₹{{ number_format($booking->security_deposit_minor / 100, 2) }}</td></tr>
        @endif
        <tr><td style="font-weight:800">{{ $booking->isPaid() ? 'Total paid' : 'Total' }}
            <span style="font-weight:400;color:#6A6A6A"> · {{ $booking->paymentStatusLabel() }}</span></td>
            <td class="r" style="font-weight:800">₹{{ number_format($booking->total_price_minor / 100, 2) }}</td></tr>
    </table></div>

    <p class="muted" style="margin-top:26px;font-size:12px;border-top:1px solid #EEE;padding-top:16px">
        Your payment is held by UrbanBNB until {{ \App\Support\PayoutTiming::afterShort() }}. Cancellation:
        {{ $booking->cancellationTerms()['summary'] }} If something is wrong, tell us within {{ \App\Support\Settings::get('problem_report_hours') }} hours of check-in and we hold the host's payout.
    </p>
</div>
</body>
</html>
