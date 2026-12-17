<?php

namespace App\Services\Platform;

use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Settings an administrator can change without touching the server.
 *
 * Saved values are laid over `config()` when the app boots (and before each
 * queued job), so the rest of the code keeps reading config as usual. Anything
 * not saved here keeps the server's own value from .env and the config files.
 * Secrets are encrypted at rest and never sent back to the browser.
 *
 * @phpstan-type Field array{config: string, label: string, type: string, help?: string, options?: array<string, string>, min?: int, max?: int}
 * @phpstan-type Group array{tab: string, title: string, description: string, link?: string, required: bool, testable: bool, fields: array<string, Field>}
 */
class PlatformSettings
{
    protected const CACHE_KEY = 'platform-settings';

    /**
     * What each box is for (shown in a tooltip) and an example of what goes in
     * it, keyed by field name. Kept apart from the field definitions so those
     * stay short.
     *
     * @return array<string, array{info: string, placeholder: string}>
     */
    protected function guidance(): array
    {
        $price = fn (string $info, string $example): array => ['info' => $info, 'placeholder' => $example];

        return [
            'openai_key' => ['info' => 'The secret key from your OpenAI account. It lets the app write text, read photos and enhance them.', 'placeholder' => 'sk-…'],
            'cloudinary_name' => ['info' => 'The name of your Cloudinary account, shown at the top of its dashboard.', 'placeholder' => 'e.g. my-company'],
            'cloudinary_key' => ['info' => 'The API key from Cloudinary, under Settings, API keys.', 'placeholder' => 'e.g. 123456789012345'],
            'cloudinary_secret' => ['info' => 'The API secret that goes with the key above. Keep it private.', 'placeholder' => 'Paste the API secret'],
            'skybox_key' => ['info' => 'Your Skybox API key. It lets the app make 360° rooms from text or photos.', 'placeholder' => 'Paste the Skybox key'],
            'skybox_webhook' => ['info' => 'An optional password Skybox sends back with finished rooms, so the app knows the message is real. Leave empty if unsure.', 'placeholder' => 'Optional'],
            'fal_key' => ['info' => 'Your fal.ai key. It is used for videos, music and 4x photo upscales.', 'placeholder' => 'Paste the fal.ai key'],
            'retell_key' => ['info' => 'Your Retell API key. It runs the AI voice agent for calls. The key needs the webhook badge.', 'placeholder' => 'Paste the Retell key'],
            'zernio_key' => ['info' => 'Your Zernio API key. It supplies the phone numbers calls go out from.', 'placeholder' => 'Paste the Zernio key'],
            'mindcase_key' => ['info' => 'Your Mindcase key. It powers Find businesses.', 'placeholder' => 'Paste the Mindcase key'],
            'cloudflare_token' => ['info' => 'A Cloudflare token allowed to manage custom hostnames for your zone.', 'placeholder' => 'Paste the Cloudflare token'],
            'cloudflare_zone' => ['info' => 'The Zone ID of your domain, found on the Cloudflare overview page.', 'placeholder' => 'e.g. 023e105f4ecef8ad9ca31a8372d0c353'],
            'cloudflare_origin' => ['info' => 'The address agency domains point at. It must already exist in your Cloudflare DNS.', 'placeholder' => 'e.g. app.yourplatform.com'],
            'mail_mailer' => ['info' => 'Send for real once your sending domain is verified. Choose the test option to keep emails in the log only.', 'placeholder' => ''],
            'resend_key' => ['info' => 'The API key from your Resend account. It is used to send every email.', 'placeholder' => 're_…'],
            'mail_from_address' => ['info' => 'The address emails come from. Its domain must be verified in Resend.', 'placeholder' => 'e.g. hello@yourplatform.com'],
            'mail_from_name' => ['info' => 'The name people see as the sender.', 'placeholder' => 'e.g. Tourverse'],
            'plan_checkout' => ['info' => 'When on, agencies can pay for plans by card. When off, you assign plans by hand.', 'placeholder' => ''],
            'plan_stripe_key' => ['info' => 'Your Stripe secret key, from the Stripe dashboard under Developers, API keys.', 'placeholder' => 'sk_live_…'],
            'plan_paypal_id' => ['info' => 'The client ID of your PayPal app, from the PayPal developer dashboard.', 'placeholder' => 'Paste the PayPal client ID'],
            'plan_paypal_secret' => ['info' => 'The client secret that goes with the PayPal client ID.', 'placeholder' => 'Paste the PayPal secret'],
            'credits_photo_analysis' => $price('Credits taken when AI reads a set of photos before building a tour.', 'e.g. 1'),
            'credits_photo_enhance' => $price('Credits taken each time a photo is enhanced.', 'e.g. 3'),
            'credits_photo_upscale' => $price('Credits taken each time a photo is made 4 times larger.', 'e.g. 4'),
            'credits_scene_plan' => $price('Credits taken when AI plans the scenes of a tour from a description.', 'e.g. 1'),
            'credits_text_to_panorama' => $price('Credits taken for each 360° room made from a written description.', 'e.g. 5'),
            'credits_photo_to_panorama' => $price('Credits taken for each 360° room made from a photo.', 'e.g. 5'),
            'credits_video_storyboard' => $price('Credits taken when AI plans the shots of a video.', 'e.g. 1'),
            'credits_video_clip' => $price('Credits taken for every second of video made. A 5 second clip costs five times this.', 'e.g. 2'),
            'credits_music_track' => $price('Credits taken for each music track made.', 'e.g. 3'),
            'credits_listing_extraction' => $price('Credits taken when a listing link is read and its details pulled out.', 'e.g. 1'),
            'credits_sales_message' => $price('Credits taken each time AI writes a sales message.', 'e.g. 1'),
            'credits_proposal' => $price('Credits taken each time AI writes a proposal.', 'e.g. 2'),
            'starter_credits' => ['info' => 'Credits a new account gets when it signs up, before any plan.', 'placeholder' => 'e.g. 20'],
            'daily_email_limit' => ['info' => 'The most sales emails one agency can send in a day. It protects your sending reputation.', 'placeholder' => 'e.g. 50'],
            'max_owned_workspaces' => ['info' => 'How many workspaces one person can create and own.', 'placeholder' => 'e.g. 10'],
        ];
    }

