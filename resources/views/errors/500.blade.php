{{-- Stands alone: whatever broke the page could also break the normal layout. --}}
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Something went wrong</title>
    <style>
        body { font-family:system-ui,sans-serif; display:grid; place-items:center; min-height:100vh; margin:0; padding:24px; box-sizing:border-box; text-align:center; color:#1A1A1A; }
        h1 { font-size:20px; } p { color:#6A6A6A; } code { overflow-wrap:anywhere; }
        a { display:inline-block; margin-top:12px; padding:12px 22px; border-radius:999px; background:#16C047; color:#04280F; font-weight:700; text-decoration:none; }
    </style>
</head>
<body>
    <div>
        <h1>Something went wrong on our side</h1>
        <p>Please try again in a minute. If it keeps happening, send our help centre this code:</p>
        @if ($id = \Illuminate\Support\Facades\Context::get('request_id'))
            <p><code>{{ $id }}</code></p>
        @endif
        <a href="/">Back to the home page</a>
    </div>
</body>
</html>
