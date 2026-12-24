{{-- $summary from ReferralSummary::for(). Used by hosts and by freelancer partners. --}}
@php
    $inr = fn (float $v) => '₹'.number_format($v, fmod($v, 1) ? 2 : 0);
    $shareText = 'List your homestay on UrbanBNB with my referral code '.$summary['code'].': '.$summary['share_url'];
    $badge = ['pending' => 'bg-vault-wash text-vault', 'rewarded' => 'bg-brand-wash text-brand-on', 'rejected' => 'bg-[#FDF3F1] text-[#9F2C1E]'];
@endphp

@if ($summary['code'])
    <section class="card mt-7 p-6" x-data="{ copied: '', copy(text, what) { navigator.clipboard.writeText(text).then(() => { this.copied = what; setTimeout(() => this.copied = '', 2000); }); } }">
        <p class="text-sm text-muted">Your referral code</p>
        <p class="num mt-1 font-display text-3xl font-extrabold tracking-wide text-ink">{{ $summary['code'] }}</p>
        <p class="num mt-2 break-all text-sm">{{ $summary['share_url'] }}</p>
        <div class="mt-5 flex flex-wrap gap-3">
            <button type="button" class="btn btn-outline" @click="copy(@js($summary['code']), 'code')"
                    x-text="copied === 'code' ? 'Copied' : 'Copy code'">Copy code</button>
            <button type="button" class="btn btn-outline" @click="copy(@js($summary['share_url']), 'link')"
                    x-text="copied === 'link' ? 'Copied' : 'Copy link'">Copy link</button>
            <a href="https://wa.me/?text={{ rawurlencode($shareText) }}" target="_blank" rel="noopener" class="btn btn-primary">Share on WhatsApp</a>
        </div>
    </section>
@endif

<section class="mt-6 grid gap-4 sm:grid-cols-3">
    @foreach ([['Pending', $summary['counts']['pending']], ['Rewarded', $summary['counts']['rewarded']], ['Total earned', $inr($summary['total_earned_inr'])]] as [$label, $value])
        <div class="card p-5">
            <p class="text-sm text-muted">{{ $label }}</p>
            <p class="num mt-1 text-2xl font-extrabold text-ink">{{ $value }}</p>
        </div>
    @endforeach
</section>

<h2 class="mt-10 font-display text-xl font-bold text-ink">Hosts you referred</h2>
<div class="card mt-4 divide-y divide-line">
    @forelse ($summary['referrals'] as $row)
        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 px-5 py-4">
            <div class="min-w-0 flex-1">
                <p class="font-semibold text-ink">{{ $row['host'] }}</p>
                <p class="num text-sm text-muted">Joined {{ \Illuminate\Support\Carbon::parse($row['joined_at'])->timezone('Asia/Kolkata')->format('j M Y') }}</p>
            </div>
            <span class="num font-semibold text-ink">{{ $inr($row['reward_inr']) }}</span>
            <span class="rounded-full px-3 py-1 text-xs font-bold {{ $badge[$row['status']] }}">{{ ucfirst($row['status']) }}</span>
        </div>
    @empty
        <p class="px-5 py-10 text-center text-muted">Nobody has signed up with your code yet.</p>
    @endforelse
</div>
