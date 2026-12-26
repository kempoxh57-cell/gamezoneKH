@if ($googleClientId = \App\Services\GoogleSignIn::clientId())
    <div class="google-signin-wrap">
        <form id="google-signin-form" method="post" action="{{ $action }}">
            @csrf
            <input type="hidden" name="credential" value="">
        </form>
        <div id="g_id_onload"
             data-client_id="{{ $googleClientId }}"
             data-nonce="{{ \App\Services\GoogleSignIn::nonce(request()) }}"
             data-callback="gamezoneGoogleSignIn"
             data-auto_prompt="false"
             data-itp_support="true">
        </div>
        <div class="g_id_signin"
             data-type="standard"
             data-shape="rectangular"
             data-theme="filled_black"
             data-text="{{ $text ?? 'continue_with' }}"
             data-size="large"
             data-logo_alignment="left">
        </div>
    </div>
    <script>
        (function () {
            var btn = document.querySelector('.google-signin-wrap .g_id_signin');
            if (btn && btn.parentElement && btn.parentElement.clientWidth) {
                btn.dataset.width = String(Math.min(368, Math.max(220, Math.floor(btn.parentElement.clientWidth))));
            }
        })();
        window.gamezoneGoogleSignIn = function (response) {
            var form = document.getElementById('google-signin-form');
            if (!form || !response || !response.credential) return;
            form.querySelector('input[name="credential"]').value = response.credential;
            form.submit();
        };
    </script>
    <script src="https://accounts.google.com/gsi/client" async defer></script>
@endif
