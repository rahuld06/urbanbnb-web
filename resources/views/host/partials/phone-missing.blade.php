@if (! auth()->user()->phone)
    <div class="card mt-6 flex flex-wrap items-center gap-4 border-vault/40 bg-vault-wash p-5">
        <p class="text-ink">
            <strong>Add your mobile number</strong> so guests and our team can reach you about bookings.
        </p>
        <a href="{{ route('profile') }}#phone" class="btn btn-primary ml-auto">Add mobile number</a>
    </div>
@endif
