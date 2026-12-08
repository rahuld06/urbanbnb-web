<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Host;

use App\Enums\VerificationDocumentType;
use App\Http\Controllers\Controller;
use App\Models\VerificationDocument;
use App\Services\Verification\VerificationService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class VerificationController extends Controller
{
    public function __construct(private readonly VerificationService $verification) {}

    public function show(Request $request): View
    {
        $host = $request->user();

        return view('host.verification', [
            'items' => $this->verification->checklist($host),
            'complete' => $this->verification->isComplete($host),
            'profile' => $host->hostProfile,
            'legalMissing' => $host->hostProfile?->legalDetailsMissing() ?? [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $live = (bool) VerificationDocumentType::tryFrom((string) $request->input('type'))?->isLivePhoto();
        $data = $request->validate([
            'type' => ['required', Rule::enum(VerificationDocumentType::class)],
            'side' => ['nullable', Rule::in(['front', 'back'])],
            'document' => ['required', 'file', $live ? 'mimes:jpg,jpeg,png,webp' : 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
        ] + ($live ? VerificationService::liveCaptureRules() : []),
            $live ? VerificationService::liveCaptureMessages() : [], ['document' => 'file']);

        $this->verification->submit(
            $request->user(),
            VerificationDocumentType::from($data['type']),
            $request->file('document'),
            $live ? $data : [],
            $data['side'] ?? null,
        );

        return back()->with('status', 'Uploaded. Our team checks documents within a day.');
    }

    public function destroy(Request $request, VerificationDocument $document): RedirectResponse
    {
        abort_unless($document->user_id === $request->user()->id, 403);

        $this->verification->deletePending($document);

        return back()->with('status', 'Removed.');
    }
}
