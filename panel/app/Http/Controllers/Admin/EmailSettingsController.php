<?php

namespace App\Http\Controllers\Admin;

use App\Audit\Audit;
use App\Http\Controllers\Controller;
use App\Mail\MailSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/**
 * Settings → Email: how the panel sends password-reset links and codes by email, and a test message.
 */
class EmailSettingsController extends Controller
{
    public function show(Request $request): View
    {
        return view('admin.email', [
            'mail' => MailSettings::current(),
            'overridesEnv' => MailSettings::overridesEnv(),
            'encryptions' => MailSettings::ENCRYPTIONS,
            'testTo' => (string) $request->user()->email,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $smtp = $request->input('mailer') === 'smtp';

        $input = $request->validate([
            'mailer' => ['required', Rule::in(MailSettings::MAILERS)],
            'host' => [Rule::requiredIf($smtp), 'nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9.\-\[\]:]+$/'],
            'port' => [Rule::requiredIf($smtp), 'nullable', 'integer', 'between:1,65535'],
            'encryption' => ['required', Rule::in(array_keys(MailSettings::ENCRYPTIONS))],
            'username' => ['nullable', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:1000'],
            'forget_password' => ['nullable', 'boolean'],
            'from_address' => ['required', 'email', 'max:255'],
            'from_name' => ['required', 'string', 'max:255'],
        ], [
            'host.regex' => 'The host is a name or an address, like smtp.example.com.',
        ]);

        // An empty password field keeps the saved one; "forget" empties it.
        $password = $request->boolean('forget_password') ? '' : (filled($input['password'] ?? null) ? $input['password'] : null);

        MailSettings::save([
            'mailer' => $input['mailer'],
            'host' => $input['host'] ?? null,
            'port' => isset($input['port']) ? (int) $input['port'] : null,
            'encryption' => $input['encryption'],
            'username' => $input['username'] ?? null,
            'password' => $password,
            'from_address' => $input['from_address'],
            'from_name' => $input['from_name'],
        ]);

        // Never the password, nor the user name of the mail server.
        Audit::action('settings.email.updated', null, array_filter([
            'mailer' => $input['mailer'],
            'host' => $input['host'] ?? null,
            'port' => $input['port'] ?? null,
            'encryption' => $input['encryption'],
            'from_address' => $input['from_address'],
            // "password" itself is a key the audit log never keeps
            'password_change' => $password === null ? null : ($password === '' ? 'removed' : 'changed'),
        ], fn ($value) => $value !== null));

        return redirect()->route('email-settings.show')->with('status', $input['mailer'] === 'smtp'
            ? 'Email settings saved. Send a test message to check them.'
            : 'Email settings saved: messages are written to the log, not sent.');
    }

    public function test(Request $request): RedirectResponse
    {
        $input = $request->validate(['to' => ['required', 'email', 'max:255']]);

        try {
            Mail::raw(
                'This is a test message from '.config('app.name').' at '.config('app.url').".\n\n"
                .'If it arrived, password-reset links and codes by email arrive too.',
                fn ($message) => $message->to($input['to'])->subject('Test message from '.config('app.name')),
            );
        } catch (Throwable $e) {
            Audit::action('settings.email.test-failed', null, ['to' => $input['to']]);

            return redirect()->route('email-settings.show')->withInput()
                ->withErrors(['to' => 'The test message was not sent: '.Str::limit(trim($e->getMessage()), 400)]);
        }

        Audit::action('settings.email.tested', null, ['to' => $input['to']]);

        return redirect()->route('email-settings.show')->withInput()->with('status', config('mail.default') === 'log'
            ? 'The test message was written to storage/logs/laravel.log: the panel is set to write messages to the log, not to send them.'
            : "Test message sent to {$input['to']}. If it does not arrive, look in the spam folder, then at the sender address: many servers only send from their own domain.");
    }

    public function destroy(): RedirectResponse
    {
        MailSettings::forget();
        Audit::action('settings.email.reset');

        return redirect()->route('email-settings.show')->with('status', 'The panel follows panel/.env again for email.');
    }
}