    /**
     * The server's own values for anything currently overridden.
     *
     * @var array<string, mixed>
     */
    protected array $originals = [];

    /**
     * @return array<string, Group>
     */
    public function groups(): array
    {
        $secret = fn (string $config, string $label, string $help = ''): array => ['config' => $config, 'label' => $label, 'type' => 'secret', 'help' => $help];
        $text = fn (string $config, string $label, string $help = ''): array => ['config' => $config, 'label' => $label, 'type' => 'text', 'help' => $help];
        $credits = fn (string $operation, string $label): array => ['config' => "ai.operations.{$operation}.credits", 'label' => $label, 'type' => 'number', 'min' => 0, 'max' => 1000];

        return [
            'openai' => [
                'tab' => 'services',
                'title' => 'OpenAI',
                'description' => 'Writes descriptions, proposals and messages, reads photos and enhances them.',
                'link' => 'https://platform.openai.com/api-keys',
                'required' => true,
                'testable' => true,
                'fields' => ['openai_key' => $secret('services.openai.api_key', 'API key')],
            ],
            'cloudinary' => [
                'tab' => 'services',
                'title' => 'Cloudinary',
                'description' => 'Stores every photo, panorama and video.',
                'link' => 'https://console.cloudinary.com/settings/api-keys',
                'required' => true,
                'testable' => true,
                'fields' => [
                    'cloudinary_name' => $text('services.cloudinary.cloud_name', 'Cloud name'),
                    'cloudinary_key' => $secret('services.cloudinary.api_key', 'API key'),
                    'cloudinary_secret' => $secret('services.cloudinary.api_secret', 'API secret'),
                ],
            ],
            'skybox' => [
                'tab' => 'services',
                'title' => 'Skybox (Blockade Labs)',
                'description' => 'Creates 360° rooms from a description or a photo.',
                'link' => 'https://skybox.blockadelabs.com/api-membership',
                'required' => true,
                'testable' => true,
                'fields' => [
                    'skybox_key' => $secret('services.skybox.api_key', 'API key'),
                    'skybox_model_4' => ['config' => 'ai.providers.skybox.model_4', 'label' => 'Photo-to-360 (Skybox Model 4)', 'type' => 'toggle', 'help' => 'On by default. Turn off only if your Skybox plan does not include Model 4. Photos are then used as they are.'],
                    'skybox_webhook' => $secret('services.skybox.webhook_secret', 'Webhook secret (optional)'),
                ],
            ],
            'fal' => [
                'tab' => 'services',
                'title' => 'fal.ai',
                'description' => 'Makes videos, music and 4x photo upscales.',
                'link' => 'https://fal.ai/dashboard/keys',
                'required' => true,
                'testable' => true,
                'fields' => ['fal_key' => $secret('services.fal.key', 'API key')],
            ],
            'mindcase' => [
                'tab' => 'services',
                'title' => 'Mindcase',
                'description' => 'Powers "Find businesses", so agencies can find new clients.',
                'link' => 'https://mindcase.co',
                'required' => true,
                'testable' => true,
                'fields' => ['mindcase_key' => $secret('services.mindcase.key', 'API key')],
            ],
            'retell' => [
                'tab' => 'services',
                'title' => 'Retell (AI calling)',
                'description' => 'Runs the AI voice agent that phones prospects.',
                'link' => 'https://dashboard.retellai.com',
                'required' => false,
                'testable' => true,
                'fields' => ['retell_key' => $secret('ai_calling.retell.api_key', 'API key', 'Use a key that has the webhook badge.')],
            ],
            'zernio' => [
                'tab' => 'services',
                'title' => 'Zernio (calling numbers)',
                'description' => 'Supplies the phone numbers AI calls go out from.',
                'link' => 'https://zernio.com',
                'required' => false,
                'testable' => true,
                'fields' => ['zernio_key' => $secret('ai_calling.zernio.api_key', 'API key')],
            ],
            'google' => [
                'tab' => 'services',
                'title' => 'Google Street View',
                'description' => 'Lets people publish their own real 360° photos to Google Maps.',
                'link' => 'https://console.cloud.google.com/apis/credentials',
                'required' => false,
                'testable' => false,
                'fields' => [
                    'google_client_id' => $text('services.google.client_id', 'OAuth client ID'),
                    'google_client_secret' => $secret('services.google.client_secret', 'OAuth client secret'),
                ],
            ],
            'cloudflare' => [
                'tab' => 'services',
                'title' => 'Cloudflare custom domains',
                'description' => 'Lets agencies use their own web address.',
                'link' => 'https://dash.cloudflare.com',
                'required' => false,
                'testable' => true,
                'fields' => [
                    'cloudflare_token' => $secret('services.cloudflare.api_token', 'API token'),
                    'cloudflare_zone' => $text('services.cloudflare.zone_id', 'Zone ID'),
                    'cloudflare_origin' => $text('services.cloudflare.origin_hostname', 'Fallback origin hostname'),
                ],
            ],
            'resend' => [
                'tab' => 'email',
                'title' => 'Email sending',
                'description' => 'Invoices, proposals, invitations and password resets are all sent with this.',
                'link' => 'https://resend.com/api-keys',
                'required' => true,
                'testable' => true,
                'fields' => [
                    'mail_mailer' => ['config' => 'mail.default', 'label' => 'How emails are sent', 'type' => 'select', 'options' => ['resend' => 'Send for real, with Resend', 'log' => 'Do not send (write to the log, for testing)']],
                    'resend_key' => $secret('services.resend.key', 'Resend API key'),
                    'mail_from_address' => ['config' => 'mail.from.address', 'label' => 'Send from this address', 'type' => 'email', 'help' => 'The domain after @ must be verified in Resend.'],
                    'mail_from_name' => $text('mail.from.name', 'Sender name'),
                ],
            ],
            'plan_payments' => [
                'tab' => 'payments',
                'title' => 'Plan payments',
                'description' => 'Lets agencies subscribe to their Tourverse plan by card, charged every month. Switch it off and plans are assigned by hand, exactly as before.',
                'link' => 'https://dashboard.stripe.com/apikeys',
                'required' => false,
                'testable' => true,
                'fields' => [
                    'plan_checkout' => ['config' => 'plans.checkout.enabled', 'label' => 'Let agencies pay for plans online', 'type' => 'toggle', 'help' => 'Needs a Stripe key or PayPal keys below. Plans you assign by hand keep working either way.'],
                    'plan_trial_days' => ['config' => 'plans.checkout.trial_days', 'label' => 'Free trial (days)', 'type' => 'number', 'min' => 0, 'max' => 365, 'help' => 'Free days before the first charge, once per workspace. 0 means no trial.'],
                    'plan_trial_credits' => ['config' => 'plans.checkout.trial_credits', 'label' => 'AI credits during a free trial', 'type' => 'number', 'min' => 0, 'max' => 100000],
                    'plan_grace_days' => ['config' => 'plans.checkout.grace_days', 'label' => 'Grace period (days)', 'type' => 'number', 'min' => 0, 'max' => 60, 'help' => 'How long the plan stays on after a monthly payment fails.'],
                    'plan_stripe_key' => $secret('services.plan_payments.stripe.secret_key', 'Stripe secret key', 'Starts with sk_live_ (or sk_test_ while testing).'),
                    'plan_paypal_id' => $text('services.plan_payments.paypal.client_id', 'PayPal client ID'),
                    'plan_paypal_secret' => $secret('services.plan_payments.paypal.client_secret', 'PayPal client secret'),
                ],
            ],
            'credits' => [
                'tab' => 'limits',
                'title' => 'AI credit prices',
                'description' => 'How many credits each AI action costs. Each plan gives a number of credits every month.',
                'required' => false,
                'testable' => false,
                'fields' => [
                    'credits_photo_analysis' => $credits('photo_analysis', 'Analyse photos'),
                    'credits_photo_enhance' => $credits('photo_enhance', 'Enhance a photo'),
                    'credits_photo_upscale' => $credits('photo_upscale', 'Upscale a photo (4x)'),
                    'credits_scene_plan' => $credits('scene_plan', 'Plan a tour'),
                    'credits_text_to_panorama' => $credits('text_to_panorama', '360° room from text'),
                    'credits_photo_to_panorama' => $credits('photo_to_panorama', '360° room from a photo'),
                    'credits_video_storyboard' => $credits('video_storyboard', 'Video storyboard'),
                    'credits_video_clip' => ['config' => 'ai.operations.video_clip.credits_per_second', 'label' => 'Video, per second', 'type' => 'decimal', 'min' => 0, 'max' => 1000],
                    'credits_music_track' => $credits('music_track', 'Music track'),
                    'credits_listing_extraction' => $credits('listing_extraction', 'Import a listing'),
                    'credits_sales_message' => $credits('sales_message', 'Write a sales message'),
                    'credits_proposal' => $credits('proposal', 'Write a proposal'),
                ],
            ],
            'limits' => [
                'tab' => 'limits',
                'title' => 'General limits',
                'description' => 'Safety limits for every account, whatever plan it is on.',
                'required' => false,
                'testable' => false,
                'fields' => [
                    'starter_credits' => ['config' => 'ai.credits.starter_balance', 'label' => 'Free credits for a new account', 'type' => 'number', 'min' => 0, 'max' => 100000],
                    'daily_email_limit' => ['config' => 'agency.outreach.daily_email_limit', 'label' => 'Sales emails per agency per day', 'type' => 'number', 'min' => 0, 'max' => 10000],
                    'max_owned_workspaces' => ['config' => 'workspaces.max_owned', 'label' => 'Workspaces one person can own', 'type' => 'number', 'min' => 1, 'max' => 1000],
                ],
            ],
        ];
    }

