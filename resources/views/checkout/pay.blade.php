@extends('layouts.app')
@section('title', 'Pay into safekeeping')

@section('content')
<div class="mx-auto max-w-5xl">
    {{-- Breadcrumb, as in the reference layout --}}
    <nav class="mb-4 flex items-center gap-2 text-sm text-muted">
        <a href="{{ route('home') }}" class="hover:text-ink">Stays</a>
        <span>›</span>
        <a href="{{ route('stays.show', $booking->listing) }}" class="hover:text-ink">{{ $booking->listing->city }}</a>
        <span>›</span>
        <span class="text-ink">Request to book</span>
    </nav>

    <h1 class="text-[28px] font-bold leading-tight text-ink">Request to book</h1>

    <div class="mt-7 grid gap-8 lg:grid-cols-[1fr_22rem]">
        {{-- Left: the steps --}}
        <div class="space-y-5 lg:order-first">
            <section class="rounded-2xl bg-white p-6 shadow-pill">
                <h2 class="font-bold text-ink">Your trip</h2>

                <dl class="mt-4 space-y-4">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <dt class="text-sm font-semibold text-ink">Dates</dt>
                            <dd class="num mt-0.5 text-sm text-muted">
                                {{ $booking->check_in_date->format('j M') }} –
                                {{ $booking->check_out_date->format('j M Y') }}
                                ({{ $booking->nights }} {{ Str::plural('night', $booking->nights) }})
                            </dd>
                        </div>
                        <a href="{{ route('stays.show', $booking->listing) }}" class="link-quiet text-sm">Edit</a>
                    </div>
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <dt class="text-sm font-semibold text-ink">Guests</dt>
                            <dd class="num mt-0.5 text-sm text-muted">
                                {{ $booking->guests_count }} {{ Str::plural('guest', $booking->guests_count) }}
                            </dd>
                        </div>
                        <a href="{{ route('stays.show', $booking->listing) }}" class="link-quiet text-sm">Edit</a>
                    </div>
                </dl>

                <div class="mt-5 rounded-xl bg-brand-wash p-4">
                    <p class="text-sm font-semibold text-brand-on">Check-in from
                        {{ \Illuminate\Support\Str::substr($booking->listing->check_in_time ?? '14:00', 0, 5) }}</p>
                    <p class="mt-0.5 text-sm text-brand-on/80">
                        The exact address and your check-in code appear on your trips page once the host confirms.
                    </p>
                </div>
            </section>

            <section class="rounded-2xl bg-white p-6 shadow-pill">
                <h2 class="font-bold text-ink">Pay with</h2>
                <p class="mt-1 text-sm text-muted">
                    Card, UPI, net banking or wallet. Handled by Razorpay; we never see your card details.
                </p>

                <button id="pay" class="btn btn-primary mt-5 w-full justify-center">
                    <svg viewBox="0 0 24 24" class="h-4 w-4" fill="currentColor" aria-hidden="true">
                        <path d="M17 9V7a5 5 0 0 0-10 0v2H5v13h14V9h-2Zm-8-2a3 3 0 0 1 6 0v2H9V7Z"/>
                    </svg>
                    Pay ₹{{ number_format($booking->total_price_minor / 100) }}
                </button>

                <p id="pay-error" class="mt-4 hidden rounded-lg bg-[#FDF3F1] px-4 py-3 text-sm text-[#B3261E]"></p>

                <p class="mt-3 flex items-center justify-center gap-2 text-xs text-muted">
                    <svg viewBox="0 0 24 24" class="h-3.5 w-3.5 text-brand-deep" fill="currentColor" aria-hidden="true">
                        <path d="M12 2 4 5v6c0 5 3.4 9.4 8 11 4.6-1.6 8-6 8-11V5l-8-3Z"/>
                    </svg>
                    These dates are held for 30 minutes
                </p>
                @include('partials.support-email', ['audience' => 'guest'])
            </section>

            <section class="rounded-2xl bg-white p-6 shadow-pill">
                <h2 class="font-bold text-ink">What happens to your money</h2>
                <ol class="thread mt-4 text-sm">
                    <li data-state="now"><p class="font-semibold text-ink">You pay now</p>
                        <p class="text-muted">Card or UPI. The host is not paid yet.</p></li>
                    <li><p class="font-semibold text-ink">The host confirms within {{ \App\Support\Settings::get('host_response_window_hours') }} hours</p>
                        <p class="text-muted">If they decline, you are refunded in full.</p></li>
                    <li><p class="font-semibold text-ink">The host is paid after your stay</p>
                        <p class="text-muted">{{ \App\Support\PayoutTiming::after() }}, if you raise nothing.</p></li>
                </ol>
            </section>

            <section class="rounded-2xl bg-white p-6 shadow-pill">
                <h2 class="font-bold text-ink">Cancellation policy</h2>
                <p class="mt-2 text-sm">
                    <span class="font-semibold text-ink">{{ $booking->cancellationTerms()['label'] }}.</span>
                    {{ $booking->cancellationTerms()['summary'] }}
                    A full refund includes our fee; a partial one does not.
                    Once you have checked in, raise an issue within {{ \App\Support\Settings::get('problem_report_hours') }} hours instead and we hold the payout.
                </p>
            </section>
        </div>

        {{-- Right: the summary, sticky on a large screen --}}
        <aside class="order-first lg:order-last lg:sticky lg:top-28 lg:h-fit">
            <div class="overflow-hidden rounded-2xl bg-white shadow-panel">
                <div class="flex gap-3 p-5">
                    <div class="card-img relative h-20 w-24 shrink-0">
                        @include('partials.photo', ['listing' => $booking->listing, 'sizes' => '96px'])
                    </div>
                    <div class="min-w-0">
                        <p class="font-bold leading-snug text-ink">{{ $booking->listing->title }}</p>
                        <p class="text-sm text-muted">{{ $booking->listing->area }}</p>
                        @if ($booking->listing->rating_count > 0)
                            <p class="num mt-1 text-sm">
                                <span class="text-gold">★</span>
                                {{ number_format((float) $booking->listing->rating_avg, 2) }}
                                <span class="text-muted">({{ $booking->listing->rating_count }})</span>
                            </p>
                        @endif
                    </div>
                </div>

                <div class="space-y-2.5 border-t border-line px-5 py-5 text-[0.9375rem]">
                    <div class="flex justify-between">
                        <span>₹{{ number_format($booking->nightly_rate_minor / 100) }} × {{ $booking->nights }} nights</span>
                        <span class="num">₹{{ number_format($booking->subtotal_minor / 100, 2) }}</span>
                    </div>
                    @if ($booking->extra_guest_fee_minor)
                        <div class="flex justify-between">
                            <span>Extra guests</span>
                            <span class="num">₹{{ number_format($booking->extra_guest_fee_minor / 100, 2) }}</span>
                        </div>
                    @endif
                    @if ($booking->cleaning_fee_minor)
                        <div class="flex justify-between">
                            <span>Cleaning fee</span>
                            <span class="num">₹{{ number_format($booking->cleaning_fee_minor / 100, 2) }}</span>
                        </div>
                    @endif
                    <div class="flex justify-between">
                        <span>UrbanBNB service fee</span>
                        <span class="num">₹{{ number_format($booking->guest_service_fee_minor / 100, 2) }}</span>
                    </div>
                    @if ($booking->fee_gst_minor)
                        <div class="flex justify-between">
                            <span>GST on service fee</span>
                            <span class="num">₹{{ number_format($booking->fee_gst_minor / 100, 2) }}</span>
                        </div>
                    @endif
                    @if ($booking->room_gst_minor)
                        <div class="flex justify-between">
                            <span>GST on stay ({{ rtrim(rtrim(number_format($booking->room_gst_bps / 100, 2), '0'), '.') }}%)</span>
                            <span class="num">₹{{ number_format($booking->room_gst_minor / 100, 2) }}</span>
                        </div>
                    @endif
                    @if ($booking->security_deposit_minor)
                        <div class="flex justify-between">
                            <span>Refundable security deposit</span>
                            <span class="num">₹{{ number_format($booking->security_deposit_minor / 100, 2) }}</span>
                        </div>
                        <p class="text-xs text-muted">Returned after check-out unless the host reports damage.</p>
                    @endif
                </div>

                <div class="flex items-baseline justify-between bg-shell px-5 py-4">
                    <span class="font-bold text-ink">Total</span>
                    <span class="num text-xl font-extrabold text-ink">
                        ₹{{ number_format($booking->total_price_minor / 100, 2) }}
                    </span>
                </div>

                <div class="border-t border-line px-5 py-4">
                    <p class="flex items-start gap-2.5 text-sm text-brand-on">
                        <svg viewBox="0 0 24 24" class="mt-0.5 h-4 w-4 shrink-0 text-brand" fill="currentColor" aria-hidden="true">
                            <path d="M12 2 4 5v6c0 5 3.4 9.4 8 11 4.6-1.6 8-6 8-11V5l-8-3Zm-1 5h2v4.8h-2V7Zm0 6.2h2V15h-2v-1.8Z"/>
                        </svg>
                        <span>
                            <span class="font-semibold">UrbanBNB Protection.</span>
                            We hold this money until {{ \App\Support\PayoutTiming::after() }}.
                        </span>
                    </p>
                </div>
            </div>

            <p class="num mt-3 text-center text-xs text-muted">{{ $booking->reference }}</p>
        </aside>
    </div>

    <form id="verify" method="POST" action="{{ route('checkout.verify', $booking) }}" class="hidden">
        @csrf
        <input type="hidden" name="razorpay_payment_id">
        <input type="hidden" name="razorpay_order_id">
        <input type="hidden" name="razorpay_signature">
    </form>
