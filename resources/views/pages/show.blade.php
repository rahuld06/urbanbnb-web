@extends('layouts.app', ['structuredData' => \App\Support\Seo::breadcrumb($page->title, route('page', $page))])
@section('title', \App\Support\Seo::pageTitle($page))
@section('description', \App\Support\Seo::pageDescription($page))

@section('content')
<article class="mx-auto max-w-2xl">
    @unless ($page->is_published)
        <p class="mb-6 rounded-xl border border-vault/40 bg-vault-wash px-4 py-3 text-sm text-vault">
            Draft. Only admins can see this page.
        </p>
    @endunless

    @if ($page->needs_legal_review)
        <p class="mb-6 rounded-xl border border-[#F0D2CE] bg-[#FDF3F1] px-4 py-3 text-sm text-[#B3261E]">
            <span class="font-semibold">Not legal advice, and not yet reviewed by a lawyer.</span>
            This is a working draft written from how the platform behaves. Have it checked before relying on it.
        </p>
    @endif

    <h1 class="text-[26px] font-bold leading-tight text-ink">{{ $page->title }}</h1>
    @if ($page->excerpt)
        <p class="mt-2 text-[1.0625rem]">{{ $page->filled('excerpt') }}</p>
    @endif

    {{-- Written by admins in the panel, so the HTML is trusted --}}
    <div class="page-body mt-8">{!! $page->filled() !!}</div>

    <p class="mt-10 border-t border-line pt-6 text-sm text-muted">
        Last updated {{ $page->updated_at->format('j F Y') }}.
        Something unclear? <a href="{{ route('support') }}" class="font-semibold underline">Talk to us</a>.
    </p>
</article>
@endsection

@push('scripts')
<style>
    .page-body { color: #3F3F3F; font-size: 16px; line-height: 1.65; }
    .page-body h2 { color: #222; font-size: 19px; font-weight: 700; margin: 28px 0 8px; }
    .page-body h3 { color: #222; font-size: 16px; font-weight: 700; margin: 22px 0 6px; }
    .page-body p { margin: 0 0 14px; }
    .page-body ul, .page-body ol { margin: 0 0 16px; padding-left: 22px; }
    .page-body li { margin-bottom: 6px; }
    .page-body ul { list-style: disc; }
    .page-body ol { list-style: decimal; }
    .page-body a { color: #0E7D2E; font-weight: 600; text-decoration: underline; }
    .page-body strong { color: #222; }
    .page-body table { width: 100%; border-collapse: collapse; margin: 0 0 16px; }
    .page-body th, .page-body td { border-bottom: 1px solid #DDD; padding: 8px 0; text-align: left; }
</style>
@endpush
