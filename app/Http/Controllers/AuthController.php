<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use App\Services\TurnstileService;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function create()
    {
        if (in_array(Auth::guard('web')->user()?->role, ['super_admin', 'admin', 'editor'], true)) {
            return redirect()->route('admin.dashboard');
        }

        return view('auth.login');
    }

    public function store(Request $request, TurnstileService $turnstile)
    {
        // Compatibilidad con el modal de clientes abierto antes de actualizar el sitio.
        if ($request->input('access') === 'client') {
            return $this->storeClient($request, $turnstile);
        }

        return $this->authenticate($request, $turnstile, false);
    }

    public function storeClient(Request $request, TurnstileService $turnstile)
    {
        return $this->authenticate($request, $turnstile, true);
    }

    private function authenticate(Request $request, TurnstileService $turnstile, bool $clientAccess)
    {
        // Clientes no tienen página de acceso: los errores vuelven al modal de la página pública.
        $failed = fn (array $errors) => ($clientAccess
            ? redirect()->to($this->publicPage($request))->withErrors($errors, 'clientLogin')
            : redirect()->route('login')->withErrors($errors))
            ->onlyInput('login', 'email');

        try {
            $turnstile->validate($request, 'login');
            $data = $request->validate([
                'login' => ['nullable', 'string', 'max:150', 'required_without:email'],
                'email' => ['nullable', 'email', 'required_without:login'],
                'password' => ['required'],
            ]);
        } catch (ValidationException $exception) {
            return $failed($exception->errors());
        }

        $identifier = $data['login'] ?? $data['email'];
        $credentials = [filter_var($identifier, FILTER_VALIDATE_EMAIL) ? 'email' : 'name' => $identifier, 'password' => $data['password']];
        $credentials['is_active'] = true;
        $credentials['role'] = $clientAccess ? 'client' : ['super_admin', 'admin', 'editor'];
        $guard = $clientAccess ? Auth::guard('client') : Auth::guard('web');

        if (! $guard->attempt($credentials, $request->boolean('remember'))) {
            return $failed(['login' => 'Los datos no corresponden a una cuenta habilitada para este acceso.']);
        }
        $request->session()->regenerate();

        // Las cuentas de clientes nunca deben heredar una URL administrativa en
        // "intended". Su destino único es la Zona Clientes.
        if ($clientAccess) {
            return redirect()->route('client.dashboard');
        }

        $intended = $request->session()->pull('url.intended');
        $adminUrl = route('admin.dashboard');

        return redirect(is_string($intended) && ($intended === $adminUrl || str_starts_with($intended, $adminUrl.'/'))
            ? $intended
            : $adminUrl);
    }

    private function publicPage(Request $request): string
    {
        $previous = url()->previous();
        $path = '/'.ltrim((string) parse_url($previous, PHP_URL_PATH), '/');

        return parse_url($previous, PHP_URL_HOST) === $request->getHost() && ! Str::is(['/clientes*', '/admin*'], $path)
            ? $previous
            : route('home');
    }

    public function destroy(Request $request)
    {
        Auth::guard('web')->logout();
        $request->session()->regenerate();
        $request->session()->regenerateToken();

        // El cierre desde el panel debe abandonar por completo la aplicación
        // administrativa. No redirigimos al login, porque se presenta como un
        // modal y deja el panel visible detrás.
        return redirect()->route('home')->with('success', 'Sesión cerrada correctamente.');
    }

    public function destroyClient(Request $request)
    {
        Auth::guard('client')->logout();
        $request->session()->regenerate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('success', 'Sesión de cliente cerrada correctamente.');
    }
}
