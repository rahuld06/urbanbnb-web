<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Host;

use App\Enums\VerificationDocumentType;
use App\Http\Controllers\Controller;
use App\Models\VerificationDocument;
use App\Services\Verification\VerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** KYC from the app: what is still needed, and uploading it. */
class VerificationController extends Controller
{
    public function __construct(private readonly VerificationService $verification) {}

    public function index(Request $request): JsonResponse
    {
        $host = $request->user();
        $idType = $host->hostProfile()->value('id_document_type');

        return response()->json([
            'complete' => $this->verification->isComplete($host),
            'missing' => $this->verification->missing($host),
            'contacts_missing' => $host->contactsMissing(),
            'documents' => collect($this->verification->checklist($host))->map(fn (array $item) => [
                'type' => $item['type']->value,
                'side' => $item['side'],
                'label' => $item['type']->label()
                    .($item['sides'] > 1 ? ' ('.VerificationDocumentType::sideLabel($item['side'], $idType).')' : ''),
                'help' => $item['type']->help(),
                'required' => $item['required'],
                'status' => $item['status']?->value,
                'document' => $item['document'] ? [
                    'id' => $item['document']->id,
                    'file_name' => $item['document']->original_name,
                    'size_bytes' => $item['document']->size_bytes,
                    'uploaded_at' => $item['document']->created_at->toIso8601String(),
                    'rejection_reason' => $item['document']->rejection_reason,
                ] : null,
            ])->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $live = (bool) VerificationDocumentType::tryFrom((string) $request->input('type'))?->isLivePhoto();
        $data = $request->validate([
            'type' => ['required', Rule::enum(VerificationDocumentType::class)],
            'side' => ['nullable', Rule::in(['front', 'back'])],
            'document' => ['required', 'file', $live ? 'mimes:jpg,jpeg,png,webp' : 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
        ] + ($live ? VerificationService::liveCaptureRules() : []),
            $live ? VerificationService::liveCaptureMessages() : []);

        $this->verification->submit(
            $request->user(),
            VerificationDocumentType::from($data['type']),
            $request->file('document'),
            $live ? $data : [],
            $data['side'] ?? null,
        );

        return $this->index($request);
    }

    public function destroy(Request $request, VerificationDocument $document): JsonResponse
    {
        abort_unless($document->user_id === $request->user()->id, 403);

        $this->verification->deletePending($document);

        return $this->index($request);
    }
}
