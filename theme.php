<?php
// Shared UI Head & Theme Switcher for all pages (Bahasa Indonesia)
function renderThemeHead(string $title): void {
?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($title) ?> | QRoll Call : Pencatatan Cepat Presensi Perkuliahan</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script>
        (function() {
            const saved = localStorage.getItem('qrc_theme') || 'light';
            document.documentElement.setAttribute('data-theme', saved);
        })();
    </script>
    <style>
        :root {
            --bg-body: #F1F5F9;
            --bg-surface: #FFFFFF;
            --bg-subtle: #F8FAFC;
            --text-main: #0F172A;
            --text-muted: #475569;
            --border-color: #E2E8F0;

            --brand-primary: #0F2A4A;
            --brand-primary-hover: #1E3A8A;
            --brand-accent: #E04F26;
            --brand-accent-hover: #C2410C;
            --brand-gold: #F59E0B;
            --success: #059669;
            --danger: #DC2626;
            --shadow: 0 4px 20px -2px rgba(15, 42, 74, 0.08);
        }

        [data-theme="dark"] {
            --bg-body: #090D16;
            --bg-surface: #111827;
            --bg-subtle: #1E293B;
            --text-main: #F8FAFC;
            --text-muted: #94A3B8;
            --border-color: #334155;

            --brand-primary: #3B82F6;
            --brand-primary-hover: #60A5FA;
            --brand-accent: #F97316;
            --brand-accent-hover: #FB923C;
            --brand-gold: #FBBF24;
            --success: #10B981;
            --danger: #EF4444;
            --shadow: 0 4px 24px -2px rgba(0, 0, 0, 0.5);
        }

        * { box-sizing: border-box; }
        body {
            font-family: 'Plus Jakarta Sans', system-ui, -apple-system, sans-serif;
            background-color: var(--bg-body);
            color: var(--text-main);
            margin: 0;
            line-height: 1.5;
            transition: background-color 0.2s, color 0.2s;
        }

        /* Top Navbar */
        .navbar {
            background: linear-gradient(135deg, #0F2A4A 0%, #173B66 100%);
            color: #FFFFFF;
            padding: 12px 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 2px 10px rgba(0,0,0,0.15);
            border-bottom: 3px solid #E04F26;
            gap: 12px;
            flex-wrap: wrap;
        }
        .navbar-brand {
            display: flex;
            align-items: center;
            gap: 12px;
            font-weight: 700;
            font-size: 1.05rem;
            color: #fff;
            text-decoration: none;
        }
        .navbar-logo {
            height: 36px;
            width: auto;
            object-fit: contain;
            display: block;
        }
        .brand-text-group {
            display: flex;
            flex-direction: column;
            line-height: 1.2;
        }
        .brand-title {
            font-weight: 700;
            font-size: 1.05rem;
            letter-spacing: 0.2px;
        }
        .brand-subtitle {
            font-size: 0.72rem;
            font-weight: 400;
            color: rgba(255, 255, 255, 0.8);
        }
        .navbar-badge {
            background: #E04F26;
            color: #fff;
            font-size: 0.68rem;
            padding: 2px 8px;
            border-radius: 99px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-left: 6px;
            vertical-align: middle;
        }
        .nav-actions { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }

        /* Layout & Cards */
        .container { max-width: 1140px; margin: 24px auto; padding: 0 16px; }
        .card {
            background: var(--bg-surface);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 24px;
            box-shadow: var(--shadow);
            margin-bottom: 20px;
        }
        .card-title { margin: 0 0 16px; font-size: 1.15rem; font-weight: 700; display: flex; align-items: center; justify-content: space-between; gap: 8px; }

        /* Form Controls */
        label { display: block; font-size: 0.85rem; font-weight: 600; margin-bottom: 6px; color: var(--text-muted); }
        input[type="text"], input[type="password"], select {
            width: 100%;
            padding: 10px 12px;
            margin-bottom: 14px;
            border: 1px solid var(--border-color);
            border-radius: 8px;
            background: var(--bg-subtle);
            color: var(--text-main);
            font-family: inherit;
            font-size: 0.95rem;
        }
        input:focus, select:focus { outline: 2px solid var(--brand-accent); border-color: transparent; }

        /* Buttons */
        .btn {
            display: inline-flex; align-items: center; justify-content: center; gap: 6px;
            padding: 9px 16px; border-radius: 8px; border: none; font-family: inherit;
            font-size: 0.88rem; font-weight: 600; cursor: pointer; text-decoration: none;
            transition: all 0.15s;
        }
        .btn-primary { background: var(--brand-primary); color: #fff; }
        .btn-primary:hover { background: var(--brand-primary-hover); }
        .btn-accent { background: var(--brand-accent); color: #fff; }
        .btn-accent:hover { background: var(--brand-accent-hover); }
        .btn-success { background: var(--success); color: #fff; }
        .btn-outline { background: transparent; border: 1px solid var(--border-color); color: var(--text-main); }
        .btn-outline:hover { background: var(--bg-subtle); }
        .btn-nav { background: rgba(255,255,255,0.12); color: #fff; border: 1px solid rgba(255,255,255,0.2); }
        .btn-nav:hover { background: rgba(255,255,255,0.22); }
        .btn-sm { padding: 6px 10px; font-size: 0.8rem; }

        /* Alerts */
        .alert { padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; font-size: 0.9rem; font-weight: 500; }
        .alert-err { background: rgba(220, 38, 38, 0.12); color: var(--danger); border: 1px solid rgba(220, 38, 38, 0.3); }
        .alert-ok { background: rgba(5, 150, 105, 0.12); color: var(--success); border: 1px solid rgba(5, 150, 105, 0.3); }

        /* Tables */
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: 0.9rem; }
        th { text-align: left; padding: 11px 12px; background: var(--bg-subtle); color: var(--text-muted); font-weight: 600; border-bottom: 2px solid var(--border-color); }
        td { padding: 11px 12px; border-bottom: 1px solid var(--border-color); vertical-align: middle; }
        tr:hover td { background: var(--bg-subtle); }

        /* Pills & Badges */
        .pill { display: inline-block; padding: 3px 10px; border-radius: 99px; font-size: 0.78rem; font-weight: 600; background: var(--bg-subtle); border: 1px solid var(--border-color); }
        .pill-accent { background: rgba(224, 79, 38, 0.12); color: var(--brand-accent); border-color: rgba(224, 79, 38, 0.3); }
    </style>
<?php
}

function renderThemeToggleScript(): void {
?>
    <script>
        function toggleTheme() {
            const current = document.documentElement.getAttribute('data-theme');
            const next = current === 'dark' ? 'light' : 'dark';
            document.documentElement.setAttribute('data-theme', next);
            localStorage.setItem('qrc_theme', next);
            updateThemeBtn();
        }
        function updateThemeBtn() {
            const btn = document.getElementById('themeToggleBtn');
            if (!btn) return;
            const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
            btn.innerHTML = isDark ? '☀️ Mode Siang' : '🌙 Mode Malam';
        }
        document.addEventListener('DOMContentLoaded', updateThemeBtn);
    </script>
<?php
}