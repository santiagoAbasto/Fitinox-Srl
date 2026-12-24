const clientLoginDialog = document.querySelector('[data-client-login-dialog]');

if (clientLoginDialog) {
    const openClientLogin = () => clientLoginDialog.showModal();
    document.querySelectorAll('[data-client-login-trigger]').forEach((trigger) => {
        trigger.addEventListener('click', openClientLogin);
    });
    clientLoginDialog.querySelectorAll('[data-client-login-close]').forEach((button) => {
        button.addEventListener('click', () => clientLoginDialog.close());
    });
    clientLoginDialog.addEventListener('click', (event) => {
        if (event.target === clientLoginDialog) clientLoginDialog.close();
    });

    const clientRegisterDialog = document.querySelector('[data-client-register-dialog]');
    document.querySelectorAll('[data-client-register-trigger]').forEach((trigger) => {
        trigger.addEventListener('click', () => {
            clientLoginDialog.close();
            clientRegisterDialog?.showModal();
        });
    });
    clientRegisterDialog?.querySelectorAll('[data-client-register-close]').forEach((button) => {
        button.addEventListener('click', () => clientRegisterDialog.close());
    });
    clientRegisterDialog?.addEventListener('click', (event) => {
        if (event.target === clientRegisterDialog) clientRegisterDialog.close();
    });
}

// El acceso se inicializa por separado de las animaciones y la analítica.
document.querySelectorAll('[data-auth-form]').forEach((form) => {
    const container = form.querySelector('[data-auth-turnstile]');
    if (!container) return;

    const submit = form.querySelector('button[type="submit"]');
    const status = form.querySelector('[data-auth-status]');
    const retry = form.querySelector('[data-auth-retry]');
    const dialog = form.closest('dialog');
    const apiScript = document.querySelector('script[src^="https://challenges.cloudflare.com/turnstile/v0/api.js"]');
    let widgetId = null;
    let loadingTimer;

    const pending = (message, canRetry = false) => {
        submit.disabled = true;
        status.textContent = message;
        retry.hidden = !canRetry;
    };

    const failed = () => {
        window.clearTimeout(loadingTimer);
        pending('No se pudo completar la verificación. Comprobá la conexión y los permisos del sitio en tu navegador, y reintentá.', true);
    };

    const render = () => {
        if (dialog && !dialog.open) return;
        if (widgetId !== null || !window.turnstile) return;

        window.clearTimeout(loadingTimer);
        pending('Completando la verificación de seguridad…');
        widgetId = window.turnstile.render(container, {
            sitekey: container.dataset.sitekey,
            action: container.dataset.action || 'login',
            // El recuadro solo aparece si Cloudflare necesita un clic; el resto verifica en silencio.
            appearance: 'interaction-only',
            theme: 'light',
            // 'flexible' necesita al menos 300 px; en celulares angostos se sale del modal.
            size: container.clientWidth < 300 ? 'compact' : 'flexible',
            callback: () => {
                submit.disabled = false;
                status.textContent = '';
                retry.hidden = true;
            },
            // Cloudflare a veces pide un clic; sin este aviso parece que la página quedó cargando.
            'before-interactive-callback': () => {
                container.style.marginTop = '20px';
                pending('Marcá la casilla de verificación de Cloudflare para continuar.');
            },
            'error-callback': failed,
            'expired-callback': () => pending('La verificación venció. Completando una nueva verificación…'),
            'timeout-callback': () => pending('La verificación agotó el tiempo de espera. Volvé a intentarlo.', true),
            'refresh-expired': 'auto',
            'refresh-timeout': 'auto',
        });
    };

    const start = () => {
        window.clearTimeout(loadingTimer);
        pending('Completando la verificación de seguridad…');
        loadingTimer = window.setTimeout(() => {
            if (widgetId === null) failed();
        }, 15000);
        render();
    };

    const reset = () => {
        window.clearTimeout(loadingTimer);
        if (widgetId !== null) window.turnstile.remove(widgetId);
        widgetId = null;
        container.style.marginTop = '';
        pending('Completando la verificación de seguridad…');
    };

    apiScript?.addEventListener('load', render);
    apiScript?.addEventListener('error', failed);
    retry.addEventListener('click', () => {
        if (!window.turnstile) {
            window.location.reload();
            return;
        }
        reset();
        start();
    });

    form.addEventListener('submit', (event) => {
        if (widgetId === null || window.turnstile.isExpired(widgetId) || !window.turnstile.getResponse(widgetId)) {
            event.preventDefault();
            pending('Completá la verificación de seguridad para ingresar.', true);
        }
    });

    if (dialog) {
        new MutationObserver(() => {
            if (dialog.open) start();
            else reset();
        }).observe(dialog, { attributes: true, attributeFilter: ['open'] });
    }
    window.addEventListener('pageshow', (event) => {
        if (!event.persisted) return;
        reset();
        if (!dialog || dialog.open) start();
    });
    if (!dialog || dialog.open) start();
});

