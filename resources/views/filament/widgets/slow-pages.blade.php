<x-filament-widgets::widget>
    <x-filament::section heading="Slowest pages (last 7 days)"
        description="95 of every 100 visits were at least this fast. Over 1 second is worth a look. This is time on the server; the visitor's connection adds to it.">
        @if ($pages === [])
            <p class="text-sm text-gray-500 dark:text-gray-400">No visits recorded yet.</p>
        @else
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-gray-500 dark:text-gray-400">
                        <th style="text-align:left">Page</th>
                        <th style="text-align:right">Visits</th>
                        <th style="text-align:right">95% within</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($pages as $page)
                        <tr>
                            <td style="padding:.35rem 0; word-break:break-all">{{ $page['route'] }}</td>
                            <td style="text-align:right">{{ number_format($page['hits']) }}</td>
                            <td style="text-align:right; font-weight:{{ $page['p95'] > 1200 ? 700 : 400 }}">
                                {{ $page['p95'] >= 60000 ? 'over 10 s' : ($page['p95'] < 1000 ? $page['p95'].' ms' : $page['p95'] / 1000 .' s') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
