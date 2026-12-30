<!doctype html>
<html lang="{{ $l }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow, noarchive">
    <meta name="referrer" content="no-referrer">
    <title>{{ $title }} | PODREG</title>
    <style>
        :root { --g1:#173F2D; --g2:#2D6548; --bg:#F4F0E7; --ink:#1E2C23; --mut:#68746B; --line:#DCE5DD; }
        * { box-sizing: border-box; }
        body { margin:0; background:var(--bg); color:var(--ink); font:16px/1.55 system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif; }
        .wrap { max-width:920px; margin:0 auto; padding:20px 16px 48px; }
        .brand { background:var(--g1); color:#fff; padding:16px 22px; border-radius:14px 14px 0 0; font-weight:700; font-size:20px; letter-spacing:.5px; }
        .card { background:#fff; border:1px solid var(--line); border-top:0; border-radius:0 0 14px 14px; padding:22px; }
        h1 { font-size:24px; margin:0 0 4px; color:var(--g1); } h2 { font-size:17px; margin:26px 0 8px; color:var(--g1); border-bottom:1px solid var(--line); padding-bottom:6px; }
        .mut { color:var(--mut); font-size:14px; }
        .grid { display:grid; grid-template-columns:1fr 1fr; gap:12px; margin:16px 0; } .grid > div { background:var(--bg); border-radius:10px; padding:12px 14px; }
        .lbl { font-size:12px; text-transform:uppercase; letter-spacing:.5px; color:var(--mut); }
        .tw { overflow-x:auto; } table { width:100%; border-collapse:collapse; font-size:14px; }
        th { background:var(--g1); color:#fff; text-align:left; padding:8px; font-size:13px; } td { padding:8px; border-bottom:1px solid var(--line); vertical-align:top; }
        .r { text-align:right; white-space:nowrap; } tr.ch td { background:#E9EFEA; font-weight:700; } tr.opt td { color:var(--mut); font-style:italic; }
        .sum { margin-left:auto; max-width:440px; } .sum td { padding:7px 10px; } .sum tr.grand td { background:var(--g1); color:#fff; font-weight:700; font-size:18px; border:0; }
        .box { border:1px solid #C9A24A; background:#FBF6E9; padding:12px 14px; border-radius:10px; margin:14px 0; font-size:15px; }
        .ok { border-color:#2D6548; background:#EAF3ED; }
        .btn { display:inline-block; border:0; cursor:pointer; background:var(--g2); color:#fff; font-weight:700; font-size:16px; padding:12px 20px; border-radius:10px; text-decoration:none; }
        .btn.alt { background:#fff; color:var(--g1); border:2px solid var(--g2); }
        textarea { width:100%; min-height:110px; padding:10px; border:1px solid #B9C6BC; border-radius:10px; font:inherit; }
        .actions { display:flex; gap:10px; flex-wrap:wrap; margin-top:12px; } .err { color:#A32020; font-size:14px; }
        @media (max-width:640px) { .grid { grid-template-columns:1fr; } }
    </style>
</head>
<body>
<div class="wrap">
    <div class="brand">{{ $brand ?? 'PODREG' }}</div>
    <div class="card">@yield('content')</div>
    <p class="mut" style="margin:14px 8px">PODREG · {{ config('podreg.company.locality') }}, {{ config('podreg.company.county') }} · <a href="tel:{{ config('podreg.company.phone') }}" style="color:#2D6548">{{ config('podreg.company.phone_display') }}</a></p>
</div>
</body>
</html>
