<?php

namespace App\Services\Domains;

use App\Enums\Entitlement;
use App\Models\Workspace;
use App\Services\Billing\EntitlementService;
use App\Services\Cloudflare\SyncCloudflareHostname;

/**
 * What the screens that connect a custom domain need to show: the workspace's
 * domain and its progress, the DNS records to add, and whether the plan allows it.
 */
class DomainPanel
{
    public function __construct(
        protected DomainService $domains,
        protected EntitlementService $entitlements,
        protected SyncCloudflareHostname $cloudflare,
    ) {}

    /**
     * @return array{domain: array<string, mixed>|null, dns: array{cname_target: mixed, a_record: mixed}, can_connect: bool}
     */
    public function for(Workspace $workspace): array
    {
        $domain = $workspace->domain;

        return [
            'domain' => $domain === null ? null : [
                'host' => $domain->host,
                'status' => $domain->status,
                'txt_name' => $domain->txtRecordName(),
                'txt_value' => $domain->verification_token,
                'last_error' => $domain->last_error,
                'last_checked_at' => $domain->last_checked_at?->toIso8601String(),
                'verified_at' => $domain->verified_at?->toIso8601String(),
                'is_serving' => $this->domains->serves($domain),
                'url' => $domain->url(),
                'cloudflare' => $this->cloudflare->enabled() ? [
                    'status' => $domain->cloudflare_status,
                    'ssl_status' => $domain->cloudflare_ssl_status,
                    'https_live' => SyncCloudflareHostname::isLive($domain),
                    'ownership_txt_name' => $domain->cloudflare_ownership_txt_name,
                    'ownership_txt_value' => $domain->cloudflare_ownership_txt_value,
                    'errors' => $domain->cloudflare_errors ?? [],
                ] : null,
            ],
            'dns' => [
                'cname_target' => config('domains.cname_target'),
                'a_record' => config('domains.a_record'),
            ],
            'can_connect' => $this->entitlements->allows($workspace->id, Entitlement::CustomDomain),
        ];
    }
}
