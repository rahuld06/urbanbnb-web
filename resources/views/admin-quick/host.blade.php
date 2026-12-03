@extends('admin-quick.layout', ['title' => 'Review host: '.$profile->display_name])
@section('content')
<div class="card">
    <dl>
        <dt>Name</dt><dd>{{ $profile->user->name }}</dd>
        <dt>Contact</dt><dd>{{ $profile->user->needsEmail() ? '' : $profile->user->email }} {{ $profile->user->phone }}</dd>
        <dt>City</dt><dd>{{ $profile->residence_city ?? 'not given' }}</dd>
        <dt>Status</dt><dd>{{ str($profile->status->value)->headline() }}@if ($profile->rejection_reason)<br>{{ $profile->rejection_reason }}@endif</dd>
    </dl>
    <a class="btn" href="{{ \App\Filament\Resources\HostProfileResource::getUrl('view', ['record' => $profile], panel: 'admin') }}">Full application</a>
</div>
<div class="card">
    <b>Documents</b>
    @forelse ($profile->user->verificationDocuments as $doc)
        <p>{{ $doc->type->label() }}: {{ $doc->status->label() }} · <a href="{{ route('admin.quick.kyc', $doc->id) }}">check</a></p>
    @empty
        <p>None sent yet.</p>
    @endforelse
</div>
@if ($profile->status === \App\Enums\HostStatus::PendingReview && $canDecide)
    @include('admin-quick.decide', ['action' => route('admin.quick.host.decide', $profile), 'approveLabel' => 'Approve this host',
        'blocked' => $complete ? null : 'Photo ID, PAN and property proof must all be verified first.'])
@endif
@endsection
