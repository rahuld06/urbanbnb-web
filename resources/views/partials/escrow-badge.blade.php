@php
    $map = [
        'awaiting_payment'     => ['Awaiting payment', 'text-muted bg-[#EDF2ED]'],
        'authorized'           => ['Authorised', 'text-vault bg-vault-wash'],
        'held_in_escrow'       => ['Protected by UrbanBNB', 'text-vault bg-vault-wash'],
        'payout_processing'    => ['Paying out', 'text-gov bg-gov-wash'],
        'released_to_host'     => ['Released to host', 'text-brand-on bg-brand-wash'],
        'refunded_to_customer' => ['Refunded', 'text-body bg-[#EDF2ED]'],
        'disputed'             => ['On hold', 'text-[#9F2C1E] bg-[#FDF3F1]'],
        'voided'               => ['Cancelled', 'text-muted bg-[#EDF2ED]'],
        'failed'               => ['Failed', 'text-[#9F2C1E] bg-[#FDF3F1]'],
    ];
    [$label, $classes] = $map[$status] ?? ['Unknown', 'text-muted bg-[#EDF2ED]'];
@endphp
<span class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold {{ $classes }}">{{ $label }}</span>
