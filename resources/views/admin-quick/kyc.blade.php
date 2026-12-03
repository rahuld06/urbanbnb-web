@extends('admin-quick.layout', ['title' => 'Check ID: '.$doc->user->name])
@section('content')
<div class="card">
    <dl>
        <dt>Person</dt><dd>{{ $doc->user->name }}</dd>
        <dt>Contact</dt><dd>{{ $doc->user->needsEmail() ? '' : $doc->user->email }} {{ $doc->user->phone }}</dd>
        <dt>Document</dt><dd>{{ $doc->type->label() }}</dd>
        <dt>Sent</dt><dd>{{ $doc->created_at->format('j M Y, H:i') }}</dd>
        <dt>Status</dt><dd>{{ $doc->status->label() }}@if ($doc->reviewer) by {{ $doc->reviewer->name }}@endif
            @if ($doc->rejection_reason)<br>{{ $doc->rejection_reason }}@endif</dd>
    </dl>
    <a class="btn" href="{{ route('admin.verification-file', $doc) }}" target="_blank" rel="noopener">Open the file</a>
</div>
@if ($doc->status === \App\Enums\VerificationStatus::Pending && $canDecide)
    @include('admin-quick.decide', ['action' => route('admin.quick.kyc.decide', $doc), 'approveLabel' => 'Approve this ID', 'blocked' => null])
@endif
@endsection