    /**
     * Lay the saved values over the running configuration.
     */
    public function apply(): void
    {
        // A missing table or unreachable database must never stop the app booting.
        $stored = rescue(fn (): array => $this->stored(), [], false);
        $mailChanged = false;

        foreach ($this->fields() as $name => $field) {
            $path = $field['config'];
            $value = isset($stored[$name]) ? $this->decode($field, $stored[$name]) : null;

            if ($value !== null) {
                if (! array_key_exists($path, $this->originals)) {
                    $this->originals[$path] = config($path);
                }
            } elseif (array_key_exists($path, $this->originals)) {
                $value = $this->originals[$path];
                unset($this->originals[$path]);
            } else {
                continue;
            }

            if (config($path) !== $value) {
                config([$path => $value]);
                $mailChanged = $mailChanged || str_starts_with($path, 'mail.') || $path === 'services.resend.key';
            }
        }

        if ($mailChanged && app()->resolved('mail.manager')) {
            app('mail.manager')->forgetMailers();
        }
    }

    /**
     * Save one group. An empty secret keeps the current one; any other empty
     * value goes back to the server's own setting.
     *
     * @param  array<string, mixed>  $input
     */
    public function save(string $group, array $input): void
    {
        DB::transaction(function () use ($group, $input): void {
            foreach ($this->groups()[$group]['fields'] as $name => $field) {
                if (! array_key_exists($name, $input)) {
                    continue;
                }

                $value = $input[$name];

                if ($field['type'] === 'secret') {
                    if (filled($value)) {
                        $this->put($name, Crypt::encryptString(trim((string) $value)));
                    }

                    continue;
                }

                $original = array_key_exists($field['config'], $this->originals) ? $this->originals[$field['config']] : config($field['config']);

                if ($value === null || $value === '' || $this->same($field, $value, $original)) {
                    PlatformSetting::where('key', $name)->delete();
                } else {
                    $this->put($name, is_bool($value) ? ($value ? '1' : '0') : trim((string) $value));
                }
            }
        });

        $this->refresh();
    }

