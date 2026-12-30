<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'UrbanBNB')</title>
    @hasSection('description')
        <meta name="description" content="@yield('description')">
        <meta property="og:description" content="@yield('description')">
    @endif
    <link rel="canonical" href="{{ \App\Support\Seo::canonical(request()) }}">
    {{-- What WhatsApp, Facebook and Instagram show when a link is shared --}}
    <meta property="og:site_name" content="UrbanBNB">
    <meta property="og:type" content="website">
    <meta property="og:title" content="@yield('title', 'UrbanBNB')">
    <meta property="og:url" content="{{ \App\Support\Seo::canonical(request()) }}">
    <meta property="og:image" content="@yield('share_image', asset('hero-northeast.jpg'))">
    <meta name="twitter:card" content="summary_large_image">
    @isset($structuredData)
        <script type="application/ld+json">{!! json_encode($structuredData, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
    @endisset
    {{-- Small sizes use the simplified mark; large sizes use the full icon --}}
    @if (\App\Support\Settings::isTesting())
        {{-- A test site in Google's index is worse than no site: people find it,
             try to book, and the first impression is a half-finished product. --}}
        <meta name="robots" content="noindex, nofollow, noarchive">
    @endif

    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('urbanbnb-icon-16.png') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('urbanbnb-icon-32.png') }}">
    <link rel="icon" type="image/png" sizes="48x48" href="{{ asset('urbanbnb-icon-48.png') }}">
    <link rel="icon" type="image/png" sizes="512x512" href="{{ asset('urbanbnb-favicon.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('urbanbnb-icon-180.png') }}">
    <meta name="theme-color" content="#16C047">
    {{-- Host pages (and ?app=host, for building the host app) point at the host app's manifest --}}
    @php($appManifest = (request()->is('host', 'host/*', 'become-a-host') || request('app') === 'host') ? 'host' : 'guest')
    <link rel="manifest" href="{{ route('app.manifest', $appManifest) }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Figtree:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script>
      // Runs before anything renders, so a dark-mode visitor never sees a white flash.
      (() => {
        const saved = localStorage.getItem('theme');
        const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
        if (saved === 'dark' || (saved === null && prefersDark)) {
          document.documentElement.classList.add('dark');
        }
      })();
    </script>
    <style>
      body { -webkit-font-smoothing: antialiased; background:#fff; color:#3F3F3F; }

      /* Nothing should be able to scroll the page sideways on a phone. */
      html, body { overflow-x:hidden; }

      /* Phones: tighter gutters, and keep content clear of the home indicator. */
      @media (max-width:640px) {
        main { padding-left:1rem !important; padding-right:1rem !important;
               padding-bottom:calc(1.5rem + env(safe-area-inset-bottom, 0px)); }
        h1 { font-size:1.5rem !important; line-height:1.25 !important; }
      }

      /* Anything tappable gets a real target, which is where most mobile
         frustration actually comes from. */
      @media (pointer:coarse) {
        .btn, button, [role="button"], select, input[type="date"], input[type="number"] {
          min-height:44px;
        }
      }

      /* ── Dark theme ──────────────────────────────────────────────────────
         Utilities are overridden here rather than duplicated as dark: classes
         across 60 templates, so one place controls both themes and any new
         page inherits dark mode for free. html.dark outranks a bare utility
         class on specificity. */
      html.dark body { background:#0B1512; color:#C9D6CD; }

      html.dark .bg-white      { background-color:#121E19 !important; }
      html.dark .bg-cream      { background-color:#0B1512 !important; }
      html.dark .bg-shell      { background-color:#17241E !important; }
      html.dark .bg-forest-wash{ background-color:#14241C !important; }
      html.dark .bg-brand-wash { background-color:#10301D !important; }
      /* The home search boxes, which are only tinted on a phone. */
      @media (max-width:767px) { html.dark .bg-shell\/60 { background-color:#17241E !important; } }
      html.dark .placeholder\:text-muted::placeholder { color:#8FA296; }
      html.dark :is(input, select, textarea) { color-scheme:dark; }
      html.dark .text-ink      { color:#E9F1EB !important; }
      html.dark .text-body     { color:#C2D0C7 !important; }
      html.dark .text-muted    { color:#8FA296 !important; }
      html.dark .text-forest   { color:#8FE3AE !important; }
      html.dark .text-brand-deep { color:#5EE88A !important; }
      html.dark .border-line   { border-color:#24382E !important; }
      html.dark .divide-line > :not([hidden]) ~ :not([hidden]) { border-color:#24382E !important; }

      html.dark #site-header { background:rgba(11,21,18,.78); border-color:#24382E; }
      html.dark .card  { background:#121E19; border-color:#24382E; box-shadow:0 1px 2px rgba(0,0,0,.4); }
      html.dark .glass { background:#121E19; border-color:#24382E; box-shadow:0 1px 2px rgba(0,0,0,.4); }
      html.dark .card-img { background:#17241E; }
      html.dark .field { background:#0F1B16; border-color:#2A4136; color:#E9F1EB; }
      html.dark .field:focus { border-color:#16C047; box-shadow:0 0 0 3px rgba(22,192,71,.22); }
      html.dark .label { color:#E9F1EB; }
      html.dark .btn-outline { background:#121E19; border-color:#2F4A3C; color:#E9F1EB; }
      html.dark .btn-outline:hover { background:#17241E; border-color:#16C047; }
      html.dark .btn-quiet:hover { background:#17241E; color:#8FE3AE; }
      html.dark .link-quiet { color:#5EE88A; }
      html.dark .btn-danger { background:#121E19; border-color:#4A2F2C; color:#FF9A8F; }
      /* Red text, except in the message boxes and badges that keep their pale background. */
      html.dark :is(.text-red-600, .text-red-700, .text-\[\#B3261E\], .text-\[\#9F2C1E\]):not(.bg-red-50, .bg-\[\#FDF3F1\]) { color:#FF9A8F !important; }
      /* The label on the cyan band: its white pill turns dark, so its text turns light. */
      html.dark .bg-white.text-\[\#00323F\],
      html.dark .bg-white > .text-\[\#00323F\] { color:#E9F1EB; }
      html.dark .skeleton { background:linear-gradient(100deg,#17241E 30%,#1E2E27 50%,#17241E 70%);
                            background-size:200% 100%; }
      html.dark dialog { color-scheme:dark; }
      html.dark #gallery { background:#121E19; color:#E9F1EB; }

      /*
      | Hover utilities are separate class names: overriding .bg-shell does
      | nothing for .hover\:bg-shell:hover, which is why hovering a header link
      | turned the pill white with near-white text on it.
      */
      html.dark .hover\:bg-shell:hover { background-color:#1C2E26 !important; }
      html.dark .hover\:bg-brand-wash:hover { background-color:#10301D !important; }
      html.dark .hover\:text-ink:hover { color:#E9F1EB !important; }
      html.dark .hover\:border-ink:hover { border-color:#8FE3AE !important; }

      /* The header in dark mode: the logo green carries it, not near-black ink. */
      html.dark #site-header nav a { color:#16C047; }
      html.dark #site-header nav a:hover { color:#5EE88A; background-color:#1C2E26; }
      /* !important, because .bg-brand-wash above also carries it and would
         otherwise win, leaving dark text on a dark pill. */
      html.dark #site-header nav a[aria-current="page"] {
        background-color:#16C047 !important;
        color:#04280F !important;
      }
      /* Covers both "Become a host" and the theme toggle: both are .btn-quiet. */
      html.dark #site-header .btn-quiet { color:#16C047; }
      html.dark #site-header .btn-quiet:hover { color:#5EE88A; background-color:#1C2E26; }

      /*
      | bg-brand-wash becomes dark in dark mode, but text-brand-on is a near
      | black meant for the bright green. Together they are unreadable, so the
      | pairing is corrected wherever it occurs: avatars, chips, info panels.
      | Scoped to that combination, so text-brand-on on a genuinely bright
      | green background is left alone.
      */
      html.dark .bg-brand-wash.text-brand-on,
      html.dark .bg-brand-wash .text-brand-on { color:#CFF5DC !important; }

      /* Photo buttons and grey-green badges stay pale in dark mode, so their text and icons stay dark. */
      html.dark :is(.bg-white\/90, .bg-white\/95, .bg-\[\#EDF2ED\]),
      html.dark .bg-white\/90 .text-ink { color:#1A1A1A !important; }

      /* The landscape band is a light illustration in both themes, so its
         heading must stay dark: light-green-on-cream was unreadable. */
      html.dark .landscape-band h1 { color:#0E3626 !important; }
      html.dark .landscape-band p { color:#3F5A4A !important; }

      /* Content pages carry their own stylesheet, so they need their own
         dark rules or every policy page stays black-on-black. */
      html.dark .page-body { color:#C2D0C7; }
      html.dark .page-body h2,
      html.dark .page-body h3,
      html.dark .page-body strong { color:#E9F1EB; }
      html.dark .page-body a { color:#5EE88A; }
      html.dark .page-body th,
      html.dark .page-body td { border-color:#24382E; }

      /* Dark mode does not override the colours chosen deliberately: the
         footer green and the protection cyan stay as they are, and both carry
         their own text colour. */

      /* Panels: plain white with a hairline, no frosting */
      .num { font-variant-numeric: tabular-nums; }

      /* Buttons */
      .btn { display:inline-flex; align-items:center; justify-content:center; gap:.5rem;
             border-radius:.625rem; padding:.75rem 1.25rem; font-weight:600; font-size:.9375rem;
             transition:transform .18s ease, background-color .18s ease, border-color .18s ease,
                        box-shadow .18s ease, color .18s ease; }
      .btn:active { transform:translateY(1px); }

      .btn-primary { background:linear-gradient(180deg,#1ACB4E,#13A93E); color:#04280F;
                     box-shadow:0 1px 2px rgba(4,40,15,.2); }
      .btn-primary:hover { background:linear-gradient(180deg,#16C047,#0F8F34);
                           box-shadow:0 6px 18px rgba(22,192,71,.35); transform:translateY(-1px); }

      .btn-outline { border:1px solid #CFCABF; background:#fff; color:#1A1A1A; }
      .btn-outline:hover { border-color:#0E3626; background:#F4F1EA; transform:translateY(-1px);
                           box-shadow:0 4px 12px rgba(14,54,38,.10); }


      .btn-quiet { color:#1A1A1A; border-radius:9999px; padding:.625rem 1rem; }
      .btn-quiet:hover { background:#F4F1EA; color:#0B6B28; }

      .btn-danger { border:1px solid #E4E0D8; color:#B3261E; background:#fff; }
      .btn-danger:hover { background:#FDF3F1; border-color:#E8C4BF; }

      .link-quiet { color:#0B6B28; font-weight:600; text-decoration:none;
                    background-image:linear-gradient(#16C047,#16C047);
                    background-size:0 2px; background-repeat:no-repeat;
                    background-position:0 100%; transition:background-size .22s ease; }
      .link-quiet:hover { background-size:100% 2px; }

      /* Form fields */
      .label { display:block; font-size:.75rem; font-weight:700; color:#1A1A1A; }
      .field { width:100%; border:1px solid #E4E0D8; border-radius:.5rem; background:#fff;
               padding:.7rem .85rem; font-size:.9375rem; color:#1A1A1A; }
      .field:focus { border-color:#0E3626; outline:none; box-shadow:0 0 0 3px rgba(22,192,71,.15); }

      /* Shimmer behind a photo until it paints */
      .skeleton { background:linear-gradient(100deg,#ECECEC 30%,#F6F6F6 50%,#ECECEC 70%);
                  background-size:200% 100%; animation:shimmer 1.4s infinite linear; }
      @keyframes shimmer { from { background-position:200% 0; } to { background-position:-200% 0; } }
      @media (prefers-reduced-motion:reduce) { .skeleton { animation:none; } }

      /* Swipeable photo strip inside a card */
      .photo-rail { display:flex; overflow-x:auto; scroll-snap-type:x mandatory;
                    scrollbar-width:none; -ms-overflow-style:none; }
      .photo-rail::-webkit-scrollbar { display:none; }

      dialog::backdrop { backdrop-filter:blur(2px); }

      .glass { background:#fff; border:1px solid #E4E0D8; border-radius:.875rem;
               box-shadow:0 1px 2px rgba(14,54,38,.05); }

      .card { background:#fff; border:1px solid #E4E0D8; border-radius:.875rem;
              box-shadow:0 1px 2px rgba(14,54,38,.04); }
      .card-img { border-radius:.875rem; overflow:hidden; background:#EDEAE3; }

      /* Listing cards: lift the frame, drift the photo */
      .stay-card { transition:transform .25s ease; }
      .stay-card:hover { transform:translateY(-4px); }
      .stay-card .card-img { transition:box-shadow .25s ease; }
      .stay-card:hover .card-img { box-shadow:0 12px 28px rgba(14,54,38,.16); }
      .stay-card img { transition:transform .6s cubic-bezier(.2,.6,.2,1); }
      .stay-card:hover img { transform:scale(1.045); }
      @media (prefers-reduced-motion:reduce) {
        .stay-card, .stay-card img, .btn { transition:none; }
        .stay-card:hover { transform:none; }
        .stay-card:hover img { transform:none; }
      }

      .leader { display:flex; align-items:baseline; gap:.75rem; }
      .leader > .fill { flex:1 1 auto; border-bottom:1px dotted #DDD; transform:translateY(-.25rem); }
      .row-scroll { scrollbar-width:none; }
      .row-scroll::-webkit-scrollbar { display:none; }

      /* Custody steps kept from the previous design, now quieter */
      .thread { position:relative; padding-left:1.6rem; }
      .thread::before { content:""; position:absolute; left:.4rem; top:.35rem; bottom:.35rem; width:1px; background:#DDD; }
      .thread > li { position:relative; padding-bottom:1rem; }
      .thread > li:last-child { padding-bottom:0; }
      .thread > li::before { content:""; position:absolute; left:-1.6rem; top:.3rem; width:.8rem; height:.8rem;
                             border-radius:999px; background:#fff; border:2px solid #DDD; }
      .thread > li[data-state="done"]::before { background:#16C047; border-color:#16C047; }
      .thread > li[data-state="now"]::before { background:#B45309; border-color:#B45309; box-shadow:0 0 0 4px #FBEFD6; }

      :where(a,button,input,select,textarea):focus-visible { outline:2px solid #222; outline-offset:2px; }
      /* Light in dark mode, except on the two bands that stay bright. In :where so fields with their own focus style keep it. */
      :where(html.dark) :where(a,button,input,select,textarea):focus-visible { outline-color:#E9F1EB; }
      :where(html.dark .landscape-band, html.dark .bg-\[\#00C7E2\]) :where(a,button,input,select,textarea):focus-visible { outline-color:#222; }
      @media (prefers-reduced-motion: reduce) { *,*::before,*::after { animation:none!important; transition:none!important; } }
    </style>
    {{-- Built by "npm run css"; goes after the inline styles so utilities win, as before --}}
    <link rel="stylesheet" href="{{ asset('css/site.css') }}?v={{ filemtime(public_path('css/site.css')) }}">
</head>
<body class="h-full bg-white font-sans text-body">

@auth
    @if (! auth()->user()->hasVerifiedEmail())
        <div class="bg-vault-wash px-6 py-2.5 text-sm text-vault lg:px-10">
            <div class="mx-auto flex max-w-[1280px] flex-wrap items-center gap-x-3 gap-y-1">
                <span class="font-semibold">Confirm your email</span>
                <span>Booking confirmations and check-in codes go to {{ auth()->user()->email }}.</span>
                <a href="{{ route('verification.notice') }}" class="font-semibold underline">Send the link</a>
            </div>
        </div>
    @endif
@endauth

@include('partials.test-mode-banner')
@include('partials.nav')

<main class="relative z-10 mx-auto w-full max-w-[1280px] px-4 py-6 sm:px-6 sm:py-8 lg:px-10">
    @if (session('status'))
        <p class="mb-6 rounded-xl border border-brand/40 bg-brand-wash px-4 py-3 text-sm text-brand-on">{{ session('status') }}</p>
    @endif
    @if (session('warning'))
        <p class="mb-6 rounded-xl border border-vault/40 bg-vault-wash px-4 py-3 text-sm text-vault">
            {{ session('warning') }}
        </p>
    @endif
    @if (session('error'))
        <p class="mb-6 rounded-xl border border-[#F0D2CE] bg-[#FDF3F1] px-4 py-3 text-sm text-[#B3261E]">{{ session('error') }}</p>
    @endif
    @if ($errors->any())
        <div class="mb-6 rounded-xl border border-[#F0D2CE] bg-[#FDF3F1] px-4 py-3 text-sm text-[#B3261E]">
            <ul class="space-y-1">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    @yield('content')
</main>

@include('partials.footer')
@include('partials.instant')
@stack('scripts')
<script>
  if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {}));
  }
</script>
<script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.1/dist/cdn.min.js"></script>
</body>
</html>
