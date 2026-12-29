@extends('layouts.app')
@section('title', 'List Your Homestay in Meghalaya or Assam | UrbanBNB')
@section('description', 'List your room, floor or cottage for free. Guests pay upfront, and your share reaches your bank '.\App\Support\PayoutTiming::afterShort().', minus our commission.')

@section('content')
@php
    $commission = rtrim(rtrim(number_format($commissionPercent, 2), '0'), '.');
    $faqs = [
        [
            'q' => 'How and when do hosts get paid?',
            'a' => "Guests pay the full amount when they book, and UrbanBNB holds it safely. {$payoutWhen}, the payout is released automatically to the bank account or UPI ID you added in your host desk. Payouts are sent through RazorpayX, and you can follow every one, from held to paid, on your dashboard.",
        ],
        [
            'q' => 'How does UrbanBNB Protection work?',
            'a' => "Every booking is covered from the moment it is paid until {$payoutWhen}. During that window the money is held by us, not by the guest or the host, so if a stay does not go as booked, either side can raise it with our team before anything is released.",
        ],
        [
            'q' => 'What does it cost to host?',
            'a' => "Listing your place is free. When a booking completes, a {$commission}% host commission is deducted from that booking's payout. There are no sign-up or monthly fees.",
        ],
        [
            'q' => 'What do I need to get verified?',
            'a' => 'After a short application, you upload your identity and property documents from the host desk and add a payout account. Our team reviews them, and once you are approved your listings can go live. You can set everything up while your review is in progress.',
        ],
        [
            'q' => 'How do I host responsibly?',
            'a' => 'Keep your calendar up to date so guests can only book nights you can honour, describe your place honestly, respond to booking requests promptly, and follow local rules for homestays and guest registration. Keep all messages and payments on UrbanBNB: it is what keeps you and your guests covered.',
        ],
    ];
@endphp

