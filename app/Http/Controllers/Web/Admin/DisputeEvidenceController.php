<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\Dispute;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DisputeEvidenceController extends Controller
{
    /** Streams one evidence file to an admin. Never exposes the storage path. */
    public function show(Request $request, Dispute $dispute, string $file): StreamedResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        // The file must be one this dispute actually listed.
        $path = collect($dispute->evidence ?? [])
            ->first(fn (string $stored) => basename($stored) === $file);

        abort_if($path === null || ! Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path);
    }
}
