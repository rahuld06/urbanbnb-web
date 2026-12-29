@php
    $groups = \App\Models\Page::footerGroups();
    $support = \App\Support\Company::support();
    $columns = [
        'support' => 'Support',
        'hosting' => 'Hosting',
        'company' => 'UrbanBNB',
    ];
@endphp
<footer class="mt-20 bg-[#00520A] text-white/80">
    <div class="mx-auto max-w-[1280px] px-6 py-12 lg:px-10">
        <div class="grid gap-10 sm:grid-cols-3">
            <div>
                <h2 class="text-sm font-bold uppercase tracking-wider text-white/65">Support</h2>
                <ul class="mt-4 space-y-3 text-sm">
                    <li><a href="{{ route('support') }}" class="transition-colors hover:text-white">Help centre</a></li>
                    <li class="num">
                        <a href="{{ \App\Support\Company::whatsappLink() }}" target="_blank" rel="noopener"
                           class="transition-colors hover:text-white">WhatsApp {{ $support['phone'] }}</a>
                    </li>
                    <li><a href="mailto:{{ \App\Support\Company::pageEmail() }}" class="transition-colors hover:text-white">{{ \App\Support\Company::pageEmail() }}</a></li>
                    @foreach ($groups['support'] ?? [] as $page)
                        <li><a href="{{ route('page', $page) }}" class="transition-colors hover:text-white">{{ $page->title }}</a></li>
                    @endforeach
                </ul>
            </div>

            @foreach (['hosting', 'company'] as $key)
                <div>
                    <h2 class="text-sm font-bold uppercase tracking-wider text-white/65">{{ $columns[$key] }}</h2>
                    <ul class="mt-4 space-y-3 text-sm">
                        @if ($key === 'hosting')
                            <li><a href="{{ route('host.landing') }}" class="transition-colors hover:text-white">Become a host</a></li>
                            <li><a href="{{ route('partner.show') }}" class="transition-colors hover:text-white">Freelancer partners</a></li>
                        @endif
                        @foreach ($key === 'company' ? \App\Models\Page::cityGuides() : [] as $page)
                            <li><a href="{{ route('page', $page) }}" class="transition-colors hover:text-white">{{ $page->title }}</a></li>
                        @endforeach
                        @foreach ($groups[$key] ?? [] as $page)
                            <li><a href="{{ route('page', $page) }}" class="transition-colors hover:text-white">{{ $page->title }}</a></li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>

        {{-- The Android apps: links once they are on Google Play (admin: Contact and company) --}}
        <div class="mt-12">
            <h2 class="text-sm font-bold uppercase tracking-wider text-white/65">Android apps</h2>
            <ul class="mt-4 flex flex-wrap gap-3 text-sm">
                @foreach (['guest' => 'For guests', 'host' => 'For hosts'] as $key => $for)
                    @php
                        $app = config("apps.{$key}");
                        $app['on_play'] = (bool) \App\Support\Settings::get($key.'_app_on_play');
                        $tag = $app['on_play'] ? 'a' : 'div';
                    @endphp
                    <li>
                        <{{ $tag }} @if ($app['on_play']) href="https://play.google.com/store/apps/details?id={{ $app['package'] }}" target="_blank" rel="noopener" @endif
                            class="flex items-center gap-3 rounded-xl border border-white/20 px-4 py-3 {{ $app['on_play'] ? 'transition-colors hover:border-white' : '' }}">
                            <img src="{{ asset('app-icon-192.png') }}" alt="" width="36" height="36" loading="lazy" class="shrink-0 rounded-lg">
                            <span>
                                <span class="block font-semibold text-white">{{ $app['name'] }}</span>
                                <span class="block text-white/65">{{ $for }} · {{ $app['on_play'] ? 'Get it on Google Play' : 'Coming soon to Google Play' }}</span>
                            </span>
                        </{{ $tag }}>
                    </li>
                @endforeach
            </ul>
        </div>

        <div class="mt-12 flex flex-wrap items-center gap-x-4 gap-y-2 border-t border-white/20 pt-6 text-sm text-white/65">
            <p>© {{ date('Y') }} {{ \App\Support\Company::issuer()['legal_name'] }}</p>
            @foreach ($groups['legal'] ?? [] as $page)
                <a href="{{ route('page', $page) }}" class="transition-colors hover:text-white">{{ $page->title }}</a>
            @endforeach
            <a href="{{ route('grievance') }}" class="transition-colors hover:text-white">Grievance officer</a>
            <p class="num ml-auto">UrbanBNB Protection on every booking, until {{ \App\Support\PayoutTiming::afterShort() }}.</p>
        </div>
    </div>
</footer>
