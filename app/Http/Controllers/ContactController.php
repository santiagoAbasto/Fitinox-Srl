<?php

namespace App\Http\Controllers;

use App\Models\ContactMessage;
use App\Models\Page;
use App\Models\Setting;
use App\Mail\ContactMessageMail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use App\Services\TurnstileService;

class ContactController extends Controller
{
    public function index()
    {
        return view('contact.index', [
            'page' => Page::where('slug', 'contacto')->where('is_published', true)->firstOrFail(),
            'settings' => Setting::pluck('value', 'key'),
        ]);
    }

    public function store(Request $request, TurnstileService $turnstile)
    {
        $turnstile->validate($request, 'contact');
        $message = ContactMessage::create($request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:180'],
            'phone' => ['required', 'string', 'max:100'],
            'company' => ['nullable', 'string', 'max:150'],
            'message' => ['required', 'string', 'max:3000'],
        ]));
        // The public contact address can be consultasweb@.  Messages from the
        // form must reach the commercial inbox, independently of that setting.
        $recipient = 'ventas@fittinox.com.ar';

        try {
            Mail::to($recipient)->send(new ContactMessageMail($message));
        } catch (\Throwable $exception) {
            // Temporary, password-safe diagnostics for the hosting SMTP setup.
            // Never log the password itself.
            Log::warning('Contact email SMTP delivery failed', [
                'mailer' => config('mail.default'),
                'host' => config('mail.mailers.smtp.host'),
                'port' => config('mail.mailers.smtp.port'),
                'scheme' => config('mail.mailers.smtp.scheme'),
                'username' => config('mail.mailers.smtp.username'),
                'password_length' => strlen((string) config('mail.mailers.smtp.password')),
            ]);
            report($exception);

            return back()->withInput()->with(
                'error',
                'No pudimos enviar tu mensaje por correo en este momento. Intentá nuevamente más tarde.'
            );
        }

        return back()->with('success', 'Tu mensaje fue enviado correctamente. El equipo de FITTINOX se pondrá en contacto.');
    }
}
