<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Admin;

use App\Enums\HostStatus;
use App\Enums\VerificationStatus;
use App\Http\Controllers\Controller;
use App\Models\HostProfile;
use App\Models\VerificationDocument;
use App\Notifications\HostApplicationReviewed;
use App\Services\Verification\VerificationService;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Where the links in admin emails land: one host or one ID, with approve and
 * reject buttons. Every route needs an admin sign-in, opening a link changes
 * nothing, and the same rules apply as in the admin panel.
 */
final class QuickActionController extends Controller
{
    public function __construct(private readonly VerificationService $verification) {}

    public function kyc(int $document): View|RedirectResponse
    {
        $doc = VerificationDocument::query()->with(['user', 'reviewer'])->find($document);
        if ($doc === null) {
            return redirect('/admin/verification-documents')->with('status', 'That file was replaced by a newer upload.');
        }

        return view('admin-quick.kyc', ['doc' => $doc, 'canDecide' => $this->mayModerate()]);
    }

    public function decideKyc(Request $request, VerificationDocument $document): RedirectResponse
    {
        $data = $this->decision($request);
        if ($document->status !== VerificationStatus::Pending) {
            return back()->with('status', 'Already decided. Nothing was changed.');
        }

        $data['decision'] === 'approve'
            ? $this->verification->approve($document, $request->user())
            : $this->verification->reject($document, $request->user(), $data['reason']);

        return back()->with('status', $data['decision'] === 'approve' ? 'Approved.' : 'Rejected. They have been told why.');
    }

    public function host(HostProfile $profile): View
    {
        return view('admin-quick.host', [
            'profile' => $profile->load(['user.verificationDocuments']),
            'complete' => $this->verification->isComplete($profile->user),
            'missing' => $this->verification->missing($profile->user),
            'canDecide' => $this->mayModerate(),
        ]);
    }

    public function decideHost(Request $request, HostProfile $profile): RedirectResponse
    {
        $data = $this->decision($request);
        if ($profile->status !== HostStatus::PendingReview) {
            return back()->with('status', 'Already decided. Nothing was changed.');
        }

        $approve = $data['decision'] === 'approve';
        if ($approve && ! $this->verification->isComplete($profile->user)) {
            return back()->withErrors(['decision' => 'Still needed: '.implode(', ', $this->verification->missing($profile->user)).'.']);
        }

        // The same steps as the Approve and Reject buttons on Host applications.
        $profile->forceFill([
            'status' => $approve ? HostStatus::Approved : HostStatus::Rejected,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            'rejection_reason' => $approve ? null : $data['reason'],
        ])->save();
        $profile->user->notify(new HostApplicationReviewed(approved: $approve, reason: $approve ? null : $data['reason']));
        Audit::record($approve ? 'host.approved' : 'host.rejected', $profile->user, reason: $approve ? null : $data['reason']);

        return back()->with('status', $approve ? 'Host approved. They have been told.' : 'Host rejected. They have been told why.');
    }

    private function mayModerate(): bool
    {
        return (bool) request()->user()?->canModerate();
    }

    /** @return array{decision: string, reason: ?string} */
    private function decision(Request $request): array
    {
        abort_unless($this->mayModerate(), 403);

        return $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'reason' => ['nullable', 'required_if:decision,reject', 'string', 'min:10', 'max:450'],
        ], ['reason.required_if' => 'Write why, so they know what to fix.']) + ['reason' => null];
    }
}
