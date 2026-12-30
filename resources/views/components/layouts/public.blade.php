{{--
  CONTRACT layout public (deținut de agentul UI; ceilalți doar îl folosesc):
    <x-layouts.public :title="..." :description="..." :noindex="false" :canonical="null" :alternates="[]" body-class="">
        <x-slot:head> ...meta/JSON-LD suplimentar... </x-slot:head>
        ...conținut...
    </x-layouts.public>
  $alternates = ['ro' => 'https://…', 'en' => 'https://…'] (doar limbile publicate ale aceleiași entități).
--}}
@props(['title' => null, 'description' => null, 'noindex' => false, 'canonical' => null, 'alternates' => [], 'bodyClass' => ''])
<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ? $title.' | PODREG' : 'PODREG' }}</title>
    @if($description)<meta name="description" content="{{ $description }}">@endif
    @if($noindex)<meta name="robots" content="noindex, nofollow">@endif
    @if($canonical)<link rel="canonical" href="{{ $canonical }}">@endif
    {{ $head ?? '' }}
</head>
<body class="{{ $bodyClass }}">
    <main id="continut">{{ $slot }}</main>
    @includeIf('chat.widget')
</body>
</html>
