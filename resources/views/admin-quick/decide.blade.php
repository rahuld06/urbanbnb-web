{{-- $action, $approveLabel, $blocked (string|null) --}}
<div class="card">
    <form method="post" action="{{ $action }}">
        @csrf
        @if ($blocked)<p>{{ $blocked }}</p>@endif
        <button class="ok" name="decision" value="approve" @disabled($blocked)>{{ $approveLabel }}</button>
    </form>
</div>
<div class="card">
    <form method="post" action="{{ $action }}">
        @csrf
        <label for="reason">Reason for rejecting (they will read this)</label>
        <textarea id="reason" name="reason" required minlength="10" maxlength="450">{{ old('reason') }}</textarea>
        <button class="no" name="decision" value="reject">Reject</button>
    </form>
</div>
