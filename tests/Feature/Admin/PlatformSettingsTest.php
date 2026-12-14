<?php

use App\Models\PlatformSetting;
use App\Models\User;
use App\Services\Platform\PlatformSettings;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['services.openai.api_key' => null, 'ai.operations.proposal.credits' => 2]);
    $this->admin = User::factory()->withWorkspace()->create();
    $this->admin->forceFill(['is_admin' => true])->save();
    $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()]);
});

test('only an admin who has confirmed their password reaches the settings', function () {
    $this->withSession(['auth.password_confirmed_at' => 0])
        ->get(route('admin.settings.index'))->assertRedirect(route('password.confirm'));

    $this->actingAs(User::factory()->withWorkspace()->create())->withSession(['auth.password_confirmed_at' => time()])
        ->put(route('admin.settings.update', 'openai'), ['openai_key' => 'sk-intruder'])->assertForbidden();

    expect(PlatformSetting::count())->toBe(0);
});

test('a saved key is used by the app, encrypted, and never sent back to the browser', function () {
    $this->put(route('admin.settings.update', 'openai'), ['openai_key' => 'sk-test-abcdef123456'])
        ->assertRedirect(route('admin.settings.index'));

    expect(config('services.openai.api_key'))->toBe('sk-test-abcdef123456')
        ->and(PlatformSetting::where('key', 'openai_key')->value('value'))->not->toContain('abcdef');

    $this->get(route('admin.settings.index'))
        ->assertDontSee('sk-test-abcdef123456')
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Settings')
            ->where('groups.0.id', 'openai')
            ->where('groups.0.connected', true)
            ->where('groups.0.fields.0.value', '')
            ->where('groups.0.fields.0.hint', '••••3456'));
});

test('an empty key box keeps the saved key, and removing it goes back to the server value', function () {
    $this->put(route('admin.settings.update', 'openai'), ['openai_key' => 'sk-test-first0000']);
    $this->put(route('admin.settings.update', 'openai'), ['openai_key' => '']);

    expect(config('services.openai.api_key'))->toBe('sk-test-first0000');

    $this->delete(route('admin.settings.destroy', 'openai'));

    expect(config('services.openai.api_key'))->toBeNull()
        ->and(PlatformSetting::count())->toBe(0);
});

test('credit prices can be changed, and values matching the server are not pinned', function () {
    $this->put(route('admin.settings.update', 'credits'), ['credits_proposal' => 7, 'credits_scene_plan' => config('ai.operations.scene_plan.credits')])
        ->assertSessionHasNoErrors();

    expect(config('ai.operations.proposal.credits'))->toBe(7)
        ->and(PlatformSetting::pluck('key')->all())->toBe(['credits_proposal']);

    // A fresh boot lays the saved price over the server's again.
    config(['ai.operations.proposal.credits' => 2]);
    (new PlatformSettings)->apply();

    expect(config('ai.operations.proposal.credits'))->toBe(7);

    $this->put(route('admin.settings.update', 'credits'), ['credits_proposal' => -1])->assertSessionHasErrors('credits_proposal');
});

test('testing a connection reports a rejected key without repeating it', function (int $status, string $type) {
    config(['services.openai.api_key' => 'sk-test-secret999']);
    Http::fake(['api.openai.com/*' => Http::response(['error' => ['message' => 'Incorrect key sk-test-secret999']], $status)]);

    $this->post(route('admin.settings.test', 'openai'))->assertRedirect();

    $toast = session('inertia.flash_data.toast');

    expect($toast['type'])->toBe($type)
        ->and($toast['message'])->not->toContain('secret999');
})->with([
    'rejected' => [401, 'error'],
    'accepted' => [200, 'success'],
]);

test('the test email goes only to the admin who asked', function () {
    $this->post(route('admin.settings.test-email'))->assertRedirect();

    $messages = app('mail.manager')->mailer()->getSymfonyTransport()->messages();

    expect($messages)->toHaveCount(1)
        ->and($messages->first()->getEnvelope()->getRecipients()[0]->getAddress())->toBe($this->admin->email);
});
