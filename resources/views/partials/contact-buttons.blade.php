@php
    // One company number and inbox for everyone. Guests and hosts never get
    // each other's details; every conversation comes through us.
    $support = \App\Support\Company::support();
    $ref = $reference ?? null;
    $topic = $topic ?? 'a booking';
    $message = $ref
        ? "Hi UrbanBNB, I need help with {$topic} (reference {$ref})."
        : 'Hi UrbanBNB, I need help with a booking.';
    $size = $compact ?? false ? 'px-3 py-2 text-sm' : '';
@endphp

<div class="flex flex-wrap items-center gap-2">
    <a href="{{ \App\Support\Company::whatsappLink($message) }}"
       target="_blank" rel="noopener" class="btn btn-outline {{ $size }}">
        <svg viewBox="0 0 24 24" class="h-4 w-4 text-brand" fill="currentColor" aria-hidden="true">
            <path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5.1-1.3A10 10 0 1 0 12 2Zm5.5 14.2c-.2.7-1.3 1.3-1.9 1.3-.5 0-1.1.2-3.6-.8-3-1.3-5-4.4-5.1-4.6-.2-.2-1.2-1.6-1.2-3s.7-2.1 1-2.4c.2-.3.5-.4.7-.4h.5c.2 0 .4 0 .6.5l.9 2.1c.1.2.1.4 0 .6l-.4.6-.3.3c-.1.2-.3.3-.1.6.1.3.7 1.2 1.5 1.9 1 .9 1.8 1.2 2.1 1.3.2.1.4.1.6-.1l.8-1c.2-.2.4-.2.6-.1l2 1c.3.1.4.2.5.3.1.2.1.8-.2 1.4Z"/>
        </svg>
        WhatsApp
    </a>
    <a href="{{ \App\Support\Company::telLink() }}" class="btn btn-outline {{ $size }}">Call</a>
    <a href="mailto:{{ $support['email'] }}?subject={{ rawurlencode($ref ? 'Booking '.$ref : 'Help with a booking') }}"
       class="btn btn-outline {{ $size }}">Email</a>
</div>