    /**
     * Remove everything saved for a group, going back to the server's values.
     */
    public function forget(string $group): void
    {
        PlatformSetting::whereIn('key', array_keys($this->groups()[$group]['fields']))->delete();
        $this->refresh();
    }

    /**
     * Everything the admin page needs. Secrets are reduced to "is it set" and
     * their last four characters.
     *
     * @return list<array<string, mixed>>
     */
    public function forAdmin(): array
    {
        $stored = rescue(fn (): array => $this->stored(), [], false);
        $groups = [];
        $guidance = $this->guidance();

        foreach ($this->groups() as $id => $group) {
            $fields = [];

            foreach ($group['fields'] as $name => $field) {
                $current = config($field['config']);
                $secret = $field['type'] === 'secret';

                $fields[] = [
                    'name' => $name,
                    'label' => $field['label'],
                    'type' => $field['type'],
                    'help' => $field['help'] ?? '',
                    'info' => $guidance[$name]['info'] ?? '',
                    'placeholder' => $guidance[$name]['placeholder'] ?? '',
                    'options' => collect($field['options'] ?? [])->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values()->all(),
                    'value' => $secret ? '' : ($field['type'] === 'toggle' ? (bool) $current : (string) ($current ?? '')),
                    'hint' => $secret && filled($current) ? '••••'.substr((string) $current, -4) : null,
                ];
            }

            $groups[] = [
                'id' => $id,
                'tab' => $group['tab'],
                'title' => $group['title'],
                'description' => $group['description'],
                'link' => $group['link'] ?? null,
                'required' => $group['required'],
                'testable' => $group['testable'],
                'connected' => $this->connected($id),
                'saved_here' => array_intersect_key($stored, $group['fields']) !== [],
                'fields' => $fields,
            ];
        }

        return $groups;
    }

