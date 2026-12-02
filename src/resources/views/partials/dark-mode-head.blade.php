{{-- Inlined so first paint doesn't wait on a request; offline.html loads /theme.js directly. --}}
<script data-navigate-once>{!! file_get_contents(public_path('theme.js')) !!}</script>
