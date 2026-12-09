<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Nexora Monitor</title>
    <style>
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; background: #0f172a; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color: #f8fafc; padding: 16px; box-sizing: border-box; }
        form { width: 100%; max-width: 340px; background: #111c33; border: 1px solid rgba(255,255,255,.08); border-radius: 16px; padding: 28px; }
        h1 { margin: 0 0 4px; font-size: 1.3rem; }
        p { margin: 0 0 18px; color: #94a3b8; font-size: .9rem; }
        input { width: 100%; box-sizing: border-box; padding: 12px; border-radius: 10px; border: 1px solid #334155; background: #0f172a; color: #f8fafc; font-size: 1rem; }
        button { width: 100%; margin-top: 12px; padding: 12px; border: 0; border-radius: 10px; background: #3b82f6; color: #fff; font-weight: 700; font-size: 1rem; cursor: pointer; }
        .err { color: #fca5a5; font-size: .85rem; margin-top: 8px; }
    </style>
</head>
<body>
    <form method="POST" action="{{ route('nexora-monitor.login') }}">
        @csrf
        <h1>Nexora Monitor</h1>
        <p>All institutes. Monitor password (not a user login).</p>
        <input type="password" name="password" autocomplete="current-password" autofocus required placeholder="Monitor password">
        @error('password')
            <div class="err">{{ $message }}</div>
        @enderror
        @if (session('throttled'))
            <div class="err">{{ session('throttled') }}</div>
        @endif
        <button type="submit">Open</button>
    </form>
</body>
</html>
