@php
    // guest | host. Partners use the host inbox.
    $isHost = $audience === 'host';
    $inbox = $isHost ? \App\Support\Company::hostEmail() : \App\Support\Company::guestEmail();
@endphp
<p class="mt-5 text-sm text-muted">
    Need help? Write to
    <a href="mailto:{{ $inbox }}?subject={{ rawurlencode($isHost ? 'Host Support Request' : 'Guest Support Request') }}"
       class="link-quiet">{{ $inbox }}</a>
</p>
