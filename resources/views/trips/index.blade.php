@extends('layouts.app')
@section('title', 'Your trips')

@section('content')
<h1 class="font-display text-[2rem] font-extrabold tracking-[-0.03em] text-ink">Your trips</h1>

@if (! in_array(auth()->user()->guestKycState(), ['approved', 'pending'], true))
    <div class="card mt-6 p-5">
        <p class="font-semibold text-ink">Add your ID before your next booking</p>
        <p class="mt-1 text-sm text-muted">Aadhaar (masked), driving licence or passport. It takes a minute and you only do it once.</p>
        <a href="{{ route('kyc') }}" class="btn btn-primary mt-3">Add my ID</a>
    </div>
@endif

<div class="mt-7 space-y-5">
    @forelse ($trips as $trip)
        @php $escrow = $trip->escrowTransaction; @endphp
        <article class="card overflow-hidden">
            <div class="flex flex-wrap gap-6 p-5 sm:p-6">
                <div class="h-24 w-32 shrink-0 overflow-hidden rounded-xl border border-line">
                    @include('partials.photo', ['listing' => $trip->listing])
                </div>

                <div class="min-w-[14rem] flex-1">
                    <h2 class="font-display text-[1.0625rem] font-bold text-ink">{{ $trip->listing->title }}</h2>
                    <p class="num mt-1 text-sm text-muted">
                        {{ $trip->check_in_date->format('j M') }} to {{ $trip->check_out_date->format('j M Y') }},
                        {{ $trip->nights }} nights
                    </p>
                    <div class="mt-3 flex flex-wrap items-center gap-2">
                        <span class="rounded-full bg-[#EDF2ED] px-2.5 py-1 text-xs font-semibold text-body">
                            {{ ucfirst(str_replace('_', ' ', $trip->status->value)) }}
                        </span>
                        @if ($escrow)
                            @include('partials.escrow-badge', ['status' => $escrow->status->value])
                        @endif
                    </div>
                    <div class="mt-3">
                        @include('partials.contact-buttons', [
                            'reference' => $trip->reference, 'topic' => 'my stay', 'compact' => true,
                        ])
                    </div>

                    @if ($escrow?->release_eligible_at)
                        <p class="mt-2.5 text-sm text-muted">
                            Host is paid {{ $escrow->release_eligible_at->diffForHumans() }}
                        </p>
                    @endif

                    @if (in_array($trip->status->value, ['confirmed', 'checked_in', 'completed'], true))
                        <details class="mt-3 group">
                            <summary class="cursor-pointer text-sm font-semibold text-ink underline decoration-line underline-offset-4">
                                Address and directions
                            </summary>
                            <div class="mt-3">
                                <p class="text-sm">{{ $trip->listing->fullAddress() }}</p>
                                <div class="mt-3">
                                    @include('partials.map', ['listing' => $trip->listing, 'exact' => true])
                                </div>
                            </div>
                        </details>
                    @endif
                </div>

                <div class="flex w-full flex-col items-stretch gap-2 sm:w-auto sm:items-end">
                    <p class="num font-display text-lg font-extrabold text-ink sm:text-right">
                        ₹{{ number_format($trip->total_price_minor / 100, 2) }}
                    </p>
                    <p class="text-xs text-muted sm:text-right">{{ $trip->paymentStatusLabel() }}</p>
                    @if ($trip->status->value === 'pending_payment')
                        <a href="{{ route('checkout.show', $trip) }}" class="btn btn-primary">Finish paying</a>
                    @endif
                    @if ($trip->status->value === 'confirmed')
                        <a href="{{ route('trips.check-in', $trip) }}" class="btn btn-primary w-full justify-center">Check in</a>
                    @endif
                    @if ($trip->status->value === 'checked_in' && ! $trip->checked_out_at)
                        @php $outCode = app(\App\Services\BookingService::class)->checkOutCode($trip); @endphp
                        <details class="text-center">
                            <summary class="btn btn-outline w-full cursor-pointer justify-center">Check-out QR</summary>
                            <div class="js-qr mt-3 inline-block rounded-xl bg-white p-2" data-payload="URBANBNB-OUT|{{ $trip->reference }}|{{ $outCode }}"></div>
                            <p class="num mt-1 font-bold tracking-[0.1em] text-ink">{{ $outCode }}</p>
                            <p class="text-xs text-muted">Show this to your host when you leave.</p>
                        </details>
                    @endif
                    @if (app(\App\Services\Reviews\ReviewService::class)->canReview($trip, auth()->user()))
                        <a href="{{ route('reviews.create', $trip) }}" class="btn btn-primary w-full justify-center text-sm sm:w-auto">
                            Review your stay
                        </a>
                    @endif
                    @if (in_array($trip->status->value, ['confirmed', 'checked_in', 'completed'], true))
                        <a href="{{ route('messages.start', $trip) }}" class="btn btn-outline w-full justify-center text-sm sm:w-auto">
                            Message host
                        </a>
                    @endif
                    <a href="{{ route('trips.sheet', $trip) }}" target="_blank" class="btn btn-outline w-full justify-center text-sm sm:w-auto">
                        Trip sheet
                    </a>
                    <a href="{{ $trip->googleCalendarUrl() }}" target="_blank" rel="noopener"
                       class="btn btn-outline w-full justify-center text-sm sm:w-auto">
                        Google Calendar
                    </a>
                    <a href="{{ route('trips.calendar', $trip) }}" class="btn btn-outline w-full justify-center text-sm sm:w-auto">
                        Apple or Outlook
                    </a>
                    <button type="button" class="btn btn-outline text-sm share-trip"
                            data-title="{{ $trip->listing->title }}"
                            data-text="My UrbanBNB stay, {{ $trip->check_in_date->format('j M') }} to {{ $trip->check_out_date->format('j M Y') }}"
                            data-url="{{ route('trips.sheet', $trip) }}">
                        Share
                    </button>
                    @foreach ($trip->invoices as $invoice)
                        <a href="{{ route('invoices.show', $invoice) }}" target="_blank"
                           class="btn btn-outline w-full justify-center text-sm sm:w-auto">{{ $invoice->type->label() }}</a>
                    @endforeach
                    @if (in_array($trip->status->value, ['pending_payment', 'requested', 'confirmed'], true))
                        @php
                            $refundNote = 'Cancel this booking? You get the full amount back.';
                            if ($trip->status->value === 'confirmed' && $trip->escrowTransaction) {
                                $preview = app(\App\Services\BookingService::class)->cancellationPreview($trip);
                                $refundNote = 'Cancel this booking? You would get ₹'.number_format($preview['refund_minor'] / 100, 2)
                                    .' back'.($preview['bps'] < 10000 ? ' under this place\'s cancellation policy.' : '.');
                            }
                        @endphp
                        <form method="POST" action="{{ route('trips.cancel', $trip) }}"
                              onsubmit="return confirm({{ \Illuminate\Support\Js::from($refundNote) }})">@csrf
                            <button class="btn btn-danger w-full">Cancel booking</button>
                        </form>
                    @endif
                </div>
            </div>
        </article>
    @empty
        <div class="py-16 text-center">
            <svg viewBox="0 0 120 96" class="mx-auto h-28 w-36" fill="none" aria-hidden="true">
                <ellipse cx="60" cy="86" rx="34" ry="5" fill="#EBEBEB"/>
                <rect x="34" y="40" width="52" height="40" rx="5" fill="#F2F7F3" stroke="#C9D8CD" stroke-width="2"/>
                <path d="M48 40V32a4 4 0 0 1 4-4h16a4 4 0 0 1 4 4v8" stroke="#C9D8CD" stroke-width="2"/>
                <path d="M34 56h52" stroke="#C9D8CD" stroke-width="2"/>
                <circle cx="60" cy="56" r="6" fill="#fff" stroke="#16C047" stroke-width="3"/>
                <path d="M60 53v3l2 2" stroke="#16C047" stroke-width="2" stroke-linecap="round"/>
                <path d="M22 26c6-4 11-4 16 0M86 20c5-3 9-3 13 0" stroke="#C9D8CD" stroke-width="2" stroke-linecap="round"/>
            </svg>
            <p class="mt-6 text-lg font-bold text-ink">No trips yet</p>
            <p class="mx-auto mt-1 max-w-[42ch] text-muted">
                When you book, the stay and its payment status appear here, with your check-in code.
            </p>
            <a href="{{ route('home') }}" class="btn btn-primary mt-6">Find a stay</a>
        </div>
    @endforelse
