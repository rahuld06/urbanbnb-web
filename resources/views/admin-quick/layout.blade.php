<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title>{{ $title }} · UrbanBNB admin</title>
<link rel="icon" type="image/png" href="{{ asset('urbanbnb-icon-32.png') }}">
<style>
    :root { color-scheme: light; } * { box-sizing: border-box; }
    body { margin: 0; background: #F4F6F4; color: #1a1a1a; font: 16px/1.5 system-ui, sans-serif; }
    main { max-width: 640px; margin: 0 auto; padding: 20px 16px 48px; }
    .card { background: #fff; border: 1px solid #DDE3DE; border-radius: 12px; padding: 18px; margin-top: 14px; }
    h1 { font-size: 22px; margin: 14px 0 0; } dt { color: #5d6a61; font-size: 13px; } dd { margin: 0 0 10px; font-weight: 600; overflow-wrap: anywhere; }
    dl { margin: 0; } .row { display: flex; gap: 10px; flex-wrap: wrap; }
    button, .btn { min-height: 46px; padding: 10px 18px; border-radius: 10px; border: 1px solid #B9C4BC; background: #fff; color: #1a1a1a;
        font: 600 16px system-ui; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; }
    .ok { background: #0B6B28; border-color: #0B6B28; color: #fff; } .no { color: #B3261E; border-color: #B3261E; }
    button[disabled] { opacity: .5; cursor: not-allowed; }
    textarea { width: 100%; min-height: 84px; padding: 10px; border: 1px solid #B9C4BC; border-radius: 10px; font: inherit; margin: 6px 0 10px; }
    .note { padding: 10px 14px; border-radius: 10px; background: #E3F3E8; margin-top: 14px; } .bad { background: #FBE9E7; }
    a { color: #0B6B28; }
</style>
</head>
<body><main>
    <a href="{{ url('/admin') }}">← Admin panel</a>
    <h1>{{ $title }}</h1>
    @if (session('status'))<p class="note" role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<p class="note bad" role="alert">{{ $errors->first() }}</p>@endif
    @yield('content')
</main></body>
</html>
