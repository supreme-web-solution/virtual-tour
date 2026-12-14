<?php

namespace App\Services\Agency;

use App\Models\Workspace;
use Closure;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Str;

/**
 * An agency's address on the platform: tourverse.com/{address}. The same
 * address names its tour gallery (/c/{address}). Addresses that clash with
 * the app's own pages are never handed out.
 */
class SiteAddress
{
    public const PATTERN = '[a-z0-9][a-z0-9\-]{1,38}[a-z0-9]';

    /**
     * Words kept back on top of the app's own top-level paths.
     *
     * @var list<string>
     */
    public const RESERVED = [
        'about', 'account', 'api', 'app', 'assets', 'blog', 'build', 'contact', 'docs', 'help',
        'home', 'pricing', 'privacy', 'storage', 'support', 'terms', 'tourverse', 'www',
    ];

    /** @var list<string>|null */
    protected ?array $reserved = null;

    public function __construct(protected Router $router) {}

    public function isReserved(string $address): bool
    {
        return in_array(strtolower($address), $this->reserved(), true);
    }

    /**
     * Validation rule: the address must not clash with a page of the app.
     */
    public function rule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && $this->isReserved($value)) {
                $fail(__('That address is taken. Try another one.'));
            }
        };
    }

    /**
     * A free address based on the workspace's name.
     */
    public function uniqueFor(Workspace $workspace): string
    {
        $base = trim(Str::limit(Str::slug($workspace->name), 34, ''), '-') ?: 'agency';
        $base = strlen($base) < 3 || $this->isReserved($base) ? "{$base}-tours" : $base;
        $address = $base;

        for ($attempt = 2; Workspace::where('channel_slug', $address)->whereKeyNot($workspace->id)->exists(); $attempt++) {
            $address = "{$base}-{$attempt}";
        }

        return $address;
    }

    /**
     * @return list<string>
     */
    protected function reserved(): array
    {
        return $this->reserved ??= array_values(collect($this->router->getRoutes()->getRoutes())
            ->reject(fn (Route $route): bool => $route->isFallback)
            ->map(fn (Route $route): string => strtolower(Str::before(ltrim($route->uri(), '/'), '/')))
            ->reject(fn (string $segment): bool => $segment === '' || str_starts_with($segment, '{'))
            ->merge(self::RESERVED)
            ->unique()
            ->all());
    }
}
