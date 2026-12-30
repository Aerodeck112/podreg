<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>PODREG</title></head>
<body style="margin:0;background:#F4F0E7;font-family:Arial,Helvetica,sans-serif;color:#1E2C23">
<div style="max-width:640px;margin:0 auto;padding:24px 16px">
  <div style="background:#173F2D;color:#fff;padding:18px 24px;border-radius:14px 14px 0 0;font-size:20px;font-weight:bold;letter-spacing:.5px">PODREG</div>
  <div style="background:#fff;padding:24px;border:1px solid #DCE5DD;border-top:0;border-radius:0 0 14px 14px;line-height:1.6;font-size:15px">
    @yield('content')
  </div>
  <p style="color:#68746B;font-size:12px;line-height:1.5;margin:14px 8px">PODREG · {{ config('podreg.company.locality') }}, {{ config('podreg.company.county') }} · <a href="tel:{{ config('podreg.company.phone') }}" style="color:#2D6548">{{ config('podreg.company.phone_display') }}</a></p>
</div>
</body>
</html>
