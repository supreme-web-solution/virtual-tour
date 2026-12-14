<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Services\Platform\ConnectionTester;
use App\Services\Platform\PlatformSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Setting the platform up from the browser: service keys, email, credit prices.
 */
class SettingsController extends Controller
{
    public function __construct(protected PlatformSettings $settings) {}

    public function index(): Response
    {
        return Inertia::render('admin/Settings', [
            'groups' => $this->settings->forAdmin(),
            'hasPlans' => Plan::where('is_active', true)->where('is_default', true)->exists(),
            'adminEmail' => request()->user()?->email,
        ]);
    }

    public function update(Request $request, string $group): RedirectResponse
    {
        $definition = $this->definition($group);
        $rules = [];

        foreach ($definition['fields'] as $name => $field) {
            $rules[$name] = match ($field['type']) {
                'number' => ['nullable', 'integer', 'min:'.($field['min'] ?? 0), 'max:'.($field['max'] ?? 1000000)],
                'decimal' => ['nullable', 'numeric', 'min:'.($field['min'] ?? 0), 'max:'.($field['max'] ?? 1000000)],
                'toggle' => ['boolean'],
                'email' => ['nullable', 'email', 'max:190'],
                'select' => ['nullable', Rule::in(array_keys($field['options'] ?? []))],
                default => ['nullable', 'string', 'max:500'],
            };
        }

        $attributes = array_map(fn (array $field): string => strtolower($field['label']), $definition['fields']);

        $this->settings->save($group, $request->validate($rules, [], $attributes));

        return $this->done(__(':name saved.', ['name' => $definition['title']]));
    }

    public function destroy(string $group): RedirectResponse
    {
        $definition = $this->definition($group);
        $this->settings->forget($group);

        return $this->done(__(':name is back to the server settings.', ['name' => $definition['title']]));
    }

    public function test(ConnectionTester $tester, string $group): RedirectResponse
    {
        $definition = $this->definition($group);
        abort_unless($definition['testable'], 404);

        $result = $tester->test($group);
        Inertia::flash('toast', ['type' => $result['ok'] ? 'success' : 'error', 'message' => $definition['title'].': '.$result['message']]);

        return back();
    }

    /**
     * Sends only to the administrator who asked.
     */
    public function testEmail(Request $request): RedirectResponse
    {
        $to = (string) $request->user()?->email;

        try {
            Mail::raw(__('This is a test email from :app. Email sending works.', ['app' => config('app.name')]), function ($message) use ($to): void {
                $message->to($to)->subject(__('Test email from :app', ['app' => config('app.name')]));
            });
        } catch (Throwable $exception) {
            report($exception);
            Inertia::flash('toast', ['type' => 'error', 'message' => __('The email could not be sent. Check the key and that your sending domain is verified, then try again.')]);

            return back();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => config('mail.default') === 'log'
            ? __('Written to the log only: choose "Send for real" to send emails.')
            : __('Test email sent to :email.', ['email' => $to])]);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    protected function definition(string $group): array
    {
        return $this->settings->groups()[$group] ?? abort(404);
    }

    protected function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('admin.settings.index');
    }
}