</div>

<div class="mt-8">{{ $trips->links() }}</div>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
  document.querySelectorAll('.js-qr').forEach(function (box) {
    if (window.QRCode) new QRCode(box, { text: box.dataset.payload, width: 180, height: 180, correctLevel: QRCode.CorrectLevel.M });
  });
</script>
@endsection

@push('scripts')
<script>
    // Share uses the phone's own share sheet where it exists, and falls back
    // to copying the link on desktop.
    document.querySelectorAll('.share-trip').forEach((button) => {
        button.addEventListener('click', async () => {
            const payload = {
                title: button.dataset.title,
                text: button.dataset.text,
                url: button.dataset.url,
            };

            if (navigator.share) {
                try {
                    await navigator.share(payload);
                } catch (error) {
                    // Dismissing the sheet is not a failure worth reporting.
                }

                return;
            }

            try {
                await navigator.clipboard.writeText(payload.url);
                const original = button.textContent;
                button.textContent = 'Link copied';
                setTimeout(() => { button.textContent = original; }, 2000);
            } catch (error) {
                window.prompt('Copy this link', payload.url);
            }
        });
    });

    // Wishlist hearts, on any page that shows them
    document.querySelectorAll('.wishlist').forEach((button) => {
        button.addEventListener('click', async (event) => {
            event.preventDefault();
            event.stopPropagation();

            try {
                const response = await fetch(button.dataset.url, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'application/json',
                    },
                });

                if (!response.ok) return;

                const { saved } = await response.json();
                const icon = button.querySelector('svg');
                icon.setAttribute('fill', saved ? 'currentColor' : 'none');
                icon.classList.toggle('text-[#E11D48]', saved);
                icon.classList.toggle('text-ink', !saved);
                button.setAttribute('aria-pressed', saved ? 'true' : 'false');
                button.setAttribute('aria-label', saved ? 'Remove from your list' : 'Save to your list');
            } catch (error) {
                // Offline: leave the heart as it was rather than lying about it.
            }
        });
    });
</script>
@endpush
