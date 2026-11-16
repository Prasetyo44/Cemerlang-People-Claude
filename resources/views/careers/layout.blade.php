<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · {{ $company }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=outfit:300,400,500,600&display=swap" rel="stylesheet">
    <style>
        :root {
            --ink: #24221f; --muted: #6f695f; --cream: #f7f3ea; --card: #fffdf8; --gold: #f2c230; --gold-soft: #fbe7a1;
            --line: rgb(36 34 31 / .1); --danger: #9b2c1e; --ok: #2f6b2a; --brand: #8a1538;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0; min-height: 100vh; font-family: Outfit, system-ui, -apple-system, "Segoe UI", sans-serif; color: var(--ink);
            background: radial-gradient(1200px 600px at 100% 0%, rgb(242 194 48 / .18), transparent 60%), var(--cream);
            -webkit-font-smoothing: antialiased;
        }
        a { color: inherit; }
        .wrap { max-width: 860px; margin: 0 auto; padding: 32px 16px 64px; }
        .brand { display: flex; align-items: center; gap: 10px; font-weight: 500; font-size: 1.05rem; text-decoration: none; }
        .brand-mark { width: 36px; height: 36px; border-radius: 10px; background: var(--brand); color: #fff; display: grid; place-items: center; font-weight: 600; }
        h1 { font-weight: 400; font-size: clamp(1.9rem, 1.4rem + 2vw, 2.7rem); letter-spacing: -.035em; line-height: 1.1; margin: 28px 0 10px; }
        h2 { font-weight: 500; font-size: 1.3rem; letter-spacing: -.02em; margin: 0 0 6px; }
        .intro { color: var(--muted); font-size: 1.05rem; line-height: 1.55; margin: 0 0 24px; white-space: pre-line; }
        .card { background: var(--card); border-radius: 28px; padding: 28px; box-shadow: 0 1px 2px rgb(36 34 31 / .04), 0 18px 40px -24px rgb(36 34 31 / .3); }
        .list { display: grid; gap: 16px; }
        .job { display: block; text-decoration: none; transition: transform .2s, box-shadow .2s; }
        .job:hover { transform: translateY(-2px); box-shadow: 0 1px 2px rgb(36 34 31 / .04), 0 24px 44px -24px rgb(36 34 31 / .4); }
        .meta { display: flex; flex-wrap: wrap; gap: 8px; margin: 10px 0 0; }
        .chip { background: var(--cream); border-radius: 9999px; padding: 4px 12px; font-size: .85rem; color: var(--muted); }
        .chip-gold { background: var(--gold-soft); color: var(--ink); }
        .more { margin-top: 14px; font-weight: 500; }
        .section-title { font-size: .8rem; text-transform: uppercase; letter-spacing: .08em; color: var(--muted); margin: 8px 0 14px; }
        .text { line-height: 1.6; white-space: pre-line; margin: 0 0 18px; }
        .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px 18px; }
        .full { grid-column: 1 / -1; }
        label { display: block; font-weight: 500; font-size: .95rem; margin-bottom: 6px; }
        label .req { color: var(--brand); }
        label .opt { color: var(--muted); font-weight: 400; }
        input, textarea, select { width: 100%; font: inherit; color: inherit; border: 1px solid var(--line); background: #fff; border-radius: 14px; padding: 12px 14px; transition: border-color .2s, box-shadow .2s; }
        input[type=file] { padding: 10px; }
        input[type=checkbox] { width: 20px; height: 20px; flex: none; margin: 2px 0 0; accent-color: var(--ink); }
        .check-row { display: flex; gap: 10px; align-items: flex-start; font-weight: 400; color: var(--muted); }
        textarea { min-height: 110px; resize: vertical; }
        input:focus, textarea:focus, select:focus { outline: none; border-color: var(--ink); box-shadow: 0 0 0 4px rgb(242 194 48 / .35); }
        .hint { color: var(--muted); font-size: .85rem; margin-top: 6px; }
        .error { color: var(--danger); font-size: .88rem; margin-top: 6px; }
        .alert { border-radius: 18px; padding: 14px 18px; margin-bottom: 18px; }
        .alert-danger { background: #f8dcd6; color: var(--danger); }
        .divider { height: 1px; background: var(--line); margin: 24px 0; }
        button { font: inherit; font-weight: 500; border: 0; border-radius: 9999px; background: var(--ink); color: #fff; padding: 14px 28px; cursor: pointer; transition: transform .15s, box-shadow .2s; box-shadow: 0 10px 22px -12px rgb(36 34 31 / .7); }
        button:hover { transform: translateY(-1px); }
        .actions { display: flex; flex-wrap: wrap; gap: 14px; align-items: center; justify-content: space-between; margin-top: 24px; }
        .privacy { color: var(--muted); font-size: .85rem; max-width: 420px; }
        .back { display: inline-block; margin-top: 24px; color: var(--muted); text-decoration: none; }
        .success { text-align: center; padding: 40px 28px; }
        .success .check { width: 64px; height: 64px; border-radius: 9999px; background: var(--gold); display: grid; place-items: center; margin: 0 auto 16px; font-size: 32px; }
        .empty { text-align: center; color: var(--muted); }
        .hp { position: absolute; left: -9999px; width: 1px; height: 1px; overflow: hidden; }
        footer { text-align: center; color: var(--muted); font-size: .85rem; margin-top: 28px; }
        @media (max-width: 600px) { .grid { grid-template-columns: 1fr; } .card { padding: 22px 18px; border-radius: 22px; } }
    </style>
</head>
<body>
<main class="wrap">
    <a class="brand" href="{{ route('careers.index') }}"><span class="brand-mark">C</span>{{ $company }}</a>

    @yield('content')

    <footer>{{ $company }} · {{ config('app.brand_name') }}</footer>
</main>
</body>
</html>