<div class="space-y-20 sm:space-y-24">

    {{-- The hero card and the full estimator share one set of numbers --}}
    <div x-data="hostEstimator()" class="space-y-20 sm:space-y-24">
    {{-- ── Hero ─────────────────────────────────────────────────────────── --}}
    <section class="relative overflow-hidden rounded-2xl bg-forest text-white">
        <picture>
            <source media="(max-width: 640px)" srcset="{{ asset('hero-northeast-mobile.webp') }}" type="image/webp">
            <source srcset="{{ asset('hero-northeast.webp') }}" type="image/webp">
            <img src="{{ asset('hero-northeast.jpg') }}" alt="" aria-hidden="true"
                 class="absolute inset-0 h-full w-full object-cover opacity-30">
        </picture>
        <div class="absolute inset-0 bg-gradient-to-r from-forest via-forest/90 to-forest/50"></div>

        <div class="relative grid gap-10 px-6 py-12 sm:px-10 sm:py-16 lg:grid-cols-[1.1fr_1fr] lg:items-center lg:gap-14 lg:px-14 lg:py-20">
            <div>
                <p class="inline-flex items-center gap-2 rounded-full bg-white/10 px-3 py-1 text-xs font-bold uppercase tracking-wider text-white/85">
                    <span class="h-1.5 w-1.5 rounded-full bg-brand"></span> Hosting on UrbanBNB
                </p>
                <h1 class="mt-5 font-display text-[2.25rem] font-extrabold leading-[1.08] tracking-[-0.03em] text-white sm:text-5xl lg:text-[3.5rem]">
                    Turn your extra space into steady income on UrbanBNB
                </h1>
                <p class="mt-5 max-w-[52ch] text-base text-white/80 sm:text-lg">
                    List your home, room or homestay for free in minutes. Welcome guests who have paid before they
                    arrive, and get paid automatically to your bank or UPI {{ $payoutWhen }}.
                </p>

                <div class="mt-8 flex flex-col gap-3 sm:flex-row sm:items-center">
                    <a href="{{ $startUrl }}" class="btn btn-primary px-7 py-3.5 text-base">Get Started</a>
                    <a href="#earnings" class="btn border border-white/30 px-7 py-3.5 text-base text-white hover:bg-white/10">
                        Estimate your earnings
                    </a>
                </div>
                @if ($signUpUrl)
                    <p class="mt-4 text-sm text-white/70">
                        New to UrbanBNB? <a href="{{ $signUpUrl }}" class="font-semibold text-white underline underline-offset-2">Create a free account</a>
                    </p>
                @endif

                <form method="GET" action="{{ route('host.landing') }}" class="mt-6 max-w-sm">
                    @include('host.partials.referral-code', ['field' => 'ref', 'onDark' => true])
                    @if ($referralCode)
                        <p class="mt-1 text-xs text-white/70">Saved. We add it to your application.</p>
                    @endif
                </form>

                <ul class="mt-10 grid grid-cols-1 gap-3 text-sm text-white/85 sm:grid-cols-3">
                    <li class="flex items-center gap-2">@include('host.partials.landing-check') Free to list</li>
                    <li class="flex items-center gap-2">@include('host.partials.landing-check') Guests pay upfront</li>
                    <li class="flex items-center gap-2">@include('host.partials.landing-check') Automatic payouts</li>
                </ul>
            </div>

            {{-- Quick estimate in the hero; the full estimator sits below --}}
            <div class="card p-6 text-body sm:p-7">
                <p class="text-xs font-bold uppercase tracking-wider text-muted">What you could earn</p>
                <p class="num mt-2 font-display text-4xl font-extrabold tracking-[-0.02em] text-ink sm:text-5xl" x-text="inr(payout)">₹0</p>
                <p class="mt-1 text-sm text-muted">
                    a month, for <span class="num font-semibold text-ink" x-text="nights"></span> nights
                    at <span class="num font-semibold text-ink" x-text="inr(rate)"></span> a night
                </p>
                <label class="mt-6 block">
                    <span class="label">Nights booked per month</span>
                    <input type="range" min="1" max="30" step="1" x-model.number="nights"
                           class="mt-3 w-full accent-[#16C047]" aria-label="Nights booked per month">
                </label>
                <a href="#earnings" class="link-quiet mt-5 inline-block text-sm">Fine-tune the estimate</a>
            </div>
        </div>
    </section>

    {{-- ── Earnings estimator ──────────────────────────────────────────── --}}
    <section id="earnings" class="scroll-mt-24">
        <div class="max-w-2xl">
            <h2 class="font-display text-[1.75rem] font-extrabold tracking-[-0.02em] text-ink sm:text-4xl">Estimate your monthly payout</h2>
            <p class="mt-3 text-body">Pick your type of place, set a nightly rate and how often it is booked. We show what reaches your account after our {{ $commission }}% commission.</p>
        </div>

        <div class="mt-8 grid gap-6 lg:grid-cols-[1.3fr_1fr]">
            <div class="card space-y-7 p-6 sm:p-8">
                <fieldset>
                    <legend class="label">Type of place</legend>
                    <div class="mt-3 grid gap-3 sm:grid-cols-3">
                        <template x-for="t in types" :key="t.id">
                            <button type="button" @click="pick(t)"
                                    :aria-pressed="type === t.id"
                                    :class="type === t.id ? 'border-brand bg-brand-wash ring-2 ring-brand/30' : 'border-line bg-white hover:border-forest'"
                                    class="rounded-xl border px-4 py-4 text-left transition">
                                <span class="block font-semibold text-ink" x-text="t.label"></span>
                                <span class="mt-1 block text-xs text-muted" x-text="t.hint"></span>
                            </button>
                        </template>
                    </div>
                </fieldset>

                <label class="block">
                    <span class="flex items-baseline justify-between">
                        <span class="label">Nightly rate</span>
                        <span class="num text-lg font-bold text-ink" x-text="inr(rate)"></span>
                    </span>
                    <input type="range" min="500" max="15000" step="100" x-model.number="rate"
                           class="mt-3 w-full accent-[#16C047]" aria-label="Nightly rate in rupees">
                    <span class="mt-1 flex justify-between text-xs text-muted num"><span>₹500</span><span>₹15,000</span></span>
                </label>

                <label class="block">
                    <span class="flex items-baseline justify-between">
                        <span class="label">Nights booked per month</span>
                        <span class="num text-lg font-bold text-ink"><span x-text="nights"></span> nights</span>
                    </span>
                    <input type="range" min="1" max="30" step="1" x-model.number="nights"
                           class="mt-3 w-full accent-[#16C047]" aria-label="Nights booked per month">
                    <span class="mt-1 flex justify-between text-xs text-muted num"><span>1</span><span>30</span></span>
                </label>
            </div>

            <div class="card flex flex-col justify-between bg-forest-wash p-6 sm:p-8">
                <div>
                    <p class="text-xs font-bold uppercase tracking-wider text-muted">Estimated monthly payout</p>
                    <p class="num mt-2 font-display text-5xl font-extrabold tracking-[-0.02em] text-forest" x-text="inr(payout)">₹0</p>
                    <dl class="mt-6 space-y-3 text-sm">
                        <div class="leader"><dt>Booking value</dt><span class="fill"></span><dd class="num font-semibold text-ink" x-text="inr(gross)"></dd></div>
                        <div class="leader"><dt>UrbanBNB commission ({{ $commission }}%)</dt><span class="fill"></span><dd class="num font-semibold text-ink" x-text="'− ' + inr(fee)"></dd></div>
                        <div class="leader"><dt class="font-semibold text-ink">To your account</dt><span class="fill"></span><dd class="num font-bold text-ink" x-text="inr(payout)"></dd></div>
                    </dl>
                </div>
                <div class="mt-8">
                    <a href="{{ $startUrl }}" class="btn btn-primary w-full">Get Started</a>
                    <p class="mt-3 text-xs text-muted">An estimate only, before any taxes. What you earn depends on your rates, location, season and availability.</p>
                </div>
            </div>
        </div>
    </section>
    </div>

    {{-- ── How hosting works ───────────────────────────────────────────── --}}
    <section>
        <h2 class="font-display text-[1.75rem] font-extrabold tracking-[-0.02em] text-ink sm:text-4xl">How hosting works</h2>
        <ol class="mt-8 grid gap-5 md:grid-cols-3">
            @foreach ([
                ['List your property for free', 'Add photos, amenities, house rules and your nightly price. Listing costs nothing and takes a few minutes.'],
                ['Welcome guests and manage stays', 'Accept booking requests, keep your calendar in sync and message guests, all from your host dashboard.'],
                ['Get paid automatically', "Payouts go to your bank account or UPI ID {$payoutWhen}, powered by RazorpayX."],
            ] as $i => [$title, $text])
                <li class="card relative p-6 sm:p-7">
                    <span class="num grid h-10 w-10 place-items-center rounded-full bg-brand text-base font-extrabold text-brand-on">{{ $i + 1 }}</span>
                    <h3 class="mt-5 text-lg font-bold text-ink">{{ $title }}</h3>
                    <p class="mt-2 text-sm leading-relaxed">{{ $text }}</p>
                </li>
            @endforeach
        </ol>
    </section>

    {{-- ── Protection and benefits ─────────────────────────────────────── --}}
    <section class="rounded-2xl bg-shell px-6 py-12 sm:px-10 sm:py-14">
        <div class="max-w-2xl">
            <h2 class="font-display text-[1.75rem] font-extrabold tracking-[-0.02em] text-ink sm:text-4xl">Host with confidence</h2>
            <p class="mt-3">Everything you need to host well, with the money side taken care of.</p>
        </div>
        <div class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ([
                ['shield', 'UrbanBNB Protection', "On every booking, until {$payoutWhen}. The guest's payment is held by us until then."],
                ['bolt', 'Automated payouts', 'Released by RazorpayX to your bank account or UPI ID, with no invoices to chase.'],
                ['chart', 'Payout tracking', 'See what is held, what is on its way and what has been paid, booking by booking, in your dashboard.'],
                ['chat', 'Host support on WhatsApp & email', $support['hours'] !== '' ? "Talk to a real person: {$support['hours']}." : 'Talk to a real person whenever you need help.'],
            ] as [$icon, $title, $text])
                <div class="card p-6">
                    <span class="grid h-11 w-11 place-items-center rounded-xl bg-brand-wash text-brand-deep">
                        @include('host.partials.landing-icon', ['name' => $icon])
                    </span>
                    <h3 class="mt-4 font-bold text-ink">{{ $title }}</h3>
                    <p class="mt-2 text-sm leading-relaxed">{{ $text }}</p>
                </div>
            @endforeach
        </div>
        <div class="mt-6 flex flex-wrap gap-x-6 gap-y-2 text-sm">
            @if ($support['whatsapp'] !== '')
                <a href="{{ $whatsappLink }}" class="link-quiet">WhatsApp us</a>
            @endif
            @if ($support['email'] !== '')
                <a href="mailto:{{ $support['email'] }}" class="link-quiet">{{ $support['email'] }}</a>
            @endif
        </div>
    </section>

    {{-- ── FAQ ─────────────────────────────────────────────────────────── --}}
    <section class="grid gap-8 lg:grid-cols-[1fr_1.6fr]">
        <div>
            <h2 class="font-display text-[1.75rem] font-extrabold tracking-[-0.02em] text-ink sm:text-4xl">Questions hosts ask</h2>
            <p class="mt-3">Anything else? <a href="{{ route('support') }}" class="link-quiet">Visit the help centre</a>.</p>
        </div>
        <div class="card divide-y divide-line" x-data="{ open: 0 }">
            @foreach ($faqs as $i => $faq)
                <div>
                    <h3>
                        <button type="button" class="flex w-full items-center justify-between gap-4 px-5 py-5 text-left font-semibold text-ink sm:px-6"
                                @click="open = open === {{ $i }} ? null : {{ $i }}"
                                :aria-expanded="open === {{ $i }}" aria-controls="host-faq-{{ $i }}">
                            <span>{{ $faq['q'] }}</span>
                            <svg class="h-5 w-5 shrink-0 text-muted transition-transform" :class="open === {{ $i }} && 'rotate-45'"
                                 viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path d="M12 5v14M5 12h14" stroke-linecap="round"/>
                            </svg>
                        </button>
                    </h3>
                    <div id="host-faq-{{ $i }}" x-show="open === {{ $i }}" @if ($i !== 0) style="display:none" @endif
                         class="px-5 pb-5 text-sm leading-relaxed sm:px-6">
                        {{ $faq['a'] }}
                    </div>
                </div>
            @endforeach
        </div>
    </section>

    {{-- ── Closing call to action ──────────────────────────────────────── --}}
    <section class="rounded-2xl bg-forest px-6 py-12 text-center text-white sm:px-10 sm:py-16">
        <h2 class="mx-auto max-w-[24ch] font-display text-[1.75rem] font-extrabold tracking-[-0.02em] text-white sm:text-4xl">
            Your space could be someone's favourite stay in the Northeast
        </h2>
        <p class="mx-auto mt-3 max-w-[48ch] text-white/80">It is free to list, and you are paid automatically after every stay.</p>
        <a href="{{ $startUrl }}" class="btn btn-primary mt-8 px-8 py-3.5 text-base">Get Started</a>
    </section>
</div>
@endsection

@push('scripts')
<script>
  function hostEstimator() {
    const commission = {{ (float) $commissionPercent }} / 100;
    const types = [
      { id: 'entire',  label: 'Entire home',   hint: 'The whole place to guests', rate: 3500 },
      { id: 'private', label: 'Private room',  hint: 'A room in your home',      rate: 1800 },
      { id: 'shared',  label: 'Shared space',  hint: 'A bed in a shared room',   rate: 800 },
    ];
    const money = new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 0 });
    return {
      types,
      type: 'entire',
      rate: types[0].rate,
      nights: 12,
      pick(t) { this.type = t.id; this.rate = t.rate; },
      get gross() { return this.rate * this.nights; },
      get fee() { return Math.round(this.gross * commission); },
      get payout() { return this.gross - this.fee; },
      inr(v) { return money.format(v || 0); },
    };
  }
</script>
@endpush
