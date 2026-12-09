{{-- Gaya tambahan panel. Ditulis langsung (tanpa proses build) supaya cukup "php artisan serve" untuk menjalankan aplikasi. --}}
<style>
    /*
     * Tema "krem & emas": latar krem hangat, kartu putih gading bersudut besar, aksen kuning emas dan arang.
     * Animasi hanya memakai opacity/transform (ringan untuk HP lama) dan dimatikan bila pengguna memilih "kurangi gerakan".
     */
    :root {
        --cp-brand: #ae2a24;
        --cp-gold: #f2c230;
        --cp-gold-soft: #fbe7a1;
        --cp-ink: #24221f;
        --cp-cream: #f7f3ea;
        --cp-card: rgb(255 253 248 / .86);
        --cp-line: rgb(36 34 31 / .07);
        --cp-shadow: 0 1px 2px rgb(36 34 31 / .04), 0 12px 32px -18px rgb(36 34 31 / .22);
        --cp-ease: cubic-bezier(.22, .9, .3, 1);
        --cp-radius: 1.75rem;
    }

    /* Latar: krem dengan cahaya kuning lembut di pojok, seperti kertas yang terkena matahari */
    .fi-body {
        background:
            radial-gradient(900px 600px at 100% 100%, rgb(242 194 48 / .22), transparent 60%),
            radial-gradient(700px 500px at 0% 0%, rgb(255 255 255 / .9), transparent 60%),
            var(--cp-cream);
        background-attachment: fixed;
        color: var(--cp-ink);
        -webkit-font-smoothing: antialiased;
    }

    /* Logo */
    .cp-brand { display: flex; align-items: center; gap: .625rem; }
    .cp-brand-logo { height: 1.75rem; width: auto; flex-shrink: 0; }
    .cp-brand-hris { display: inline-flex; align-items: center; padding: .2rem .55rem; border-radius: 9999px; background: var(--cp-brand); color: #fff; font-size: .72rem; font-weight: 600; letter-spacing: .08em; line-height: 1.2; }

    /* Bilah atas transparan buram, bilah samping menyatu dengan latar */
    .fi-topbar { background: rgb(247 243 234 / .72); backdrop-filter: saturate(1.4) blur(14px); box-shadow: none; border-bottom: 1px solid var(--cp-line); }
    .fi-topbar > nav, .fi-topbar nav { background: transparent; box-shadow: none; }
    .fi-sidebar { background: transparent; }
    .fi-sidebar-header { background: transparent; box-shadow: none; }
    @media (min-width: 1024px) {
        .fi-sidebar.fi-sidebar-open { background: transparent; border-inline-end: 0; }
        .fi-sidebar-nav { padding-top: 1rem; }
    }

    /* Menu samping: item aktif berupa pil hitam, seperti tab di dasbor modern */
    .fi-sidebar-item-btn { border-radius: 9999px; transition: background-color .2s var(--cp-ease), color .2s var(--cp-ease); }
    .fi-sidebar-item-btn:hover { background: rgb(36 34 31 / .05); }
    .fi-sidebar-item.fi-active > .fi-sidebar-item-btn { background: var(--cp-ink); box-shadow: 0 6px 16px -8px rgb(36 34 31 / .6); }
    .fi-sidebar-item.fi-active > .fi-sidebar-item-btn .fi-sidebar-item-label,
    .fi-sidebar-item.fi-active > .fi-sidebar-item-btn .fi-icon { color: #fff; font-weight: 500; }
    .fi-sidebar-group-label { text-transform: none; letter-spacing: 0; font-size: .78rem; font-weight: 400; color: rgb(36 34 31 / .45); }
    .fi-sidebar-item-label { font-weight: 400; }

    /* Judul halaman besar dan tipis */
    .fi-header-heading { font-size: clamp(1.75rem, 1.2rem + 2vw, 2.75rem); line-height: 1.1; font-weight: 400; letter-spacing: -.035em; color: var(--cp-ink); }
    .fi-header-subheading { color: rgb(36 34 31 / .55); font-weight: 400; }

    /* Kartu: putih gading, sudut besar, bayangan sangat halus */
    .fi-section:not(.fi-section-not-contained), .fi-ta-ctn, .fi-wi-stats-overview-stat, .fi-fo-tabs, .fi-in-tabs {
        background: var(--cp-card);
        border-radius: var(--cp-radius);
        box-shadow: var(--cp-shadow);
        --tw-ring-color: transparent;
        border: 0;
        outline: 0;
    }
    .fi-section:not(.fi-section-not-contained), .fi-ta-ctn { overflow: hidden; }
    .fi-section-not-contained > .fi-section-header .fi-section-header-heading { font-size: 1.05rem; color: rgb(36 34 31 / .7); }
    .fi-section-header-heading, .fi-ta-header-heading { font-weight: 500; letter-spacing: -.01em; }

    /* Kartu ringkasan: angka besar dan tipis */
    .fi-wi-stats-overview-stat { padding: 1.4rem 1.5rem; transition: transform .25s var(--cp-ease), box-shadow .25s var(--cp-ease); }
    a.fi-wi-stats-overview-stat:hover { transform: translateY(-3px); box-shadow: 0 1px 2px rgb(36 34 31 / .05), 0 22px 40px -22px rgb(36 34 31 / .35); }
    .fi-wi-stats-overview-stat-value { font-size: clamp(1.6rem, 1.2rem + 1.4vw, 2.4rem); font-weight: 300; letter-spacing: -.04em; color: var(--cp-ink); }
    .fi-wi-stats-overview-stat-label { color: rgb(36 34 31 / .55); }

    /* Tombol & lencana berbentuk pil */
    .fi-btn { border-radius: 9999px; transition: transform .15s var(--cp-ease), box-shadow .2s var(--cp-ease), background-color .2s; }
    .fi-btn:active { transform: scale(.97); }
    .fi-btn.fi-color-primary { box-shadow: 0 8px 18px -10px rgb(36 34 31 / .7); }
    .fi-btn.fi-color-gray, .fi-btn.fi-outlined { background: rgb(255 255 255 / .75); }
    .fi-badge { border-radius: 9999px; padding-inline: .6rem; font-weight: 500; }
    .fi-badge.fi-color-warning { background: var(--cp-gold-soft); color: #6b4e00; --tw-ring-color: transparent; }
    .fi-icon-btn { border-radius: 9999px; transition: background-color .2s, transform .15s var(--cp-ease); }
    .fi-icon-btn:active { transform: scale(.92); }

    /* Isian formulir */
    .fi-input-wrp { border-radius: 1rem; background: rgb(255 255 255 / .8); transition: box-shadow .2s var(--cp-ease); }

    /* Tab: segmen pil, yang aktif hitam */
    .fi-tabs { background: rgb(255 255 255 / .7); border-radius: 9999px; padding: .3rem; box-shadow: var(--cp-shadow); gap: .15rem; }
    .fi-tabs-item { border-radius: 9999px; transition: background-color .25s var(--cp-ease), color .25s var(--cp-ease); }
    .fi-tabs-item.fi-active { background: var(--cp-ink); }
    .fi-tabs-item.fi-active .fi-tabs-item-label, .fi-tabs-item.fi-active .fi-icon { color: #fff; }

    /* Tabel: baris lega, sorotan kuning saat dipilih */
    .fi-ta-header-cell { font-size: .75rem; font-weight: 400; color: rgb(36 34 31 / .5); background: transparent; }
    .fi-ta-content table thead tr { background: transparent; }
    .fi-ta-row { transition: background-color .2s var(--cp-ease); }
    .fi-ta-row:hover { background: rgb(242 194 48 / .08); }
    .fi-ta-row.fi-selected, .fi-ta-row.fi-selected:hover { background: var(--cp-gold); }
    .fi-ta-row.fi-selected > td:first-child { border-start-start-radius: 1rem; border-end-start-radius: 1rem; }
    .fi-ta-row.fi-selected > td:last-child { border-start-end-radius: 1rem; border-end-end-radius: 1rem; }

    /* Menu tarik-turun, jendela, dan notifikasi */
    .fi-dropdown-panel { border-radius: 1.25rem; box-shadow: 0 24px 48px -20px rgb(36 34 31 / .35); }
    .fi-modal-window { border-radius: var(--cp-radius); }
    .fi-no-notification { border-radius: 1.25rem; }
    .fi-topbar-database-notifications-btn .fi-badge { background: var(--cp-gold); color: var(--cp-ink); }

    /* Sakelar (toggle): saat aktif berwarna arang pekat supaya jelas tidak terlihat seperti mati */
    .fi-toggle.fi-toggle-on { background-color: var(--cp-ink); }
    .fi-toggle.fi-toggle-off { background-color: rgb(36 34 31 / .14); }

    /* Isi halaman memakai lebar penuh, dengan batas baca yang nyaman di layar sangat lebar */
    .fi-main { max-width: 1680px; }

    /* Gerak masuk: kartu muncul berurutan dari bawah, cepat dan halus.
       Memakai "backwards", bukan "both": setelah animasi selesai elemen tidak lagi punya transform,
       sehingga jendela pop-up (modal) di dalam tabel tetap tampil penuh di layar, tidak terpotong. */
    @keyframes cp-rise { from { opacity: 0; transform: translateY(10px) scale(.99); } to { opacity: 1; transform: none; } }
    @keyframes cp-fade { from { opacity: 0; } to { opacity: 1; } }
    .fi-header { animation: cp-fade .35s var(--cp-ease) backwards; }
    .fi-page-content > :not(.fi-sc), .fi-page-content > .fi-sc > *, .fi-wi-widget, .fi-wi-stats-overview-stat { animation: cp-rise .5s var(--cp-ease) backwards; }
    .fi-page-content > .fi-sc > :nth-child(2), .fi-wi-stats-overview-stat:nth-child(2) { animation-delay: .05s; }
    .fi-page-content > .fi-sc > :nth-child(3), .fi-wi-stats-overview-stat:nth-child(3) { animation-delay: .1s; }
    .fi-page-content > .fi-sc > :nth-child(4), .fi-wi-stats-overview-stat:nth-child(4) { animation-delay: .15s; }
    .fi-page-content > .fi-sc > :nth-child(n+5) { animation-delay: .2s; }
    .fi-dropdown-panel { transform-origin: top right; }
    @media (prefers-reduced-motion: reduce) {
        *, *::before, *::after { animation-duration: .01ms !important; animation-delay: 0s !important; transition-duration: .01ms !important; }
    }

    /* HP: kartu ringkasan dua kolom yang lebih ringkas */
    @media (max-width: 639px) {
        :root { --cp-radius: 1.35rem; }
        .fi-wi-stats-overview-stat { padding: 1rem; }
        .fi-wi-stats-overview-stat-value { font-size: 1.5rem; line-height: 1.9rem; }
        .fi-wi-stats-overview-stat-label, .fi-wi-stats-overview-stat-description { font-size: .75rem; }
    }

    /* HP: tabel tampil sebagai kartu ringkas dua kolom (label kecil di atas nilai), kolom kosong disembunyikan */
    @media (max-width: 639px) {
        .fi-ta-header-toolbar > .fi-ta-actions:not(:has(*)) { display: none; }
        .fi-ta-table-stacked-on-mobile > tbody > tr.fi-ta-row { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); column-gap: .75rem; row-gap: .1rem; padding: .85rem 1rem .6rem; }
        .fi-ta-table-stacked-on-mobile > tbody > tr.fi-ta-row > .fi-ta-cell:not(.fi-ta-selection-cell) { padding-inline: 0; min-width: 0; }
        .fi-ta-table-stacked-on-mobile > tbody > tr.fi-ta-row > .fi-ta-cell:not(.fi-ta-selection-cell):first-of-type,
        .fi-ta-table-stacked-on-mobile > tbody > tr.fi-ta-row > .fi-ta-cell:has(.fi-ta-actions) { grid-column: 1 / -1; }
        .fi-ta-table-stacked-on-mobile > tbody > tr.fi-ta-row > .fi-ta-cell:not(:has(.fi-ta-actions)):has(.fi-ta-placeholder) { display: none; }
        .fi-ta-table-stacked-on-mobile .fi-ta-cell-label { padding: .35rem 0 0; font-size: .7rem; line-height: 1rem; font-weight: 400; color: rgb(36 34 31 / .5); }
        .fi-ta-table-stacked-on-mobile .fi-ta-row .fi-ta-text { padding: .1rem 0 .3rem; white-space: normal; }
        .fi-ta-table-stacked-on-mobile .fi-ta-row .fi-ta-actions { justify-content: flex-start; padding-top: .35rem; }
        .fi-ta-table-stacked-on-mobile .fi-ta-row .fi-ta-col { padding: 0; }
    }

    /* Beranda lebih hidup: kartu "Absen hari ini" gelap bercahaya emas (sama dengan aplikasi HP), kartu sisa cuti kuning emas */
    .fi-wi-stats-overview-stat-label-ctn > .fi-icon { box-sizing: content-box; padding: .4rem; border-radius: 9999px; background: rgb(242 194 48 / .18); color: #8a6a00; }
    .fi-wi-stats-overview-stat.cp-stat-dark { position: relative; overflow: hidden; color: #fff;
        background: radial-gradient(260px 180px at 100% 0%, rgb(242 194 48 / .28), transparent 70%), linear-gradient(160deg, #3a352e 0%, var(--cp-ink) 55%, #141311 100%);
        box-shadow: 0 22px 40px -22px rgb(36 34 31 / .7); }
    .cp-stat-dark .fi-wi-stats-overview-stat-label, .cp-stat-dark .fi-wi-stats-overview-stat-value { color: #fff; }
    .cp-stat-dark .fi-wi-stats-overview-stat-description { color: rgb(255 255 255 / .7); }
    .cp-stat-dark .fi-wi-stats-overview-stat-description .fi-icon { color: var(--cp-gold); }
    .cp-stat-dark .fi-wi-stats-overview-stat-label-ctn > .fi-icon { background: rgb(242 194 48 / .2); color: var(--cp-gold); }
    .fi-wi-stats-overview-stat.cp-stat-gold { background: linear-gradient(150deg, #f6cf4a 0%, var(--cp-gold) 60%, #e5b21c 100%); box-shadow: 0 22px 40px -24px rgb(181 138 12 / .8); }
    .cp-stat-gold .fi-wi-stats-overview-stat-label, .cp-stat-gold .fi-wi-stats-overview-stat-description { color: rgb(36 34 31 / .72); }
    .cp-stat-gold .fi-wi-stats-overview-stat-label-ctn > .fi-icon { background: rgb(255 255 255 / .45); color: var(--cp-ink); }

    /* Judul bagian dengan titik emas kecil, menu aktif dengan ikon emas, avatar berbingkai emas */
    .fi-section-header-heading, .fi-ta-header-heading, .fi-wi-stats-overview > .fi-section-header .fi-section-header-heading { display: inline-flex; align-items: center; gap: .55rem; }
    .fi-section-header-heading::before, .fi-ta-header-heading::before { content: ''; width: .45rem; height: .45rem; border-radius: 9999px; background: var(--cp-gold); flex-shrink: 0; }
    .fi-sidebar-item.fi-active > .fi-sidebar-item-btn .fi-icon { color: var(--cp-gold); }
    .fi-topbar .fi-user-avatar, .fi-topbar .fi-avatar { box-shadow: 0 0 0 2px #fff, 0 0 0 4px rgb(242 194 48 / .55); }

    /* Halaman login dua kolom: panel gelap bercahaya emas di kiri, form di kanan */
    .fi-simple-layout:has(.cp-login-hero) { background: radial-gradient(900px 600px at 100% 100%, rgb(242 194 48 / .25), transparent 60%), var(--cp-cream); }
    .cp-login-hero { display: none; }
    @media (min-width: 1024px) {
        .fi-simple-layout:has(.cp-login-hero) { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); min-height: 100dvh; }
        .fi-simple-layout:has(.cp-login-hero) .fi-simple-main-ctn { grid-column: 2; grid-row: 1; }
        .cp-login-hero { display: flex; grid-column: 1; grid-row: 1; margin: 1rem; border-radius: 2rem; color: #fff; overflow: hidden; position: relative;
            background: radial-gradient(520px 380px at 90% 10%, rgb(242 194 48 / .35), transparent 60%), linear-gradient(160deg, #34302a 0%, var(--cp-ink) 55%, #141311 100%);
            min-height: calc(100dvh - 2rem); animation: cp-rise .6s var(--cp-ease) both; }
        .cp-login-hero::after { content: ''; position: absolute; inset: auto -120px -160px auto; width: 420px; height: 420px; border-radius: 9999px; border: 60px solid rgb(242 194 48 / .08); }
        .cp-login-hero-inner { position: relative; z-index: 1; display: flex; flex-direction: column; justify-content: space-between; gap: 3rem; padding: 3rem; width: 100%; }
        .cp-login-hero-brand { display: flex; align-items: center; gap: .75rem; font-weight: 500; font-size: 1.25rem; }
        .cp-login-hero-logo { height: 2.5rem; width: auto; }
        .cp-login-hero-title { font-size: 2.6rem; line-height: 1.1; font-weight: 300; letter-spacing: -.035em; max-width: 30rem; }
        .cp-login-hero-list { margin-top: 2rem; display: grid; gap: 1rem; max-width: 30rem; }
        .cp-login-hero-list li { display: flex; gap: .875rem; align-items: flex-start; color: rgb(255 255 255 / .82); }
        .cp-login-hero-list .fi-icon { width: 1.5rem; height: 1.5rem; flex-shrink: 0; padding: .35rem; box-sizing: content-box; border-radius: 9999px; background: rgb(242 194 48 / .14); color: var(--cp-gold); }
        .cp-login-hero-foot { font-size: .875rem; color: rgb(255 255 255 / .6); }
    }
    .fi-simple-header-heading { font-weight: 500; letter-spacing: -.02em; }
    .fi-simple-layout:has(.cp-login-hero) .fi-simple-main { border-radius: 2rem; background: var(--cp-card); box-shadow: 0 30px 60px -30px rgb(36 34 31 / .35); animation: cp-rise .55s .08s var(--cp-ease) both; }

    /* Halaman absen jaga petugas security */
    .cp-guard-info { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; font-size: .875rem; }
    .cp-span-2 { grid-column: span 2; }
    .cp-muted { color: var(--gray-500); font-size: .875rem; }
    .cp-strong { font-weight: 500; }
    .cp-backup-list { display: grid; }
    .cp-backup-row { display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding: .9rem 0; border-bottom: 1px solid var(--cp-line); }
    .cp-backup-row:last-child { border-bottom: 0; }
    .cp-sales-toolbar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem; }
    .cp-sales-date { display: flex; align-items: center; gap: .25rem; }
    .cp-sales-date-input { border: 1px solid var(--cp-line); border-radius: 999px; padding: .4rem .9rem; background: var(--cp-card, #FFFDF8); font-size: .875rem; }
    .cp-sales-points { display: flex; flex-wrap: wrap; gap: .35rem 1.25rem; margin-top: .75rem; font-size: .8rem; }
    .cp-sales-map { height: 380px; border-radius: 1rem; overflow: hidden; z-index: 0; }
    .cp-thr-toolbar { display: flex; flex-wrap: wrap; gap: 1rem; align-items: flex-end; }
    .cp-thr-field { display: grid; gap: .35rem; min-width: 260px; flex: 1 1 320px; }
    .cp-thr-small { flex: 0 1 260px; min-width: 200px; }
    .cp-thr-buttons { display: flex; flex-wrap: wrap; gap: .5rem; }
    .cp-thr-input { min-width: 170px; margin-left: auto; }
    .cp-tax-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 1rem; }
    .cp-tax-stat { display: grid; gap: .25rem; padding: 1.1rem 1.25rem; border-radius: 1.5rem; background: var(--cp-card, #FFFDF8); border: 1px solid var(--cp-line); }
    .cp-tax-stat strong { font-size: 1.5rem; font-weight: 300; }
    .cp-tax-table-wrap { overflow-x: auto; }
    .cp-tax-table { width: 100%; border-collapse: collapse; font-size: .875rem; }
    .cp-tax-table th { text-align: left; font-weight: 500; color: var(--cp-muted, #8a857c); padding: .6rem .75rem; border-bottom: 1px solid var(--cp-line); white-space: nowrap; }
    .cp-tax-table td { padding: .75rem; border-bottom: 1px solid var(--cp-line); vertical-align: middle; }
    .cp-tax-table tr:last-child td { border-bottom: 0; }
    .cp-hl-name { min-width: 14rem; }
    .cp-hl-day { display: inline-block; min-width: 4.5rem; padding: .2rem .5rem; border-radius: .75rem; font-size: .75rem; line-height: 1.25; text-align: center; background: rgb(36 34 31 / .05); color: var(--gray-500); }
    .cp-hl-day.is-paid { background: rgb(22 163 74 / .12); color: #166534; }
    .cp-hl-day.is-pending { background: var(--cp-gold-soft); color: #6b4e00; }
    .cp-tax-table .cp-tax-name { white-space: nowrap; }
    .cp-tax-note { display: block; min-width: 12rem; font-size: .8rem; line-height: 1.35; color: var(--warning-700, #b45309); }
    .cp-tax-table .num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .cp-dash-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 1.5rem; }
    .cp-dash-bars { display: flex; align-items: flex-end; gap: .75rem; height: 12rem; }
    .cp-dash-bar { flex: 1; display: flex; flex-direction: column; justify-content: flex-end; align-items: center; gap: .3rem; height: 100%; font-size: .75rem; text-align: center; }
    .cp-dash-bar-fill { width: 100%; max-width: 3rem; border-radius: .6rem .6rem .2rem .2rem; background: var(--cp-gold, #c9a227); }
    .cp-dash-bar-value { font-variant-numeric: tabular-nums; white-space: nowrap; }
    .cp-kpi-text.is-tercapai { color: #15803d; }
    .cp-kpi-text.is-hampir { color: #a16207; }
    .cp-kpi-text.is-kurang { color: #b91c1c; }
    .cp-kpi-badge { display: inline-flex; align-items: center; padding: .2rem .65rem; border-radius: 999px; font-size: .75rem; font-weight: 500; white-space: nowrap; background: rgb(36 34 31 / .06); color: var(--gray-600, #57534e); }
    .cp-kpi-badge.is-tercapai { background: rgb(22 163 74 / .12); color: #166534; }
    .cp-kpi-badge.is-hampir { background: var(--cp-gold-soft); color: #6b4e00; }
    .cp-kpi-badge.is-kurang { background: rgb(220 38 38 / .1); color: #991b1b; }
    .cp-kpi-ranking { display: grid; gap: .55rem; }
    .cp-kpi-rank-row { display: grid; grid-template-columns: minmax(7rem, 12rem) 1fr 4.5rem; align-items: center; gap: .75rem; width: 100%; padding: .35rem .5rem; border-radius: .9rem; text-align: left; font-size: .875rem; }
    button.cp-kpi-rank-row:hover { background: rgb(36 34 31 / .04); }
    .cp-kpi-rank-name { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .cp-kpi-rank-track { position: relative; height: .7rem; border-radius: 999px; background: rgb(36 34 31 / .06); }
    .cp-kpi-rank-fill { position: absolute; inset: 0 auto 0 0; border-radius: 999px; background: #a8a29e; transition: width .4s ease; }
    .cp-kpi-rank-fill.is-tercapai { background: #22c55e; }
    .cp-kpi-rank-fill.is-hampir { background: var(--cp-gold); }
    .cp-kpi-rank-fill.is-kurang { background: #ef4444; }
    .cp-kpi-rank-goal { position: absolute; top: -.2rem; bottom: -.2rem; left: 83.33%; width: 2px; background: var(--cp-ink, #24221f); opacity: .35; }
    .cp-kpi-rank-value { text-align: right; font-variant-numeric: tabular-nums; }
    .cp-kpi-cards { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 1rem; }
    .cp-kpi-more { display: none; justify-content: center; margin-top: 1rem; }
    @media (max-width: 639px) { .cp-kpi-more { display: flex; } }
    .cp-kpi-card { display: grid; gap: .3rem; padding: 1.1rem 1.25rem; border-radius: 1.5rem; background: var(--cp-card, #FFFDF8); border: 1px solid var(--cp-line); text-align: left; transition: transform .2s ease, box-shadow .2s ease; }
    .cp-kpi-card:hover { transform: translateY(-2px); box-shadow: 0 10px 30px -18px rgb(36 34 31 / .45); }
    .cp-kpi-card-head { display: flex; justify-content: space-between; align-items: center; gap: .5rem; }
    .cp-kpi-card-name { font-weight: 500; }
    .cp-kpi-card-score { font-size: 2rem; font-weight: 300; line-height: 1.1; }
    .cp-kpi-spark { display: block; margin-top: .25rem; }
    .cp-kpi-chart { width: 100%; height: auto; display: block; }
    .cp-kpi-grid { stroke: rgb(36 34 31 / .08); stroke-width: 1; }
    .cp-kpi-target { fill: none; stroke: rgb(36 34 31 / .4); stroke-width: 2; stroke-dasharray: 6 6; }
    .cp-kpi-line { fill: none; stroke: #c99a06; stroke-width: 3.5; stroke-linejoin: round; stroke-linecap: round; }
    .cp-kpi-dot { fill: #fffdf8; stroke: #c99a06; stroke-width: 3; }
    .cp-kpi-value { font-size: 15px; fill: var(--cp-ink, #24221f); font-variant-numeric: tabular-nums; }
    .cp-kpi-axis { font-size: 14px; fill: #8a857c; }
    .cp-kpi-chart.is-compact .cp-kpi-value { font-size: 24px; }
    .cp-kpi-chart.is-compact .cp-kpi-axis { font-size: 22px; }
    .cp-kpi-chart.is-compact .cp-kpi-dot { r: 7; }
    .cp-kpi-table td { vertical-align: top; }
    .cp-kpi-name { min-width: 14rem; }
    .cp-kpi-name strong { display: block; font-weight: 500; }
    .cp-kpi-name .cp-muted { display: block; font-size: .78rem; }
    .cp-kpi-auto { display: inline-block; margin-top: .25rem; padding: .05rem .5rem; border-radius: 999px; font-size: .7rem; background: rgb(59 130 246 / .1); color: #1d4ed8; }
    .cp-kpi-input { min-width: 11.5rem; max-width: 14rem; margin-left: auto; }
    .cp-kpi-input input { text-align: right; }
    .cp-kpi-note { min-width: 12rem; }
    .cp-kpi-by { display: block; font-size: .72rem; margin-top: .2rem; }
    .cp-kpi-mini { display: inline-flex; align-items: flex-end; gap: 3px; height: 2.25rem; width: 6.5rem; }
    .cp-kpi-mini-col { position: relative; flex: 1; height: 100%; display: flex; align-items: flex-end; }
    .cp-kpi-mini-bar { width: 100%; border-radius: 3px 3px 1px 1px; background: var(--cp-gold); }
    .cp-kpi-mini-goal { position: absolute; left: -1px; right: -1px; height: 2px; background: var(--cp-ink, #24221f); opacity: .55; }
    @media (prefers-reduced-motion: reduce) { .cp-kpi-card, .cp-kpi-rank-fill { transition: none; } }
    .cp-guard-actions { margin-top: 1.5rem; }
    .cp-full { width: 100%; justify-content: center; padding-block: .875rem; }
    .cp-error { margin-top: .75rem; font-size: .875rem; color: var(--danger-600); }
    .cp-danger { color: var(--danger-600); }
    .cp-hint { margin-top: .75rem; font-size: .75rem; color: var(--gray-500); }
    .cp-guard-row { display: flex; align-items: center; justify-content: space-between; gap: .75rem; padding-block: .75rem; }
    .cp-guard-row + .cp-guard-row { border-top: 1px solid var(--gray-100); }
    .dark .cp-guard-row + .cp-guard-row { border-top-color: rgb(255 255 255 / .1); }
    /* HP: kotak ringkasan angka dua kolom, dan bilah peringkat KPI turun ke baris sendiri supaya tetap terlihat panjangnya */
    @media (max-width: 639px) {
        .cp-tax-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .75rem; }
        .cp-tax-stat { padding: .9rem 1rem; border-radius: 1.25rem; }
        .cp-tax-stat strong { font-size: 1.35rem; }
        .cp-kpi-rank-row { grid-template-columns: minmax(0, 1fr) auto; grid-template-areas: "name value" "track track"; row-gap: .35rem; padding: .5rem .25rem; }
        .cp-kpi-rank-name { grid-area: name; }
        .cp-kpi-rank-track { grid-area: track; }
        .cp-kpi-rank-value { grid-area: value; }
        .cp-kpi-cards { grid-template-columns: minmax(0, 1fr); }
        .cp-kpi-cards.is-collapsed > :nth-child(n+7) { display: none; }
        .cp-thr-field { min-width: 0; }
        .fi-grid-col:has(.cp-stat-dark) { grid-column: 1 / -1 !important; }
        .fi-wi-stats-overview-stat.cp-stat-dark .fi-wi-stats-overview-stat-value { font-size: 2.1rem; line-height: 2.4rem; }
        .fi-grid-col:has(.cp-stat-dark) ~ .fi-grid-col:last-child:nth-child(4) { grid-column: 1 / -1 !important; }
    }

/* Catatan hak cipta di bawah halaman panel dan halaman login. */
.cp-copyright {
    margin: 0;
    padding: 1.25rem 1rem 1.5rem;
    text-align: center;
    font-size: 0.75rem;
    color: #8a8477;
    letter-spacing: 0.01em;
}

/* Halaman login: ajakan "Daftar akun baru" di samping "Ingat saya", dibuat seperti pil emas supaya mudah ditemukan. */
.fi-simple-page .cp-register-link {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    padding: 0.45rem 0.95rem;
    border-radius: 999px;
    background: #fbebb5;
    color: #24221f !important;
    font-weight: 600;
    text-decoration: none !important;
    transition: background-color 0.2s ease, transform 0.2s ease;
}
.fi-simple-page .cp-register-link:hover {
    background: #f2c230;
    transform: translateY(-1px);
}
.fi-simple-page .cp-register-link .fi-icon {
    color: #24221f;
}

/* Halaman daftar: tombol "Buat akun" dan "Sudah punya akun? Masuk" bertumpuk penuh, supaya tidak terjepit di HP. */
.fi-simple-page .fi-ac.fi-width-full:has(.cp-back-to-login) {
    display: grid !important;
    grid-template-columns: 1fr !important;
    gap: 0.75rem;
}
/* Penilaian 360: nilai akhir, batang rata-rata per kelompok dan per pertanyaan, catatan anonim. */
.cp-360 { display: grid; gap: 1rem; }
.cp-360-score { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: end; gap: .75rem; padding: 1.1rem 1.25rem; border-radius: 1.25rem; background: linear-gradient(160deg, #3a352e 0%, #24221f 60%); color: #fff; }
.cp-360-score .cp-muted { color: rgb(255 255 255 / .7); display: block; }
.cp-360-score strong { font-size: 2.4rem; font-weight: 300; letter-spacing: -.04em; margin-right: .5rem; }
.cp-360-label { display: inline-block; padding: .15rem .6rem; border-radius: 9999px; background: #f2c230; color: #24221f; font-size: .8rem; font-weight: 600; }
.cp-360-heading { font-weight: 600; margin-bottom: .25rem; }
.cp-360-groups { display: grid; gap: .6rem; }
.cp-360-group { display: grid; gap: .3rem; padding: .7rem .9rem; border-radius: 1rem; background: rgb(255 255 255 / .75); border: 1px solid rgb(36 34 31 / .07); }
.cp-360-group.is-hidden { opacity: .7; }
.cp-360-row { display: flex; justify-content: space-between; gap: 1rem; }
.cp-360-bar { height: .45rem; border-radius: 9999px; background: rgb(36 34 31 / .08); overflow: hidden; }
.cp-360-bar > span { display: block; height: 100%; border-radius: inherit; background: #f2c230; transition: width .6s cubic-bezier(.22, .9, .3, 1); }
.cp-360-comments { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(16rem, 1fr)); }
.cp-360-comment { padding: .55rem .8rem; margin-bottom: .4rem; border-radius: .9rem; background: #f7f3ea; font-size: .9rem; }
</style>
