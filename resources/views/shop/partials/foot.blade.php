<div id="shop-live" class="sr-only" aria-live="polite" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)"></div>
@if(session('shop_track'))
<script type="application/json" id="shop-track-queue">@json(session('shop_track'))</script>
@endif
<script src="{{ asset('shop-assets/shop.js') }}?v={{ @filemtime(public_path('shop-assets/shop.js')) }}" defer></script>
