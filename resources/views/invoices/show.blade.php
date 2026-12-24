<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $invoice->number }}</title>
    <link rel="icon" type="image/png" href="{{ asset('urbanbnb-icon-32.png') }}">
    <style>
        :root { color-scheme: light; }
        * { box-sizing: border-box; }
        body { margin: 0; padding: 32px 20px; background: #F7F7F7; color: #222;
               font: 14px/1.5 'Figtree', system-ui, sans-serif; }
        .sheet { max-width: 760px; margin: 0 auto; background: #fff; border: 1px solid #DDD;
                 border-radius: 12px; padding: 40px; }
        h1 { font-size: 20px; margin: 0; }
        .muted { color: #6A6A6A; }
        .num { font-variant-numeric: tabular-nums; }
        table { width: 100%; border-collapse: collapse; margin-top: 24px; }
        th { text-align: left; font-size: 12px; color: #6A6A6A; font-weight: 600;
             border-bottom: 1px solid #DDD; padding: 0 0 8px; }
        td { padding: 12px 0; border-bottom: 1px solid #EEE; vertical-align: top; }
        td.r, th.r { text-align: right; }
        .totals { margin-top: 20px; margin-left: auto; width: 300px; }
        .totals div { display: flex; justify-content: space-between; padding: 6px 0; }
        .totals .grand { border-top: 1px solid #DDD; margin-top: 6px; padding-top: 12px;
                         font-weight: 700; font-size: 16px; }
        .actions { max-width: 760px; margin: 0 auto 16px; display: flex; gap: 8px; }
        .btn { border: 1px solid #222; background: #fff; color: #222; border-radius: 8px;
               padding: 8px 14px; font-weight: 600; cursor: pointer; text-decoration: none; font-size: 14px; }
        .btn-primary { background: #16C047; border-color: #16C047; color: #04280F; }
        @media print { body { background: #fff; padding: 0; } .sheet { border: 0; padding: 0; } .actions { display: none; } }
    </style>
</head>
<body>
@php($money = fn (int $minor) => '₹'.number_format($minor / 100, 2))

<div class="actions">
    <a class="btn" href="{{ url()->previous() }}">Back</a>
    <button class="btn btn-primary" onclick="window.print()">Print or save as PDF</button>
</div>

<div class="sheet">
    <div style="display:flex;justify-content:space-between;gap:24px;align-items:flex-start">
        <div>
            <img src="{{ asset('urbanbnb-logo.png') }}" alt="UrbanBNB" style="height:34px">
            <p class="muted" style="margin:12px 0 0;max-width:36ch">
                {{ $invoice->issuer['legal_name'] }}<br>
                {{ $invoice->issuer['address'] }}<br>
                @if ($invoice->issuer['gstin']) GSTIN {{ $invoice->issuer['gstin'] }}<br> @endif
                @if ($invoice->issuer['pan']) PAN {{ $invoice->issuer['pan'] }} @endif
            </p>
        </div>
        <div style="text-align:right">
            <h1>{{ $invoice->type->label() }}</h1>
            <p class="num muted" style="margin:6px 0 0">
                {{ $invoice->number }}<br>
                {{ $invoice->issued_at->format('j M Y') }}
            </p>
        </div>
    </div>

    <div style="display:flex;gap:40px;margin-top:32px;flex-wrap:wrap">
        <div>
            <p class="muted" style="margin:0 0 4px">Billed to</p>
            <p style="margin:0;font-weight:600">{{ $invoice->recipient['name'] }}</p>
            <p class="muted" style="margin:2px 0 0">
                {{ $invoice->recipient['email'] ?? '' }}
                @if (! empty($invoice->recipient['gstin']))<br>GSTIN {{ $invoice->recipient['gstin'] }}@endif
            </p>
        </div>
        @if ($invoice->booking)
            <div>
                <p class="muted" style="margin:0 0 4px">Booking</p>
                <p class="num" style="margin:0;font-weight:600">{{ $invoice->booking->reference }}</p>
                <p class="muted" style="margin:2px 0 0">{{ $invoice->booking->listing->title ?? '' }}</p>
            </div>
        @endif
    </div>

    <div style="overflow-x:auto"><table>
        <thead>
            <tr><th>Description</th><th class="r">Qty</th><th class="r">Rate</th><th class="r">Amount</th></tr>
        </thead>
        <tbody>
            @foreach ($invoice->lines as $line)
                <tr>
                    <td>{{ $line['description'] }}</td>
                    <td class="r num">{{ $line['qty'] }}</td>
                    <td class="r num">{{ $money($line['unit_minor']) }}</td>
                    <td class="r num">{{ $money($line['amount_minor']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table></div>

    <div class="totals num">
        <div><span class="muted">Subtotal</span><span>{{ $money($invoice->subtotal_minor) }}</span></div>
        @if ($invoice->fee_minor)
            <div><span class="muted">Platform fee</span><span>{{ $money($invoice->fee_minor) }}</span></div>
            @if ($invoice->fee_tax_minor)
                <div><span class="muted">GST on fee ({{ $invoice->fee_tax_bps / 100 }}%)</span><span>{{ $money($invoice->fee_tax_minor) }}</span></div>
            @endif
        @endif
        <div class="grand"><span>Total</span><span>{{ $money($invoice->total_minor) }}</span></div>
    </div>

    @if ($invoice->notes)
        <p class="muted" style="margin-top:28px">{{ $invoice->notes }}</p>
    @endif

    <p class="muted" style="margin-top:28px;font-size:12px;border-top:1px solid #EEE;padding-top:16px">
        {{ config('company.invoice.place_of_supply_note') }}.
        Questions? <a href="mailto:{{ $invoice->issuer['support_email'] }}">{{ $invoice->issuer['support_email'] }}</a> or {{ $invoice->issuer['support_phone'] }}.
        This document was generated electronically and is valid without a signature.
    </p>
</div>
</body>
</html>