    /**
     * Whether a group has what it needs to work (not whether the keys are right).
     */
    public function connected(string $group): bool
    {
        return match ($group) {
            'resend' => config('mail.default') !== 'log'
                && filled(config('mail.from.address'))
                && ! str_ends_with((string) config('mail.from.address'), '@example.com')
                && (config('mail.default') !== 'resend' || filled(config('services.resend.key'))),
            'plan_payments' => filled(config('services.plan_payments.stripe.secret_key'))
                || (filled(config('services.plan_payments.paypal.client_id')) && filled(config('services.plan_payments.paypal.client_secret'))),
            'skybox' => filled(config('services.skybox.api_key')),
            'cloudflare' => filled(config('services.cloudflare.api_token')) && filled(config('services.cloudflare.zone_id')),
            default => collect($this->groups()[$group]['fields'])->every(fn (array $field): bool => filled(config($field['config']))),
        };
    }

    /**
     * @return array<string, Field>
     */
    public function fields(): array
    {
        return array_merge(...array_column($this->groups(), 'fields'));
    }

    /**
     * @return array<string, string>
     */
    protected function stored(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, fn (): array => PlatformSetting::pluck('value', 'key')->all());
    }

    protected function put(string $name, string $value): void
    {
        PlatformSetting::updateOrCreate(['key' => $name], ['value' => $value]);
    }

    protected function refresh(): void
    {
        Cache::forget(self::CACHE_KEY);
        Cache::forget('skybox:style-families');
        $this->apply();
    }

    /**
     * @param  Field  $field
     */
    protected function decode(array $field, string $value): string|int|float|bool|null
    {
        return match ($field['type']) {
            // Unreadable after an APP_KEY change: fall back to the server's value.
            'secret' => rescue(fn (): string => Crypt::decryptString($value), null, false),
            'number' => (int) $value,
            'decimal' => (float) $value,
            'toggle' => $value === '1',
            default => $value,
        };
    }

    /**
     * @param  Field  $field
     */
    protected function same(array $field, mixed $value, mixed $original): bool
    {
        return match ($field['type']) {
            'number', 'decimal' => (float) $value === (float) $original,
            'toggle' => (bool) $value === (bool) $original,
            default => (string) $value === (string) $original,
        };
    }
}
