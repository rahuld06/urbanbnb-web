<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * Web app manifests for the guest and host Android apps, and the Digital
 * Asset Links file that lets those apps open this site without an address bar.
 *
 * Served by Laravel rather than as static files, so nothing depends on the
 * web server knowing the .webmanifest or .json types.
 */
class AppManifestController extends Controller
{
    public function manifest(string $app): JsonResponse
    {
        $c = config("apps.{$app}");
        abort_if($c === null, 404);

        return response()->json([
            'id' => $c['start_url'],
            'name' => $c['name'],
            'short_name' => $c['short_name'],
            'description' => $c['description'],
            'start_url' => $c['start_url'],
            'scope' => '/',
            'display' => 'standalone',
            'orientation' => 'portrait',
            'background_color' => '#FFFFFF',
            'theme_color' => '#16C047',
            'lang' => 'en-IN',
            'categories' => ['travel', 'lifestyle'],
            'icons' => [
                ['src' => asset('app-icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => asset('app-icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => asset('app-icon-maskable-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json'], JSON_UNESCAPED_SLASHES);
    }

    public function assetLinks(): JsonResponse
    {
        $statements = [];

        foreach (['guest', 'host'] as $app) {
            $fingerprints = array_values(array_filter(array_map('trim', explode(',', (string) config("apps.{$app}.sha256")))));

            if ($fingerprints === []) {
                continue;
            }

            $statements[] = [
                'relation' => ['delegate_permission/common.handle_all_urls'],
                'target' => [
                    'namespace' => 'android_app',
                    'package_name' => config("apps.{$app}.package"),
                    'sha256_cert_fingerprints' => $fingerprints,
                ],
            ];
        }

        return response()->json($statements, 200, [], JSON_UNESCAPED_SLASHES);
    }
}
