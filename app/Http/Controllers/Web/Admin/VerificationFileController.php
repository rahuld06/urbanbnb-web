<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\VerificationDocument;
use App\Services\Verification\VerificationService;
use Illuminate\Http\Request;

class VerificationFileController extends Controller
{
    /** KYC files are private: admins stream them, nobody else sees them. */
    public function show(Request $request, VerificationDocument $document, VerificationService $verification)
    {
        abort_unless($request->user()->isAdmin(), 403);

        return $verification->fileResponse($document);
    }
}
