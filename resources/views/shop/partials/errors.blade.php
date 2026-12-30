@php $list = isset($only) ? collect($only)->flatMap(fn ($k) => $errors->get($k))->all() : $errors->all(); @endphp
@if($list)
<div class="notice notice--error" role="alert" tabindex="-1" data-error-summary>
    <p><strong>{{ __('Mai sunt câteva lucruri de corectat:') }}</strong></p>
    <ul style="margin:.4rem 0 0;padding-left:1.1rem">
        @foreach($list as $e)<li>{{ $e }}</li>@endforeach
    </ul>
</div>
@endif