</div>
@endsection

@push('scripts')
<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<script>
  const checkout = @json($checkout);
  const form = document.getElementById('verify');
  const button = document.getElementById('pay');
  const errorBox = document.getElementById('pay-error');
  const payLabel = button.textContent;

  const showError = (message) => {
    errorBox.textContent = message;
    errorBox.classList.remove('hidden');
    button.disabled = false;
    button.textContent = payLabel;
  };

  const clearError = () => errorBox.classList.add('hidden');

  const options = {
    key: checkout.key_id,
    order_id: checkout.order_id,
    amount: checkout.amount,
    currency: checkout.currency,
    name: checkout.name,
    description: checkout.description,
    prefill: checkout.prefill,
    notes: checkout.notes,
    theme: checkout.theme,
    retry: { enabled: true, max_count: 3 },
    handler: function (response) {
      // The server re-checks this signature and the amount before trusting it.
      form.razorpay_payment_id.value = response.razorpay_payment_id;
      form.razorpay_order_id.value = response.razorpay_order_id;
      form.razorpay_signature.value = response.razorpay_signature;
      button.disabled = true;
      button.textContent = 'Confirming your payment';
      form.submit();
    },
    modal: {
      // Closing the window must not leave a dead button behind.
      ondismiss: function () {
        showError('Payment cancelled. Nothing was charged, and your dates are held for 30 minutes.');
      },
    },
  };

  const razorpay = new Razorpay(options);

  // A declined card, a failed UPI mandate, an expired session.
  razorpay.on('payment.failed', function (response) {
    const reason = response.error && response.error.description
      ? response.error.description
      : 'Your bank declined the payment.';

    showError(reason + ' Nothing was charged. Try again, or use a different method.');
  });

  button.addEventListener('click', () => {
    clearError();
    button.disabled = true;
    button.textContent = 'Opening payment…';
    razorpay.open();
    // Razorpay takes over the screen; restore the button in case it never opens.
    setTimeout(() => {
      if (button.textContent === 'Opening payment…') {
        button.disabled = false;
        button.textContent = payLabel;
      }
    }, 2500);
  });
</script>
@endpush
