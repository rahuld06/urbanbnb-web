<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $invoice->number }}</title>
<style>
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; color: #222; }
    h1 { font-size: 17px; margin: 0; } .brand { font-size: 17px; font-weight: bold; color: #0B6B28; }
    .muted { color: #666; } table { width: 100%; border-collapse: collapse; } td, th { vertical-align: top; text-align: left; }
    td.r, th.r { text-align: right; } .lines { margin-top: 22px; } .lines th { border-bottom: 1px solid #bbb; padding: 6px 4px; color: #666; }
    .lines td { border-bottom: 1px solid #eee; padding: 8px 4px; } .totals { width: 45%; margin: 16px 0 0 55%; }
    .totals td { padding: 4px; } .grand td { border-top: 1px solid #bbb; font-weight: bold; font-size: 13px; }
</style>
</head>
<body>
@php
    $money = fn (int $minor) => ($minor < 0 ? '-' : '').'₹'.number_format(abs($minor) / 100, 2);
@endphp
<table><tr>
    <td>
        <div class="brand">UrbanBNB</div>
        <div class="muted">{{ $invoice->issuer['legal_name'] }}<br>{{ $invoice->issuer['address'] }}
            @if (! empty($invoice->issuer['gstin']))<br>GSTIN {{ $invoice->issuer['gstin'] }}@endif
            @if (! empty($invoice->issuer['pan']))<br>PAN {{ $invoice->issuer['pan'] }}@endif
        </div>
    </td>
    <td class="r"><h1>{{ $invoice->type->label() }}</h1><div class="muted">{{ $invoice->number }}<br>{{ $invoice->issued_at->format('j M Y') }}</div></td>
</tr></table>
<table style="margin-top:22px"><tr>
    <td><span class="muted">Billed to</span><br><b>{{ $invoice->recipient['name'] ?? '' }}</b><br>{{ $invoice->recipient['email'] ?? '' }}
        @if (! empty($invoice->recipient['gstin']))<br>GSTIN {{ $invoice->recipient['gstin'] }}@endif</td>
    <td>@if ($invoice->booking)<span class="muted">Booking</span><br><b>{{ $invoice->booking->reference }}</b><br>{{ $invoice->booking->listing->title ?? '' }}@endif</td>
</tr></table>
<table class="lines">
    <tr><th>Description</th><th class="r">Qty</th><th class="r">Rate</th><th class="r">Amount</th></tr>
    @foreach ($invoice->lines as $line)
        <tr><td>{{ $line['description'] }}</td><td class="r">{{ $line['qty'] }}</td>
            <td class="r">{{ $money($line['unit_minor']) }}</td><td class="r">{{ $money($line['amount_minor']) }}</td></tr>
    @endforeach
</table>
<table class="totals">
    <tr><td class="muted">Subtotal</td><td class="r">{{ $money($invoice->subtotal_minor) }}</td></tr>
    @if ($invoice->fee_minor)
        <tr><td class="muted">Platform fee</td><td class="r">{{ $money($invoice->fee_minor) }}</td></tr>
        @if ($invoice->fee_tax_minor)
            <tr><td class="muted">GST on fee ({{ $invoice->fee_tax_bps / 100 }}%)</td><td class="r">{{ $money($invoice->fee_tax_minor) }}</td></tr>
        @endif
    @endif
    <tr class="grand"><td>Total</td><td class="r">{{ $money($invoice->total_minor) }}</td></tr>
</table>
@if ($invoice->notes)<p class="muted" style="margin-top:24px">{{ $invoice->notes }}</p>@endif
<p class="muted" style="margin-top:24px;font-size:9px;border-top:1px solid #eee;padding-top:10px">
    {{ config('company.invoice.place_of_supply_note') }}. Questions? {{ $invoice->issuer['support_email'] ?? '' }} or {{ $invoice->issuer['support_phone'] ?? '' }}.
    This document was generated electronically and is valid without a signature.
</p>
</body>
</html>
