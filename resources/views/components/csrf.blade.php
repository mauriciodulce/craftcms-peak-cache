@use('MauricioDulce\PeakCache\View\DynamicParts')
<input type="hidden" name="_token" value="" autocomplete="off" data-peak-cache-token="{{ DynamicParts::tokenUrl() }}">
<script type="module" src="{{ DynamicParts::script() }}"></script>
