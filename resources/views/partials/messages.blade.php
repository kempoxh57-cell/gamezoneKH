@if ($errors->any() && !request()->routeIs('login'))
    <div class="notice error" role="alert">{{ $errors->first() }}</div>
@endif
<div id="toast" role="status" class="toast"
    @if (session('success')) data-message="{{ __(session('success')) }}" @endif></div>
