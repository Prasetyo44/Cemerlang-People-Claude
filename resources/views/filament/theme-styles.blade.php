{{-- Gaya tambahan panel. Ditulis langsung (tanpa proses build) supaya cukup "php artisan serve" untuk menjalankan aplikasi. --}}
<style>
    :root {
        --cp-brand: #8a1538;
        --cp-brand-dark: #5c0d25;
        --cp-gold: #f6c453;
    }

    /* Logo */
    .cp-brand { display: flex; align-items: center; gap: .625rem; }
    .cp-brand-mark { width: 2.1rem; height: 2.1rem; flex-shrink: 0; filter: drop-shadow(0 2px 4px rgb(138 21 56 / .25)); }
    .cp-brand-text { font-size: 1.125rem; font-weight: 700; letter-spacing: -.02em; line-height: 1; color: var(--gray-950); }
    .cp-brand-accent { color: var(--cp-brand); margin-left: .25rem; }
    .dark .cp-brand-text { color: #fff; }
    .dark .cp-brand-accent { color: #f08aa8; }

    /* Menu samping: item aktif lebih jelas */
    .fi-sidebar-item.fi-active > .fi-sidebar-item-btn { background: color-mix(in oklab, var(--cp-brand) 10%, transparent); box-shadow: inset 3px 0 0 var(--cp-brand); }
    .fi-sidebar-item.fi-active .fi-sidebar-item-label { font-weight: 600; }
    .fi-sidebar-group-label { text-transform: uppercase; letter-spacing: .06em; font-size: .7rem; }

    /* Kartu & tabel: sudut lebih lembut, bayangan halus */
    .fi-section, .fi-ta-ctn, .fi-wi-stats-overview-stat { border-radius: 1rem; }
    .fi-wi-stats-overview-stat { transition: box-shadow .15s ease, transform .15s ease; }
    a.fi-wi-stats-overview-stat:hover { box-shadow: 0 8px 24px -12px rgb(15 23 42 / .35); transform: translateY(-1px); }
    .fi-wi-stats-overview-stat-value { letter-spacing: -.02em; }

    /* HP: kartu ringkasan dua kolom yang lebih ringkas */
    @media (max-width: 639px) {
        .fi-wi-stats-overview-stat { padding: .875rem; }
        .fi-wi-stats-overview-stat-value { font-size: 1.375rem; line-height: 1.75rem; }
        .fi-wi-stats-overview-stat-label, .fi-wi-stats-overview-stat-description { font-size: .75rem; }
    }

    /* Halaman login dua kolom: panel merek di kiri, form di kanan */
    .fi-simple-layout:has(.cp-login-hero) { background: radial-gradient(1200px 600px at 100% 0%, color-mix(in oklab, var(--cp-brand) 7%, transparent), transparent), var(--gray-50); }
    .dark .fi-simple-layout:has(.cp-login-hero) { background: var(--gray-950); }
    .cp-login-hero { display: none; }
    @media (min-width: 1024px) {
        .fi-simple-layout:has(.cp-login-hero) { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); min-height: 100dvh; }
        .fi-simple-layout:has(.cp-login-hero) .fi-simple-main-ctn { grid-column: 2; grid-row: 1; }
        .cp-login-hero { display: flex; grid-column: 1; grid-row: 1; margin: 1rem; border-radius: 1.75rem; color: #fff; overflow: hidden; position: relative;
            background: radial-gradient(600px 400px at 85% 15%, rgb(246 196 83 / .22), transparent 60%), linear-gradient(150deg, #a51d47 0%, var(--cp-brand) 45%, var(--cp-brand-dark) 100%); }
        .cp-login-hero::after { content: ''; position: absolute; inset: auto -120px -160px auto; width: 420px; height: 420px; border-radius: 9999px; border: 60px solid rgb(255 255 255 / .06); }
        .cp-login-hero-inner { position: relative; z-index: 1; display: flex; flex-direction: column; justify-content: space-between; gap: 3rem; padding: 3rem; width: 100%; }
        .cp-login-hero-brand { display: flex; align-items: center; gap: .75rem; font-weight: 700; font-size: 1.25rem; }
        .cp-login-hero-mark { width: 2.75rem; height: 2.75rem; border-radius: .8rem; box-shadow: 0 0 0 2px rgb(255 255 255 / .25); }
        .cp-login-hero-title { font-size: 2.25rem; line-height: 1.15; font-weight: 700; letter-spacing: -.025em; max-width: 28rem; }
        .cp-login-hero-list { margin-top: 2rem; display: grid; gap: 1rem; max-width: 30rem; }
        .cp-login-hero-list li { display: flex; gap: .875rem; align-items: flex-start; color: rgb(255 255 255 / .9); }
        .cp-login-hero-list .fi-icon { width: 1.5rem; height: 1.5rem; flex-shrink: 0; padding: .3rem; box-sizing: content-box; border-radius: .6rem; background: rgb(255 255 255 / .12); color: var(--cp-gold); }
        .cp-login-hero-foot { font-size: .875rem; color: rgb(255 255 255 / .7); }
    }
    .fi-simple-layout:has(.cp-login-hero) .fi-simple-main { border-radius: 1.25rem; box-shadow: 0 24px 48px -24px rgb(15 23 42 / .25); }

    /* Halaman absen jaga petugas security */
    .cp-guard-info { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; font-size: .875rem; }
    .cp-span-2 { grid-column: span 2; }
    .cp-muted { color: var(--gray-500); font-size: .875rem; }
    .cp-strong { font-weight: 500; }
    .cp-guard-actions { margin-top: 1.5rem; }
    .cp-full { width: 100%; justify-content: center; padding-block: .875rem; }
    .cp-error { margin-top: .75rem; font-size: .875rem; color: var(--danger-600); }
    .cp-danger { color: var(--danger-600); }
    .cp-hint { margin-top: .75rem; font-size: .75rem; color: var(--gray-500); }
    .cp-guard-row { display: flex; align-items: center; justify-content: space-between; gap: .75rem; padding-block: .75rem; }
    .cp-guard-row + .cp-guard-row { border-top: 1px solid var(--gray-100); }
    .dark .cp-guard-row + .cp-guard-row { border-top-color: rgb(255 255 255 / .1); }
</style>
