@if(config('services.turnstile.site_key'))
    <div data-auth-turnstile data-sitekey="{{ config('services.turnstile.site_key') }}" data-action="{{ $action ?? 'login' }}"></div>
    <p data-auth-status role="status" aria-live="polite" class="mt-3 empty:hidden text-sm leading-5 text-[#65747c]">Completando la verificación de seguridad…</p>
    <button type="button" data-auth-retry hidden class="mt-2 text-sm font-semibold text-[#1954b7] underline">Reintentar verificación</button>
    <noscript><p class="mt-3 text-sm text-red-700">Activá JavaScript para completar la verificación e iniciar sesión.</p></noscript>
@endif
