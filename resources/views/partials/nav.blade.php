@php($user = auth()->user())
<header id="site-header" class="sticky top-0 z-40 border-b border-line/70 bg-white/70 backdrop-blur-xl transition-shadow duration-200 supports-[backdrop-filter]:bg-white/55">
    <div class="mx-auto flex max-w-[1280px] items-center gap-4 px-4 py-2.5 sm:px-6 sm:py-4 lg:px-10">
        <a href="{{ route('home') }}" class="flex shrink-0 items-center" aria-label="UrbanBNB home">
            {{-- One logo on every screen size, just scaled down on phones --}}
            <img src="{{ asset('urbanbnb-logo-small.webp') }}" alt="UrbanBNB" width="330" height="110" class="h-8 w-auto sm:h-9">
        </a>

        {{-- Centre navigation. Every item goes somewhere real: a link that
             leads nowhere costs more trust than an empty space does. --}}
        <nav class="hidden items-center gap-1 md:flex" aria-label="Main">
            @php($links = array_merge(
                [['label' => 'Stays', 'url' => route('home'), 'active' => request()->routeIs('home') || request()->routeIs('stays.*')]],
                $user?->isPartner() ? [['label' => 'Partner dashboard', 'url' => route('partner.dashboard'), 'active' => request()->routeIs('partner.*')]] : [],
                $user ? [
                    ['label' => 'Trips', 'url' => route('trips'), 'active' => request()->routeIs('trips')],
                    ['label' => 'Saved', 'url' => route('wishlist'), 'active' => request()->routeIs('wishlist')],
                    ['label' => 'Messages', 'url' => route('messages'), 'active' => request()->routeIs('messages*')],
                ] : [
                    ['label' => 'How it works', 'url' => route('page', 'how-urbanbnb-protection-works'), 'active' => false],
                ],
                [['label' => 'Help', 'url' => route('support'), 'active' => request()->routeIs('support')]],
            ))

            @foreach ($links ?? [] as $link)
                <a href="{{ $link['url'] }}"
                   @class([
                       'rounded-full px-3.5 py-2 text-sm font-semibold transition-colors',
                       'bg-brand-wash text-brand-on' => $link['active'],
                       'text-ink hover:bg-shell' => ! $link['active'],
                   ])
                   @if ($link['active']) aria-current="page" @endif>
                    {{ $link['label'] }}
                </a>
            @endforeach
        </nav>


        <div class="ml-auto flex shrink-0 items-center gap-1">
            <button type="button" id="theme-toggle"
                    class="btn-quiet grid h-10 w-10 place-items-center rounded-full"
                    aria-label="Switch between light and dark" title="Light or dark">
                {{-- Sun shows in dark mode (tap for light), moon in light mode --}}
                <svg class="hidden h-5 w-5 dark:block" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                    <circle cx="12" cy="12" r="4.5"/>
                    <path d="M11 1h2v3.2h-2V1Zm0 18.8h2V23h-2v-3.2ZM1 11h3.2v2H1v-2Zm18.8 0H23v2h-3.2v-2ZM4.0 2.6l2.3 2.3-1.4 1.4-2.3-2.3 1.4-1.4Zm13.1 13.1 2.3 2.3-1.4 1.4-2.3-2.3 1.4-1.4ZM20 4.0l-2.3 2.3-1.4-1.4 2.3-2.3L20 4.0ZM6.9 17.1l-2.3 2.3-1.4-1.4 2.3-2.3 1.4 1.4Z"/>
                </svg>
                <svg class="h-5 w-5 dark:hidden" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                    <path d="M21.6 14.2A8.5 8.5 0 0 1 9.8 2.4a9.5 9.5 0 1 0 11.8 11.8Z"/>
                </svg>
            </button>

            @auth
                @if ($user->isHost())
                    <a href="{{ route('host.dashboard') }}" class="btn btn-quiet hidden text-sm font-semibold sm:inline-flex">Switch to hosting</a>
                @elseif (! $user->isAdmin() && ! $user->isPartner())
                    <a href="{{ route('host.landing') }}" class="btn btn-quiet hidden text-sm font-semibold sm:inline-flex">Become a host</a>
                @endif
            @else
                <a href="{{ route('host.landing') }}" class="btn btn-quiet hidden text-sm font-semibold sm:inline-flex">Become a host</a>
            @endauth

            <div class="relative">
                <button type="button" id="menu-button"
                        class="flex items-center gap-3 rounded-full border border-line py-1.5 pl-3 pr-1.5 hover:shadow-pill"
                        aria-label="Account menu" aria-haspopup="true" aria-expanded="false">
                    <svg viewBox="0 0 24 24" class="h-4 w-4 text-ink" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M3 6h18M3 12h18M3 18h18" stroke-linecap="round"/>
                    </svg>
                    <span class="grid h-8 w-8 place-items-center rounded-full bg-ink text-xs font-bold text-white">
                        {{ auth()->check() ? Str::upper(Str::substr($user->name, 0, 1)) : '?' }}
                    </span>
                </button>

                <div id="menu" class="absolute right-0 top-12 hidden w-60 overflow-hidden rounded-xl border border-line bg-white py-2 shadow-panel">
                    {{-- The header links are hidden on phones, so they live here --}}
                    <div class="md:hidden">
                        @foreach ($links ?? [] as $link)
                            <a href="{{ $link['url'] }}"
                               @class([
                                   'block px-4 py-3 text-sm hover:bg-shell',
                                   'font-bold text-brand-deep' => $link['active'],
                                   'font-semibold' => ! $link['active'],
                               ])>{{ $link['label'] }}</a>
                        @endforeach
                        <hr class="my-2 border-line">
                    </div>

                    @auth
                        <p class="px-4 py-2 text-sm font-semibold text-ink">{{ $user->name }}</p>
                        <a href="{{ route('trips') }}" class="block px-4 py-3 text-sm hover:bg-shell">Trips</a>
                        @if ($user->isHost())
                            <a href="{{ route('host.dashboard') }}" class="block px-4 py-3 text-sm hover:bg-shell">Host desk</a>
                            <a href="{{ route('host.listings') }}" class="block px-4 py-3 text-sm hover:bg-shell">Your places</a>
                            <a href="{{ route('host.verification') }}" class="block px-4 py-3 text-sm hover:bg-shell">Verification</a>
                            <a href="{{ route('host.payout-account') }}" class="block px-4 py-3 text-sm hover:bg-shell">Payout account</a>
                            <a href="{{ route('host.referrals') }}" class="block px-4 py-3 text-sm hover:bg-shell">Refer a host</a>
                        @elseif (! $user->isPartner())
                            <a href="{{ route('host.landing') }}" class="block px-4 py-3 text-sm hover:bg-shell">Become a host</a>
                        @endif
                        @if ($user->isAdmin())
                            <a href="/admin" class="block px-4 py-3 text-sm hover:bg-shell">Admin</a>
                        @endif
                        <a href="{{ route('profile') }}" class="block px-4 py-3 text-sm hover:bg-shell">Your account</a>
                        @php($unreadMessages = app(\App\Services\Messaging\MessagingService::class)->unreadCount($user))
                        <a href="{{ route('messages') }}" class="flex items-center justify-between px-4 py-3 text-sm hover:bg-shell">
                            Messages
                            @if ($unreadMessages)
                                <span class="num grid h-5 min-w-5 place-items-center rounded-full bg-brand px-1.5 text-xs font-bold text-brand-on">
                                    {{ $unreadMessages }}
                                </span>
                            @endif
                        </a>
                        <a href="{{ route('notifications') }}" class="flex items-center justify-between px-4 py-3 text-sm hover:bg-shell">
                            Notifications
                            @if ($n = $user->unreadNotifications()->count())
                                <span class="num grid h-5 min-w-5 place-items-center rounded-full bg-brand px-1.5 text-xs font-bold text-brand-on">{{ $n }}</span>
                            @endif
                        </a>
                        <a href="{{ route('kyc') }}" class="block px-4 py-3 text-sm hover:bg-shell">Your ID</a>
                        <a href="{{ route('wishlist') }}" class="block px-4 py-3 text-sm hover:bg-shell">Saved places</a>
                        <a href="{{ route('tickets') }}" class="block px-4 py-3 text-sm hover:bg-shell">Support tickets</a>
                        <a href="{{ route('support') }}" class="block px-4 py-3 text-sm hover:bg-shell">Help</a>
                        <hr class="my-2 border-line">
                        <form method="POST" action="{{ route('logout') }}">@csrf
                            <button class="block w-full px-4 py-2.5 text-left text-sm hover:bg-shell">Log out</button>
                        </form>
                    @else
                        <a href="{{ route('login') }}" class="block px-4 py-3 text-sm font-semibold hover:bg-shell">Log in</a>
                        <a href="{{ route('register') }}" class="block px-4 py-3 text-sm hover:bg-shell">Sign up</a>
                        <hr class="my-2 border-line">
                        <a href="{{ route('host.landing') }}" class="block px-4 py-3 text-sm hover:bg-shell">Become a host</a>
                    @endauth
                </div>
            </div>
        </div>
    </div>

</header>

@push('scripts')
<script>
  const menuButton = document.getElementById('menu-button');
  const menu = document.getElementById('menu');
  menuButton.addEventListener('click', (e) => {
    e.stopPropagation();
    const open = menu.classList.toggle('hidden') === false;
    menuButton.setAttribute('aria-expanded', open);
  });
  document.addEventListener('click', () => { menu.classList.add('hidden'); menuButton.setAttribute('aria-expanded', false); });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') menu.classList.add('hidden'); });
</script>
@endpush


@push('scripts')
<script>
    (() => {
        const root = document.documentElement;

        document.getElementById('theme-toggle')?.addEventListener('click', () => {
            const dark = root.classList.toggle('dark');
            // Remembered per browser; the pre-paint script in the layout reads this.
            localStorage.setItem('theme', dark ? 'dark' : 'light');
            document.querySelector('meta[name="theme-color"]')
                ?.setAttribute('content', dark ? '#0B1512' : '#16C047');
        });

        // The header only casts a shadow once there is content behind it.
        const header = document.getElementById('site-header');
        const onScroll = () => header?.classList.toggle('shadow-pill', window.scrollY > 8);
        onScroll();
        window.addEventListener('scroll', onScroll, { passive: true });
    })();
</script>
@endpush
