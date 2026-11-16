<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $settings['title'] }} · {{ $company }}</title>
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
        .wrap { max-width: 760px; margin: 0 auto; padding: 32px 16px 64px; }
        .brand { display: flex; align-items: center; gap: 10px; font-weight: 500; font-size: 1.05rem; }
        .brand-mark { width: 36px; height: 36px; border-radius: 10px; background: var(--brand); color: #fff; display: grid; place-items: center; font-weight: 600; }
        h1 { font-weight: 400; font-size: clamp(1.9rem, 1.4rem + 2vw, 2.7rem); letter-spacing: -.035em; line-height: 1.1; margin: 28px 0 10px; }
        .intro { color: var(--muted); font-size: 1.05rem; line-height: 1.55; margin: 0 0 24px; white-space: pre-line; }
        .card { background: var(--card); border-radius: 28px; padding: 28px; box-shadow: 0 1px 2px rgb(36 34 31 / .04), 0 18px 40px -24px rgb(36 34 31 / .3); }
        .section-title { font-size: .8rem; text-transform: uppercase; letter-spacing: .08em; color: var(--muted); margin: 8px 0 14px; }
        .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px 18px; }
        .full { grid-column: 1 / -1; }
        label { display: block; font-weight: 500; font-size: .95rem; margin-bottom: 6px; }
        label .req { color: var(--brand); }
        label .opt { color: var(--muted); font-weight: 400; }
        input, textarea { width: 100%; font: inherit; color: inherit; border: 1px solid var(--line); background: #fff; border-radius: 14px; padding: 12px 14px; transition: border-color .2s, box-shadow .2s; }
        textarea { min-height: 110px; resize: vertical; }
        input:focus, textarea:focus { outline: none; border-color: var(--ink); box-shadow: 0 0 0 4px rgb(242 194 48 / .35); }
        .error { color: var(--danger); font-size: .88rem; margin-top: 6px; }
        .alert { border-radius: 18px; padding: 14px 18px; margin-bottom: 18px; }
        .alert-danger { background: #f8dcd6; color: var(--danger); }
        .divider { height: 1px; background: var(--line); margin: 24px 0; }
        button { font: inherit; font-weight: 500; border: 0; border-radius: 9999px; background: var(--ink); color: #fff; padding: 14px 28px; cursor: pointer; transition: transform .15s, box-shadow .2s; box-shadow: 0 10px 22px -12px rgb(36 34 31 / .7); }
        button:hover { transform: translateY(-1px); }
        .actions { display: flex; flex-wrap: wrap; gap: 14px; align-items: center; justify-content: space-between; margin-top: 24px; }
        .privacy { color: var(--muted); font-size: .85rem; max-width: 360px; }
        .success { text-align: center; padding: 40px 28px; }
        .success .check { width: 64px; height: 64px; border-radius: 9999px; background: var(--gold); display: grid; place-items: center; margin: 0 auto 16px; font-size: 32px; }
        .code { display: inline-block; font-size: 1.6rem; letter-spacing: .04em; font-weight: 500; background: var(--gold-soft); border-radius: 14px; padding: 8px 18px; margin: 12px 0; }
        .hp { position: absolute; left: -9999px; width: 1px; height: 1px; overflow: hidden; }
        footer { text-align: center; color: var(--muted); font-size: .85rem; margin-top: 28px; }
        @media (max-width: 600px) { .grid { grid-template-columns: 1fr; } .card { padding: 22px 18px; border-radius: 22px; } }
    </style>
</head>
<body>
<main class="wrap">
    <div class="brand"><span class="brand-mark">C</span>{{ $company }}</div>

    @if (session('guest_visit_code'))
        <div class="card success" style="margin-top: 28px">
            <div class="check">✓</div>
            <h1 style="margin-top: 0">Data kunjungan terkirim</h1>
            @if (session('guest_visit_code') !== 'TERKIRIM')
                <div>Nomor kunjungan Anda</div>
                <div class="code">{{ session('guest_visit_code') }}</div>
            @endif
            <p class="intro" style="margin: 8px auto 20px; max-width: 520px">{{ $settings['success_message'] }}</p>
            <a href="{{ route('guest-visit.form') }}" style="color: var(--ink)">Isi kunjungan lain</a>
        </div>
    @elseif (! $settings['is_open'])
        <h1>{{ $settings['title'] }}</h1>
        <div class="card"><p class="intro" style="margin: 0">Form kunjungan sedang ditutup. Silakan hubungi {{ $company }} secara langsung.</p></div>
    @else
        <h1>{{ $settings['title'] }}</h1>
        @if (filled($settings['intro']))
            <p class="intro">{{ $settings['intro'] }}</p>
        @endif

        <form class="card" method="POST" action="{{ route('guest-visit.submit') }}" novalidate>
            @csrf
            @error('form')
                <div class="alert alert-danger">{{ $message }}</div>
            @enderror

            <div class="hp" aria-hidden="true"><label for="website">Website</label><input id="website" name="website" tabindex="-1" autocomplete="off"></div>

            <div class="section-title">Data tamu</div>
            <div class="grid">
                <div>
                    <label for="visitor_name">Nama lengkap <span class="req">*</span></label>
                    <input id="visitor_name" name="visitor_name" value="{{ old('visitor_name') }}" required maxlength="120" autocomplete="name">
                    @error('visitor_name')<div class="error">{{ $message }}</div>@enderror
                </div>
                <div>
                    <label for="company_name">Nama perusahaan <span class="req">*</span></label>
                    <input id="company_name" name="company_name" value="{{ old('company_name') }}" required maxlength="150" autocomplete="organization">
                    @error('company_name')<div class="error">{{ $message }}</div>@enderror
                </div>
                <div>
                    <label for="phone">No. HP / WhatsApp <span class="req">*</span></label>
                    <input id="phone" name="phone" type="tel" value="{{ old('phone') }}" required maxlength="20" autocomplete="tel" placeholder="0812 3456 7890">
                    @error('phone')<div class="error">{{ $message }}</div>@enderror
                </div>
                @if ($settings['ask_email'])
                    <div>
                        <label for="email">Email <span class="opt">(boleh kosong)</span></label>
                        <input id="email" name="email" type="email" value="{{ old('email') }}" maxlength="150" autocomplete="email">
                        @error('email')<div class="error">{{ $message }}</div>@enderror
                    </div>
                @endif
                <div>
                    <label for="visitor_count">Jumlah orang <span class="req">*</span></label>
                    <input id="visitor_count" name="visitor_count" type="number" min="1" max="50" value="{{ old('visitor_count', 1) }}" required>
                    @error('visitor_count')<div class="error">{{ $message }}</div>@enderror
                </div>
                @if ($settings['ask_vehicle'])
                    <div>
                        <label for="vehicle_plate">Plat kendaraan <span class="opt">(boleh kosong)</span></label>
                        <input id="vehicle_plate" name="vehicle_plate" value="{{ old('vehicle_plate') }}" maxlength="20" placeholder="B 1234 XYZ">
                        @error('vehicle_plate')<div class="error">{{ $message }}</div>@enderror
                    </div>
                @endif
            </div>

            <div class="divider"></div>
            <div class="section-title">Rencana kunjungan</div>
            <div class="grid">
                <div class="full">
                    <label for="host_name">Ingin bertemu dengan <span class="req">*</span></label>
                    <input id="host_name" name="host_name" value="{{ old('host_name') }}" required maxlength="150" placeholder="Nama orang atau bagian, misalnya Purchasing">
                    @error('host_name')<div class="error">{{ $message }}</div>@enderror
                </div>
                <div>
                    <label for="visit_date">Tanggal kunjungan <span class="req">*</span></label>
                    <input id="visit_date" name="visit_date" type="date" value="{{ old('visit_date', now()->toDateString()) }}" min="{{ now()->toDateString() }}" max="{{ $maxDate }}" required>
                    @error('visit_date')<div class="error">{{ $message }}</div>@enderror
                </div>
                <div>
                    <label for="visit_time">Jam kunjungan <span class="req">*</span></label>
                    <input id="visit_time" name="visit_time" type="time" value="{{ old('visit_time', '10:00') }}" required>
                    @error('visit_time')<div class="error">{{ $message }}</div>@enderror
                </div>
                <div class="full">
                    <label for="purpose">Keperluan <span class="req">*</span></label>
                    <textarea id="purpose" name="purpose" required maxlength="2000" placeholder="Contoh: presentasi produk, pengambilan sampel, meeting penawaran">{{ old('purpose') }}</textarea>
                    @error('purpose')<div class="error">{{ $message }}</div>@enderror
                </div>
            </div>

            <div class="actions">
                <p class="privacy">Data Anda hanya dipakai untuk keperluan kunjungan ini dan hanya dilihat tim HRD dan IT {{ $company }}.</p>
                <button type="submit">Kirim data kunjungan</button>
            </div>
        </form>
    @endif

    <footer>{{ $company }} · {{ config('app.brand_name') }}</footer>
</main>
</body>
</html>
