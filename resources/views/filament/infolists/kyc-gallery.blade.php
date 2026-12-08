{{-- Every KYC file of one host side by side, live photo first. Click a photo to enlarge it; click again to zoom. --}}
@php
    $record = $getRecord();
    $user = $record->user;
    $items = app(\App\Services\Verification\VerificationService::class)->checklist($user);
    $order = ['selfie', 'pan', 'government_id', 'address_proof', 'bank_proof', 'property_ownership', 'noc', 'gstin_certificate'];
    usort($items, fn ($a, $b) => array_search($a['type']->value, $order) <=> array_search($b['type']->value, $order));
    $tone = ['approved' => ['#E7F8EC', '#0F7A2E', 'Verified'], 'pending' => ['#FFF6E0', '#8A5A00', 'Waiting for review'],
             'rejected' => ['#FDF3F1', '#B3261E', 'Rejected']];
@endphp

<div x-data="{ open: null, zoom: false }" @keydown.escape.window="open = null">
    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(190px,1fr));gap:14px">
        @foreach ($items as $item)
            @php
                $doc = $item['document'];
                $url = $doc ? route('admin.verification-file', $doc) : null;
                $isImage = $doc && str_starts_with((string) $doc->mime, 'image/');
                [$bg, $fg, $text] = $tone[$item['status']?->value] ?? ['#F3F4F6', '#6B7280', $item['required'] ? 'Not sent' : 'Optional, not sent'];
                $title = $item['type']->label().($item['sides'] > 1 ? ' — '.\App\Enums\VerificationDocumentType::sideLabel($item['side'], $record->id_document_type) : '');
            @endphp
            <figure style="margin:0;border:1px solid #E5E7EB;border-radius:12px;overflow:hidden;background:#fff">
                <div style="height:150px;background:#F9FAFB;display:flex;align-items:center;justify-content:center">
                    @if ($isImage)
                        <img src="{{ $url }}" alt="{{ $title }}" loading="lazy"
                             style="max-height:150px;max-width:100%;object-fit:contain;cursor:zoom-in"
                             @click="open = @js($url); zoom = false">
                    @elseif ($doc)
                        <a href="{{ $url }}" target="_blank" rel="noopener" style="color:#16C047;font-weight:600">Open PDF ↗</a>
                    @else
                        <span style="color:#9CA3AF;font-size:13px">Nothing uploaded</span>
                    @endif
                </div>
                <figcaption style="padding:10px 12px;font-size:13px">
                    <div style="font-weight:600;color:#111827">{{ $title }}</div>
                    <span style="display:inline-block;margin-top:4px;padding:2px 8px;border-radius:999px;background:{{ $bg }};color:{{ $fg }};font-size:12px;font-weight:600">{{ $text }}</span>
                    @if ($doc)
                        <div style="margin-top:4px;color:#6B7280">{{ $doc->created_at->format('j M Y') }}
                            · <a href="{{ $url }}" target="_blank" rel="noopener" style="color:#16C047">open ↗</a></div>
                        @if ($doc->mapsUrl())
                            <div style="margin-top:2px"><a href="{{ $doc->mapsUrl() }}" target="_blank" rel="noopener" style="color:#16C047">📍 {{ $doc->locationLabel() }}</a></div>
                        @endif
                        @if ($doc->rejection_reason)
                            <div style="margin-top:2px;color:#B3261E">{{ $doc->rejection_reason }}</div>
                        @endif
                    @endif
                </figcaption>
            </figure>
        @endforeach
    </div>

    <template x-if="open">
        <div @click.self="open = null"
             style="position:fixed;inset:0;z-index:60;background:rgba(0,0,0,.82);display:flex;align-items:center;justify-content:center;padding:24px"
             :style="zoom ? 'overflow:auto;align-items:flex-start;justify-content:flex-start' : ''">
            <img :src="open" alt="Document, enlarged" @click="zoom = !zoom"
                 :style="zoom ? 'max-width:none;width:200%;cursor:zoom-out' : 'max-width:92vw;max-height:88vh;cursor:zoom-in;border-radius:8px'">
            <button type="button" @click="open = null" aria-label="Close"
                    style="position:fixed;top:16px;right:20px;color:#fff;font-size:28px;line-height:1">×</button>
        </div>
    </template>
</div>
