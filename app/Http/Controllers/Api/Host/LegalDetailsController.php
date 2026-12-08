<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Host;

use App\Http\Controllers\Controller;
use App\Services\Host\HostLegalDetails;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The host's tax and legal details (PAN, legal name, address, photo ID, agreement). */
class LegalDetailsController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(HostLegalDetails::present($request->user()->hostProfile()->firstOrFail()));
    }

    public function update(Request $request, HostLegalDetails $details): JsonResponse
    {
        return response()->json($details->save(
            $request->user()->hostProfile()->firstOrFail(),
            $request->all(),
            $request->ip(),
        ));
    }
}
