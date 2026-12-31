@props(['view', 'data' => []])
@use('MauricioDulce\PeakCache\View\DynamicParts')
<div {{ $attributes }} data-peak-cache-include="{{ DynamicParts::includeUrl($view, $data) }}" aria-busy="true">{{ $slot }}</div>
<script type="module" src="{{ DynamicParts::script() }}"></script>
