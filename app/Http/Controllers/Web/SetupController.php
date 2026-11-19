<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * A setup console for servers without shell access.
 *
 * This runs migrations and cache commands over HTTP, which is dangerous enough
 * to deserve three locks:
 *
 *   1. SETUP_TOKEN must be set in .env and at least 32 characters. Absent or
 *      short, every route here 404s as though it does not exist.
 *   2. The token must match, compared with hash_equals so the comparison does
 *      not leak its length by timing.
 *   3. Only a fixed list of commands can run. It is not a shell.
 *
 * Delete SETUP_TOKEN from .env the moment the site is up. The routes vanish
 * with it.
 */
class SetupController extends Controller
{
    /** The only commands this endpoint will ever run. */
    private const ALLOWED = [
        'migrate' => ['migrate', ['--force' => true]],
        'migrate-status' => ['migrate:status', []],
        'storage-link' => ['storage:link', []],
        'seed-pages' => ['db:seed', ['--class' => 'PageSeeder', '--force' => true]],
        'optimize' => ['optimize:clear', []],
        'cache' => ['config:cache', []],
        'health' => ['health:check', []],
    ];

    public function __invoke(Request $request, string $token, string $task = 'status'): Response
    {
        $expected = (string) config('site.setup_token');

        // No token configured, or a weak one: this endpoint does not exist.
        abort_if($expected === '' || strlen($expected) < 32, 404);
        abort_unless(hash_equals($expected, $token), 404);

        Log::warning('Setup console used', ['task' => $task, 'ip' => $request->ip()]);

        if ($task === 'status') {
            return response($this->status(), 200, ['Content-Type' => 'text/plain; charset=utf-8']);
        }

        abort_unless(array_key_exists($task, self::ALLOWED), 404);

        [$command, $options] = self::ALLOWED[$task];

        try {
            Artisan::call($command, $options);
            $output = Artisan::output();
        } catch (\Throwable $e) {
            $output = 'FAILED: '.$e->getMessage();
        }

        return response(
            "task: {$task}\ncommand: php artisan {$command}\n\n".$output,
            200,
            ['Content-Type' => 'text/plain; charset=utf-8'],
        );
    }

    /** A plain readout of whether this install is actually ready. */
    private function status(): string
    {
        $lines = ['UrbanBNB setup console', str_repeat('=', 40), ''];

        $check = function (string $label, bool $ok, string $detail = '') use (&$lines) {
            $lines[] = sprintf('%-28s %s %s', $label, $ok ? '[ ok ]' : '[FAIL]', $detail);
        };

        $check('APP_KEY set', config('app.key') !== null && config('app.key') !== '');
        $check('APP_DEBUG off', config('app.debug') === false,
            config('app.debug') ? 'turn this off before anyone visits' : '');
        $check('APP_ENV', config('app.env') === 'production', config('app.env'));
        $check('Site mode', true, config('site.mode'));

        try {
            DB::select('SELECT 1');
            $check('Database reachable', true, config('database.connections.'.config('database.default').'.database'));
        } catch (\Throwable $e) {
            $check('Database reachable', false, $e->getMessage());
        }

        try {
            $ran = DB::table('migrations')->count();
            $files = count(glob(database_path('migrations/*.php')) ?: []);
            $check('Migrations', $ran >= $files, "{$ran} run of {$files} files");
        } catch (\Throwable $e) {
            $check('Migrations', false, 'migrations table missing — run /migrate');
        }

        $check('storage/ writable', is_writable(storage_path()));
        $check('bootstrap/cache writable', is_writable(base_path('bootstrap/cache')));
        $check('public/storage linked', is_link(public_path('storage')) || is_dir(public_path('storage')));
        $check('Mail configured', config('mail.mailers.smtp.host') !== null && config('mail.from.address') !== null);
        $check('Razorpay keys', (string) config('payments.razorpay.key_id') !== '');
        $check('Webhook secret', (string) config('payments.razorpay.webhook_secret') !== '',
            'needed before going live');
        $check('FRONTEND_URL (CORS)', ! empty(config('cors.allowed_origins')));

        $lines[] = '';
        $lines[] = 'Tasks: /migrate  /migrate-status  /storage-link  /seed-pages  /optimize  /cache  /health';
        $lines[] = '';
        $lines[] = 'When the site is up, delete SETUP_TOKEN from .env. These routes disappear with it.';

        return implode("\n", $lines)."\n";
    }
}
