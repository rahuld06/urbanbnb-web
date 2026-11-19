<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AmenitySuggestionsController extends Controller
{
    public function __invoke(Request $request)
    {
        $q = $request->string('q')->trim();
        if (strlen($q) < 2) return response()->json([]);

        // Pull distinct custom amenities already saved in DB
        $results = DB::table('listings')
            ->whereNotNull('custom_amenities')
            ->pluck('custom_amenities')
            ->flatMap(fn($v) => is_array($v) ? $v : json_decode($v, true) ?? [])
            ->unique()
            ->filter(fn($s) => str_contains(strtolower($s), strtolower($q)))
            ->values()
            ->take(8);

        return response()->json($results);
    }
}
