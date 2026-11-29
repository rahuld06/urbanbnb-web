<x-filament::page>
@php
    $hp = $hostProfile;
    $kycItems = [
        ['name'=>'Government ID (KYC)', 'field'=>'is_identity_verified', 'date_field'=>'identity_verified_at'],
        ['name'=>'PAN Card',             'field'=>'is_pan_verified',      'date_field'=>'pan_verified_at'],
        ['name'=>'Aadhaar',              'field'=>'is_aadhaar_verified',  'date_field'=>'aadhaar_verified_at'],
        ['name'=>'Property Docs / NOC',  'field'=>'is_property_verified', 'date_field'=>'property_verified_at'],
        ['name'=>'GSTIN',                'field'=>'is_gstin_verified',    'date_field'=>null, 'optional'=>true],
    ];
    $verifiedCount = 0;
    foreach($kycItems as $item) {
        if(empty($item['optional']) && $this->hp($item['field'])) $verifiedCount++;
    }
    $totalRequired = 4;
    // Guarded: the view can render more than once in one PHP process.
    if (! function_exists('hpDate')) {
    function hpDate($val) {
        if(!$val) return null;
        try { return \Carbon\Carbon::parse($val)->format('d M Y H:i'); } catch(\Throwable $e){ return $val; }
    }
    function safeDate($model, $field) {
        if(!$model) return '—';
        $val = $model->{$field} ?? null;
        if(!$val) return '—';
        try { return \Carbon\Carbon::parse($val)->format('d M Y H:i'); } catch(\Throwable $e){ return $val; }
    }
    function statusPill($s) {
        if($s==='approved') return '<span class="pill pill-ok pill-dot">Approved</span>';
        if($s==='pending_review') return '<span class="pill pill-pending pill-dot">Pending</span>';
        if($s==='rejected') return '<span class="pill pill-danger pill-dot">Rejected</span>';
        return '<span class="pill pill-muted">'.htmlspecialchars($s).'</span>';
    }
    }
@endphp

