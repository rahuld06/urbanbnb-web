@extends('layouts.app')
@section('title', 'Help and Contact: WhatsApp, Phone and Email | UrbanBNB')
@section('description', 'Reach UrbanBNB on WhatsApp, phone or email about a booking, a stay or hosting.')

@section('content')
@include('partials.hero-landscape', ['heading' => 'We are one message away', 'subheading' => 'One number for guests and hosts alike, and an inbox for each. Have your booking reference ready and we can see the payment, the stay and the host on our side.'])

@php($support = \App\Support\Company::support())
<div class="mx-auto max-w-2xl">
    @auth
        <div class="card mb-6 flex flex-wrap items-center justify-between gap-4 p-5">
            <div>
                <p class="font-bold text-ink">Something wrong with a stay?</p>
                <p class="text-sm text-muted">Open a ticket and it stays on the record, with photos if you have them.</p>
            </div>
            <a href="{{ route('tickets.create') }}" class="btn btn-primary">Open a ticket</a>
        </div>
    @endauth


    <div class="card mt-7 p-6">
        <dl class="grid gap-5 sm:grid-cols-3">
            <div>
                <dt class="text-sm text-muted">WhatsApp and phone</dt>
                <dd class="num mt-1 font-semibold text-ink">{{ $support['phone'] }}</dd>
            </div>
            <div>
                <dt class="text-sm text-muted">Email</dt>
                <dd class="mt-1 font-semibold text-ink"><a href="mailto:{{ $support['email'] }}" class="link-quiet break-all">{{ $support['email'] }}</a></dd>
                <dd class="mt-2 text-sm">Hosts and partners: <a href="mailto:{{ \App\Support\Company::hostEmail() }}" class="link-quiet break-all">{{ \App\Support\Company::hostEmail() }}</a></dd>
            </div>
            <div>
                <dt class="text-sm text-muted">Open</dt>
                <dd class="mt-1 font-semibold text-ink">{{ $support['hours'] }}</dd>
            </div>
        </dl>

        <div class="mt-6">
            @include('partials.contact-buttons', ['topic' => 'my account'])
        </div>
    </div>

    @if ($bookings->isNotEmpty())
        <h2 class="mt-10 text-lg font-bold text-ink">Ask about a specific booking</h2>
        <p class="mt-1 text-sm text-muted">The reference is filled in for you.</p>
        <div class="mt-4 space-y-3">
            @foreach ($bookings as $booking)
                <div class="card flex flex-wrap items-center gap-4 p-4">
                    <div class="min-w-[12rem] flex-1">
                        <p class="font-semibold text-ink">{{ $booking->listing->title }}</p>
                        <p class="num text-sm text-muted">
                            {{ $booking->reference }} · {{ $booking->check_in_date->format('j M Y') }}
                        </p>
                    </div>
                    @include('partials.contact-buttons', [
                        'reference' => $booking->reference,
                        'topic' => 'my stay',
                        'compact' => true,
                    ])
                </div>
            @endforeach
        </div>
    @endif

    <div class="mt-10 space-y-5">
        <div>
            <h2 class="font-bold text-ink">Can I contact the host directly?</h2>
            <p class="mt-1 text-sm">
                Everything goes through us. It keeps both sides' phone numbers private, and it means we
                have a record if anything is disputed later. Message us and we will pass it on.
            </p>
        </div>
        <div>
            <h2 class="font-bold text-ink">Something is wrong with the place</h2>
            <p class="mt-1 text-sm">
                Tell us within {{ \App\Support\Settings::get('problem_report_hours') }} hours of checking in. While we look into it, the host's payout stays on hold.
            </p>
        </div>
        <div>
            <h2 class="font-bold text-ink">I need an invoice</h2>
            <p class="mt-1 text-sm">
                Every confirmed booking has one. Open <a href="{{ route('trips') }}" class="font-semibold underline">Trips</a>
                and use the Invoice link on the booking.
            </p>
        </div>
    </div>
</div>
@endsection
