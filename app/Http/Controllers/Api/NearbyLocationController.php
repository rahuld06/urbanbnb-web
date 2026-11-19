<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class NearbyLocationController extends Controller
{
    public function __invoke(Request $request)
    {
        $request->validate([
            'lat' => 'required|numeric|between:-90,90',
            'lng' => 'required|numeric|between:-180,180',
        ]);

        $response = Http::withHeaders(['User-Agent' => 'UrbanBnB/1.0 (urbanbnb.in)'])
            ->get('https://nominatim.openstreetmap.org/reverse', [
                'lat'    => $request->lat,
                'lon'    => $request->lng,
                'format' => 'json',
                'zoom'   => 10,
            ]);

        if ($response->failed()) {
            return response()->json(['error' => 'Geocoding failed'], 502);
        }

        $addr = $response->json('address', []);

        $label = $addr['city']
            ?? $addr['town']
            ?? $addr['village']
            ?? $addr['county']
            ?? $addr['state_district']
            ?? $addr['state']
            ?? 'Nearby';

        return response()->json(['label' => $label]);
    }
}