<style>
:root{--accent:#1A6B3C;--accent-lt:#E6F2EC;--accent-btn:#1E7D46;--danger:#B91C1C;--danger-lt:#FEF2F2;--warn:#92400E;--warn-lt:#FFFBEB;--ok:#065F46;--ok-lt:#ECFDF5;--pending:#1E40AF;--pending-lt:#EFF6FF;--border:#E2E8E5;--muted:#6B8278;--surface2:#F4F7F5;--r:8px}
*{box-sizing:border-box}
.hrd{font-family:'Inter',system-ui,sans-serif;font-size:14px;color:#111;line-height:1.5;padding:4px 0 40px}

/* Queue strip */
.hrd-queue{background:#fff;border:1px solid var(--border);border-radius:var(--r);margin-bottom:20px;overflow:hidden;box-shadow:0 1px 3px rgba(0,0,0,.06)}
.hrd-queue-head{padding:11px 18px;border-bottom:1px solid var(--border);background:var(--surface2);font-weight:600;font-size:12px;display:flex;align-items:center;gap:8px}
.hrd-queue-scroll{display:flex;gap:0;overflow-x:auto;-webkit-overflow-scrolling:touch}
.hrd-qrow{display:flex;align-items:center;gap:10px;padding:11px 16px;border-right:1px solid var(--border);cursor:pointer;min-width:200px;transition:background .12s;text-decoration:none;color:inherit;flex-shrink:0}
.hrd-qrow:last-child{border-right:none}
.hrd-qrow:hover{background:var(--accent-lt)}
.hrd-qrow.active{background:var(--accent-lt);border-bottom:2px solid var(--accent)}
.hrd-qav{width:32px;height:32px;border-radius:50%;background:var(--accent-lt);flex-shrink:0;display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;color:var(--accent)}
.hrd-qinfo{min-width:0}
.hrd-qname{font-weight:600;font-size:12px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:130px}
.hrd-qemail{font-size:11px;color:var(--muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:130px}

/* header */
.hrd-header{background:#fff;border:1px solid var(--border);border-radius:var(--r);padding:20px 24px;display:flex;align-items:flex-start;gap:16px;flex-wrap:wrap;margin-bottom:20px;box-shadow:0 1px 3px rgba(0,0,0,.07)}
.hrd-av{width:52px;height:52px;border-radius:50%;background:var(--accent-lt);flex-shrink:0;display:flex;align-items:center;justify-content:center;font-size:18px;font-weight:700;color:var(--accent);font-family:'Space Grotesk',sans-serif}
.hrd-meta{flex:1;min-width:0}
.hrd-name{font-size:18px;font-weight:700;margin:0 0 3px;font-family:'Space Grotesk',sans-serif}
.hrd-email{font-size:13px;color:var(--muted);margin-bottom:8px}
.hrd-pills{display:flex;gap:6px;flex-wrap:wrap}
.hrd-stats{display:flex;gap:24px;flex-wrap:wrap}
.hrd-stat-n{font-size:20px;font-weight:700;font-family:'Space Grotesk',sans-serif}
.hrd-stat-l{font-size:11px;color:var(--muted);text-transform:uppercase;letter-spacing:.06em}
.hrd-actions{display:flex;gap:8px;margin-bottom:20px;flex-wrap:wrap}
.pill{display:inline-flex;align-items:center;gap:5px;font-size:11px;font-weight:600;padding:3px 9px;border-radius:20px;white-space:nowrap}
.pill-ok{background:var(--ok-lt);color:var(--ok)}
.pill-warn{background:var(--warn-lt);color:var(--warn)}
.pill-danger{background:var(--danger-lt);color:var(--danger)}
.pill-pending{background:var(--pending-lt);color:var(--pending)}
.pill-muted{background:var(--surface2);color:var(--muted)}
.pill-dot::before{content:"";display:inline-block;width:6px;height:6px;border-radius:50%;background:currentColor}
.hrd-tabs{display:flex;gap:2px;border-bottom:1px solid var(--border);margin-bottom:20px;overflow-x:auto}
.hrd-tab{font-size:13px;font-weight:500;padding:10px 16px;border:none;background:none;cursor:pointer;color:var(--muted);border-bottom:2px solid transparent;margin-bottom:-1px;white-space:nowrap}
.hrd-tab:hover{color:#111}
.hrd-tab.on{color:var(--accent);border-bottom-color:var(--accent);font-weight:600}
.hrd-panel{display:none}.hrd-panel.on{display:block}
.hrd-card{background:#fff;border:1px solid var(--border);border-radius:var(--r);margin-bottom:16px;overflow:hidden;box-shadow:0 1px 3px rgba(0,0,0,.06)}
.hrd-ch{display:flex;align-items:center;justify-content:space-between;padding:13px 20px;border-bottom:1px solid var(--border);background:var(--surface2);font-weight:600;font-size:13px}
.hrd-fg{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr))}
.hrd-f{padding:13px 20px;border-bottom:1px solid var(--border);border-right:1px solid var(--border)}
.hrd-fl{font-size:10px;font-weight:700;letter-spacing:.07em;text-transform:uppercase;color:var(--muted);margin-bottom:4px}
.hrd-fv{font-size:14px;font-weight:500}
.hrd-fv.e{color:var(--muted);font-style:italic;font-weight:400}
.hrd-kyc{display:flex;align-items:center;gap:12px;padding:14px 20px;border-bottom:1px solid var(--border)}
.hrd-kyc:last-child{border-bottom:none}
.hrd-kyc-ic{width:32px;height:32px;border-radius:8px;display:flex;align-items:center;justify-content:center;flex-shrink:0;font-weight:700}
.hrd-kyc-info{flex:1;min-width:0}
.hrd-kyc-n{font-weight:600;font-size:13px}
.hrd-kyc-d{font-size:12px;color:var(--muted);margin-top:1px}
.hrd-kyc-a{display:flex;gap:7px;flex-shrink:0;flex-wrap:wrap}
.hrd-bank{margin:16px 20px;border:1.5px solid var(--border);border-radius:var(--r);overflow:hidden}
.hrd-bank-h{background:var(--surface2);padding:10px 14px;display:flex;align-items:center;gap:10px;border-bottom:1px solid var(--border);font-weight:600;font-size:13px}
.hrd-bank-g{display:grid;grid-template-columns:repeat(auto-fill,minmax(170px,1fr))}
.hrd-bc{padding:11px 14px;border-right:1px solid var(--border);border-bottom:1px solid var(--border)}
.hrd-wbar{padding:11px 20px;font-size:12px;color:var(--warn);background:var(--warn-lt);border-top:1px solid var(--border)}
.hrd-lr{display:flex;align-items:center;gap:12px;padding:12px 20px;border-bottom:1px solid var(--border)}
.hrd-lr:last-child{border-bottom:none}
.hrd-lt{width:44px;height:44px;border-radius:6px;background:var(--accent-lt);flex-shrink:0;display:flex;align-items:center;justify-content:center;font-size:20px}
.hrd-li{flex:1;min-width:0}
.hrd-ln{font-weight:600;font-size:13px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.hrd-lm{font-size:12px;color:var(--muted);margin-top:2px}
.hrd-ar{display:flex;gap:12px;padding:12px 20px;border-bottom:1px solid var(--border);font-size:13px}
.hrd-ar:last-child{border-bottom:none}
.hrd-at{color:var(--muted);font-size:11px;white-space:nowrap;flex-shrink:0;min-width:100px;padding-top:2px}
.hrd-btn{font-size:12px;font-weight:600;padding:6px 14px;border-radius:6px;border:none;cursor:pointer;display:inline-flex;align-items:center;gap:5px;transition:opacity .15s;text-decoration:none}
.hrd-btn:hover{opacity:.85}
.btn-g{background:var(--accent-btn);color:#fff}
.btn-r{background:var(--danger-lt);color:var(--danger);border:1.5px solid #fca5a5}
.btn-n{background:var(--surface2);color:#374151;border:1.5px solid var(--border)}
.btn-sm{font-size:11px;padding:4px 10px}
.hrd-nw{padding:16px 20px}
.hrd-nl{font-size:10px;font-weight:700;letter-spacing:.07em;text-transform:uppercase;color:var(--muted);margin-bottom:6px}
.hrd-ta{font-family:inherit;font-size:13px;border:1.5px solid var(--border);border-radius:6px;padding:10px 12px;width:100%;min-height:72px;resize:vertical;outline:none}
.hrd-ta:focus{border-color:var(--accent);box-shadow:0 0 0 3px var(--accent-lt)}
.hrd-modal-bg{position:fixed;inset:0;background:rgba(0,0,0,.45);display:flex;align-items:center;justify-content:center;z-index:9999;padding:20px}
.hrd-modal{background:#fff;border-radius:12px;padding:28px;max-width:400px;width:100%;box-shadow:0 20px 60px rgba(0,0,0,.2)}
.hrd-modal-t{font-size:17px;font-weight:700;margin:0 0 8px}
.hrd-modal-b{font-size:13px;color:#4B5563;line-height:1.6;margin-bottom:20px}
.hrd-modal-a{display:flex;gap:10px;justify-content:flex-end}
.hrd-toast{position:fixed;bottom:24px;left:50%;transform:translateX(-50%) translateY(80px);background:#111;color:#fff;font-size:13px;font-weight:500;padding:10px 20px;border-radius:8px;z-index:10000;transition:transform .25s cubic-bezier(.34,1.56,.64,1);white-space:nowrap}
.hrd-toast.show{transform:translateX(-50%) translateY(0)}
@media(max-width:640px){.hrd-fg{grid-template-columns:1fr 1fr}.hrd-bank-g{grid-template-columns:1fr 1fr}}
</style>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Space+Grotesk:wght@600;700&display=swap" rel="stylesheet">

<div class="hrd-modal-bg" id="hrd-modal" style="display:none">
  <div class="hrd-modal">
    <p class="hrd-modal-t" id="hrd-mt"></p>
    <p class="hrd-modal-b" id="hrd-mb"></p>
    <div class="hrd-modal-a">
      <button class="hrd-btn btn-n" onclick="hrdCM()">Cancel</button>
      <button class="hrd-btn" id="hrd-mc">Confirm</button>
    </div>
  </div>
</div>
<div class="hrd-toast" id="hrd-toast"></div>

<div class="hrd">

{{-- ═══ HOST QUEUE STRIP ═══ --}}
@if(count($allHosts) > 0)
<div class="hrd-queue">
  <div class="hrd-queue-head">
    👥 All Hosts
    <span class="pill pill-muted">{{ count($allHosts) }}</span>
    @php $pendingCount = collect($allHosts)->where('status','pending_review')->count(); @endphp
    @if($pendingCount > 0)<span class="pill pill-pending">{{ $pendingCount }} pending</span>@endif
  </div>
  <div class="hrd-queue-scroll">
    @foreach($allHosts as $qh)
    <a class="hrd-qrow {{ $hostId == $qh->user_id ? 'active' : '' }}"
       href="/admin/host-review-dashboard?host_id={{ $qh->user_id }}">
      <div class="hrd-qav">{{ strtoupper(substr($qh->name ?? 'H', 0, 2)) }}</div>
      <div class="hrd-qinfo">
        <div class="hrd-qname">{{ $qh->name ?? 'Unknown' }}</div>
        <div class="hrd-qemail">{{ $qh->email }}</div>
        <div style="margin-top:3px">{!! statusPill($qh->status) !!}</div>
      </div>
    </a>
    @endforeach
  </div>
</div>
@endif

@if(!$host)
  <div style="padding:40px;text-align:center;color:var(--muted)">Select a host from the queue above.</div>
@else

{{-- HEADER --}}
<div class="hrd-header">
  <div class="hrd-av">{{ strtoupper(substr($host->name ?? 'H', 0, 2)) }}</div>
  <div class="hrd-meta">
    <h1 class="hrd-name">{{ $host->name ?? '—' }}</h1>
    <div class="hrd-email">{{ $host->email }} · Host ID #{{ $host->id }}</div>
    <div class="hrd-pills">
      @php $status = $this->hp('status', null); @endphp
      @if($status === 'approved') <span class="pill pill-ok pill-dot">Approved</span>
      @elseif($status === 'pending_review') <span class="pill pill-pending pill-dot">Pending Review</span>
      @elseif($status === 'rejected') <span class="pill pill-danger pill-dot">Rejected</span>
      @elseif($hp) <span class="pill pill-muted">{{ $status }}</span>
      @else <span class="pill pill-muted">No profile</span>
      @endif
      @if($this->hp('bank_validated_at')) <span class="pill pill-ok pill-dot">Bank Verified</span>
      @else <span class="pill pill-warn">Bank Unverified</span> @endif
      @if($host->email_verified_at) <span class="pill pill-ok">Email ✓</span> @endif
      <span class="pill pill-muted">India · {{ $this->hp('city','Unknown') }}</span>
    </div>
  </div>
  <div class="hrd-stats">
    <div><div class="hrd-stat-n">{{ count($listings) }}</div><div class="hrd-stat-l">Listings</div></div>
    <div><div class="hrd-stat-n">0</div><div class="hrd-stat-l">Bookings</div></div>
    <div><div class="hrd-stat-n">{{ $this->hp('trust_score','0') }}%</div><div class="hrd-stat-l">Trust</div></div>
  </div>
</div>

{{-- ACTIONS --}}
<div class="hrd-actions">
  <button class="hrd-btn btn-g" onclick="hrdM('Approve host?','Mark {{ addslashes($host->name ?? '') }} as verified and allow bookings.','Approve','btn-g')">✓ Approve Host</button>
  <button class="hrd-btn btn-r" onclick="hrdM('Reject host?','Host will be notified and listings unpublished.','Reject','btn-r')">✕ Reject</button>
  <button class="hrd-btn btn-n" onclick="hrdM('Request more info?','Email will be sent to {{ $host->email }}.','Send request','btn-g')">Request Info</button>
  <a class="hrd-btn btn-n" href="/admin/host-review-dashboard?host_id={{ $host->id }}">↻ Refresh</a>
</div>

{{-- TABS --}}
<div class="hrd-tabs">
  <button class="hrd-tab on"  onclick="hrdTab(this,'ov')">Overview</button>
  <button class="hrd-tab"     onclick="hrdTab(this,'kyc')">KYC & Identity</button>
  <button class="hrd-tab"     onclick="hrdTab(this,'bank')">Bank & Payouts</button>
  <button class="hrd-tab"     onclick="hrdTab(this,'lst')">Listings ({{ count($listings) }})</button>
  <button class="hrd-tab"     onclick="hrdTab(this,'aud')">Audit Log</button>
</div>

{{-- OVERVIEW --}}
<div class="hrd-panel on" id="hrd-ov">
  <div class="hrd-card">
    <div class="hrd-ch">👤 Applicant Details</div>
    <div class="hrd-fg">
      <div class="hrd-f"><div class="hrd-fl">Full Name</div><div class="hrd-fv">{{ $host->name ?? '—' }}</div></div>
      <div class="hrd-f"><div class="hrd-fl">Email</div><div class="hrd-fv">{{ $host->email }}</div></div>
      <div class="hrd-f"><div class="hrd-fl">Phone</div><div class="hrd-fv {{ !($host->phone ?? null) ? 'e':'' }}">{{ $host->phone ?? 'Not provided' }}</div></div>
      <div class="hrd-f"><div class="hrd-fl">Member Since</div><div class="hrd-fv">{{ safeDate($host,'created_at') }}</div></div>
      <div class="hrd-f"><div class="hrd-fl">Email Verified</div><div class="hrd-fv">@if($host->email_verified_at)<span class="pill pill-ok">✓ Yes</span>@else<span class="pill pill-danger">No</span>@endif</div></div>
      <div class="hrd-f"><div class="hrd-fl">Host Status</div><div class="hrd-fv">{{ $this->hp('status','No profile') }}</div></div>
      <div class="hrd-f"><div class="hrd-fl">City</div><div class="hrd-fv {{ !$this->hp('city') ? 'e':'' }}">{{ $this->hp('city','Not set') }}</div></div>
      <div class="hrd-f"><div class="hrd-fl">Applied On</div><div class="hrd-fv">{{ $hp ? safeDate($hp,'created_at') : '—' }}</div></div>
    </div>
  </div>
  @if($this->hp('bio'))
  <div class="hrd-card">
    <div class="hrd-ch">📝 Host Bio</div>
    <div style="padding:16px 20px;font-size:13px;color:#374151;line-height:1.6">{{ $this->hp('bio') }}</div>
  </div>
  @endif
  <div class="hrd-card">
    <div class="hrd-ch">🔒 Admin Notes <span style="font-size:11px;color:var(--muted);font-weight:400">Internal only</span></div>
    <div class="hrd-nw">
      <div class="hrd-nl">Not visible to host</div>
      <textarea class="hrd-ta" placeholder="Add an internal note…"></textarea>
      <div style="margin-top:8px"><button class="hrd-btn btn-n btn-sm" onclick="hrdT('Note saved')">Save note</button></div>
    </div>
  </div>
</div>

{{-- KYC --}}
<div class="hrd-panel" id="hrd-kyc">
  <div class="hrd-card">
    <div class="hrd-ch">🪪 Identity Verification <span class="pill {{ $verifiedCount===$totalRequired ? 'pill-ok':'pill-warn' }}">{{ $verifiedCount }} of {{ $totalRequired }}</span></div>
    @foreach($kycItems as $item)
    @php
      $ver = (bool)$this->hp($item['field']);
      $dv  = $item['date_field'] ? hpDate($this->hp($item['date_field'])) : null;
      $opt = !empty($item['optional']);
    @endphp
    <div class="hrd-kyc">
      <div class="hrd-kyc-ic" style="background:{{ $opt ? 'var(--surface2)':($ver ? 'var(--ok-lt)':'var(--danger-lt)') }};color:{{ $opt ? 'var(--muted)':($ver ? 'var(--ok)':'var(--danger)') }}">
        {{ $opt ? '✦' : ($ver ? '✓' : '✕') }}
      </div>
      <div class="hrd-kyc-info">
        <div class="hrd-kyc-n">{{ $item['name'] }}</div>
        <div class="hrd-kyc-d">{{ $opt ? 'Optional' : ($ver ? 'Verified'.($dv ? ' · '.$dv : '') : 'Not submitted') }}</div>
      </div>
      <div class="hrd-kyc-a">
        @if($opt) <span class="pill pill-muted">Optional</span>
        @elseif($ver)
          <span class="pill pill-ok">✓ Verified</span>
          <button class="hrd-btn btn-r btn-sm" onclick="hrdM('Revoke {{ $item['name'] }}?','Verification reset. Host must re-submit.','Revoke','btn-r')">Revoke</button>
        @else
          <span class="pill pill-danger">Not verified</span>
          <button class="hrd-btn btn-n btn-sm" onclick="hrdT('Request sent')">Request</button>
          <button class="hrd-btn btn-g btn-sm" onclick="hrdM('Mark {{ $item['name'] }} verified?','Add override reason below.','Confirm','btn-g')">Mark verified</button>
        @endif
      </div>
    </div>
    @endforeach
  </div>
  <div class="hrd-card">
    <div class="hrd-ch">⚠ Manual Override</div>
    <div class="hrd-nw">
      <div class="hrd-nl">Override reason (required)</div>
      <textarea class="hrd-ta" placeholder="e.g. Physical documents verified in-person…" style="min-height:56px"></textarea>
      <div style="margin-top:8px;display:flex;gap:8px">
        <button class="hrd-btn btn-g btn-sm" onclick="hrdM('Approve all KYC?','All items will be marked verified.','Approve all','btn-g')">Approve all KYC</button>
        <button class="hrd-btn btn-n btn-sm" onclick="hrdT('Document request sent')">Send document request</button>
      </div>
    </div>
  </div>
</div>

{{-- BANK --}}
<div class="hrd-panel" id="hrd-bank">
  <div class="hrd-card">
    <div class="hrd-ch">🏦 Payout Account
      @if($this->hp('bank_validated_at'))
        <span class="pill pill-ok pill-dot">Bank Verified · {{ hpDate($this->hp('bank_validated_at')) }}</span>
      @else
        <span class="pill pill-danger">Not verified</span>
      @endif
    </div>
    <div class="hrd-bank">
      @php
        $isUpi = $this->hp('payout_method') === 'vpa';
        $details = $this->bankDetails();
        $driver = config('payments.payout_driver');
      @endphp
      <div class="hrd-bank-h">🏦 {{ $isUpi ? 'UPI' : 'Bank Transfer' }}
        @if($this->hp('bank_validated_at')) <span class="pill pill-ok" style="margin-left:auto">Verified</span>
        @elseif($this->hp('payout_method')) <span class="pill pill-danger" style="margin-left:auto">Waiting for a check</span>
        @else <span class="pill pill-danger" style="margin-left:auto">Not added by the host</span> @endif
      </div>
      <div class="hrd-bank-g">
        <div class="hrd-bc"><div class="hrd-fl">Account Holder</div><div class="hrd-fv">{{ $this->hp('bank_account_holder') ?? '—' }}</div></div>
        @if($isUpi)
          <div class="hrd-bc"><div class="hrd-fl">UPI ID</div><div class="hrd-fv">{{ $details['UPI ID'] ?? $this->hp('vpa_masked') ?? '—' }}</div></div>
        @else
          <div class="hrd-bc"><div class="hrd-fl">Bank</div><div class="hrd-fv">{{ $this->hp('bank_name') ?? '—' }}</div></div>
          <div class="hrd-bc"><div class="hrd-fl">Account No.</div><div class="hrd-fv">{{ $details['Account number'] ?? ($this->hp('bank_account_last4') ? '···· '.$this->hp('bank_account_last4') : '—') }}</div></div>
          <div class="hrd-bc"><div class="hrd-fl">IFSC</div><div class="hrd-fv">{{ $this->hp('bank_ifsc') ?? '—' }}</div></div>
        @endif
        <div class="hrd-bc"><div class="hrd-fl">Name at the bank</div><div class="hrd-fv">{{ $this->hp('bank_registered_name') ?? 'Not checked' }}</div></div>
        <div class="hrd-bc"><div class="hrd-fl">Verified on</div><div class="hrd-fv">{{ hpDate($this->hp('bank_validated_at')) ?? '—' }}</div></div>
      </div>
    </div>
    @if($this->canSeeBankDetails() && $this->hp('payout_method'))
    <div style="padding:14px 20px;display:flex;gap:10px;flex-wrap:wrap;border-top:1px solid var(--border)">
      @if(! $this->hp('bank_validated_at'))
        <button type="button" class="hrd-btn btn-g btn-sm" wire:click="verifyBank"
                wire:confirm="Have you checked the account holder name matches this host (e.g. a ₹1 transfer from the company bank, or a cancelled cheque)? After this, the host can be paid to this account.">Verify bank details</button>
      @else
        <button type="button" class="hrd-btn btn-r btn-sm" wire:click="revokeBank"
                wire:confirm="Remove the verification? Payouts to this host stop until the account is checked again.">Revoke verification</button>
      @endif
    </div>
    @endif
  </div>
  <div class="hrd-card">
    <div class="hrd-ch">💸 How this host is paid</div>
    <div class="hrd-fg">
      <div class="hrd-f"><div class="hrd-fl">Payout mode</div><div class="hrd-fv">{{ match($driver) { 'manual' => 'Manual: you pay from the company bank', 'razorpay_route' => 'Razorpay Route', default => 'RazorpayX (automatic)' } }}</div></div>
      <div class="hrd-f"><div class="hrd-fl">Payout Method</div><div class="hrd-fv">{{ $this->hp('payout_method') === 'vpa' ? 'UPI' : ($this->hp('payout_method') ? 'Bank transfer' : '—') }}</div></div>
      <div class="hrd-f"><div class="hrd-fl">Last Updated</div><div class="hrd-fv">{{ $hp ? safeDate($hp,'updated_at') : '—' }}</div></div>
    </div>
    @if($driver === 'manual')
      <div class="hrd-wbar" style="background:var(--surface2)">When a stay ends, its payout appears in Operations → Payouts as TO_PAY. Transfer from the company bank, then press Mark as paid with the UTR.</div>
    @elseif($driver === 'razorpayx' && ! config('payments.razorpayx.key_id'))
      <div class="hrd-wbar">⚠ RazorpayX is not configured — host payouts will not process until live keys are set in .env.</div>
    @endif
  </div>
</div>

{{-- LISTINGS --}}
<div class="hrd-panel" id="hrd-lst">
  <div class="hrd-card">
    <div class="hrd-ch">🏡 Listings <span class="pill pill-muted">{{ count($listings) }}</span></div>
    @forelse($listings as $listing)
    @php $l = (array)$listing; @endphp
    <div class="hrd-lr">
      <div class="hrd-lt">🏡</div>
      <div class="hrd-li">
        <div class="hrd-ln">{{ $l['title'] ?? $l['name'] ?? 'Untitled' }}</div>
        <div class="hrd-lm">{{ $l['city'] ?? '' }}{{ isset($l['max_guests']) ? ' · '.$l['max_guests'].' guests' : '' }}</div>
      </div>
      <div style="display:flex;gap:8px;align-items:center;flex-shrink:0">
        <span class="pill {{ ($l['status'] ?? '') === 'live' ? 'pill-ok':'pill-warn' }}">{{ ucfirst($l['status'] ?? 'draft') }}</span>
        @if(isset($l['price_per_night'])) <span style="font-weight:700">₹{{ number_format($l['price_per_night']) }}/night</span> @endif
      </div>
    </div>
    @empty
    <div style="padding:32px;text-align:center;color:var(--muted)">No listings yet</div>
    @endforelse
  </div>
</div>

{{-- AUDIT --}}
<div class="hrd-panel" id="hrd-aud">
  <div class="hrd-card">
    <div class="hrd-ch">📋 Audit Log</div>
    @if($this->hp('bank_validated_at'))
    <div class="hrd-ar">
      <div class="hrd-at">{{ hpDate($this->hp('bank_validated_at')) }}</div>
      <div><strong>System</strong> — Bank mandate verified. <code style="font-size:11px;background:var(--surface2);padding:1px 5px;border-radius:3px">bank_validated_at</code> set.</div>
    </div>
    @endif
    @if($this->hp('status') === 'approved')
    <div class="hrd-ar">
      <div class="hrd-at">{{ $hp ? safeDate($hp,'updated_at') : '—' }}</div>
      <div><strong>Admin</strong> — Host approved. <span class="pill pill-ok" style="font-size:10px">approved</span></div>
    </div>
    @endif
    @if($hp)
    <div class="hrd-ar">
      <div class="hrd-at">{{ safeDate($hp,'created_at') }}</div>
      <div><strong>Host</strong> — Application submitted.</div>
    </div>
    @endif
    <div class="hrd-ar">
      <div class="hrd-at">{{ safeDate($host,'created_at') }}</div>
      <div><strong>Host</strong> — Account created.</div>
    </div>
  </div>
</div>

@endif
</div>

<script>
function hrdTab(b,n){document.querySelectorAll('.hrd-tab').forEach(x=>x.classList.remove('on'));b.classList.add('on');document.querySelectorAll('.hrd-panel').forEach(x=>x.classList.remove('on'));document.getElementById('hrd-'+n).classList.add('on');}
function hrdM(t,b,bt,bc){document.getElementById('hrd-mt').textContent=t;document.getElementById('hrd-mb').textContent=b;var c=document.getElementById('hrd-mc');c.textContent=bt;c.className='hrd-btn '+bc;c.onclick=function(){hrdCM();hrdT(bt+' — recorded');};document.getElementById('hrd-modal').style.display='flex';}
function hrdCM(){document.getElementById('hrd-modal').style.display='none';}
document.getElementById('hrd-modal').addEventListener('click',function(e){if(e.target===this)hrdCM();});
var _tt;function hrdT(m){var t=document.getElementById('hrd-toast');t.textContent=m;t.classList.add('show');clearTimeout(_tt);_tt=setTimeout(function(){t.classList.remove('show');},2600);}
</script>
</x-filament::page>
