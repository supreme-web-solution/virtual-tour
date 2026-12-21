# Cloudflare for SaaS: custom domains for Tourverse

How an agency's own domain (for example `www.theiragency.com`) shows its website,
tours and white-label brand over HTTPS, what is configured in Cloudflare and on the
Forge server, and what to check when it breaks.

Written December 2026. Status of each part is marked **verified** (seen working or
confirmed on the server) or **not yet verified**.

---

## 1. What this does

An agency connects a domain in the app. One domain per workspace, used for:

- the agency website (home and its pages `/services`, `/gallery`, `/pricing`, `/about`, `/contact`),
- public tours and videos (`/t/…`, `/v/…`),
- white-label share links.

Where to connect it:

- **Website editor → Connect domain** (a window), or
- **Brand & domain** page.

Both use the same data (`DomainPanel`), so it is the same domain.

```
Visitor
  -> Cloudflare (issues the certificate for the customer's hostname)
    -> Fallback Origin: origin.mytourverse.com (proxied)
      -> Origin Rule rewrites the port to 8444
        -> Forge server, nginx "default_server" on 8444 = the Tourverse site
          -> Laravel, HandleCustomDomain middleware looks up the Host
```

Customers add a CNAME to `sites.mytourverse.com`. Cloudflare keeps the customer's
`Host` header, so Laravel can tell which domain was requested.

---

## 2. This server is shared (important)

The Forge server `whispering-grass` hosts several apps. nginx can have only one
`default_server` per port, and the default site answers every hostname it does not
know, which includes every customer domain.

| Port | default_server | App |
| --- | --- | --- |
| 443 | `app.mapmaticapp.com` | MapMatic (sitemap project) |
| 8443 | `app.socifusion.com` | v2 LinkedIn outreach CRM |
| 8444 | `app.mytourverse.com` | Tourverse (this app) |

Each app gets its own port and its own Cloudflare **Origin Rule**, set in that app's
own zone, which sends customer-domain traffic to that port. A new app on this server
takes the next free port (8445, 8446, …) and does the same steps below.

**Symptom of a missing rule:** a connected domain shows another app's "Page not found"
page. This happened on 21 Dec 2026: `test.mapmaticapp.com` showed MapMatic's 404
(text "This page does not exist", which exists only in MapMatic's code) because
traffic reached port 443, whose default site is MapMatic.

---

## 3. One-time setup (platform owner)

Zone: `mytourverse.com` on Cloudflare. `FORGE_SERVER_IP` is the server's public IP
(Forge, server page).

### 3.1 Cloudflare DNS (zone `mytourverse.com`)

| Type | Name | Content | Proxy |
| --- | --- | --- | --- |
| A | `origin` | `FORGE_SERVER_IP` | Proxied (orange) |
| CNAME | `sites` | `origin.mytourverse.com` | Proxied (orange) |

Leave the existing `app` record as it is.

### 3.2 Cloudflare for SaaS

1. SSL/TLS -> **Custom Hostnames** -> enable. A payment method may be required; the
   Free allowance is about 100 hostnames (check Cloudflare's current limits).
2. **Fallback Origin** = `origin.mytourverse.com`. Wait for status **Active**.
3. SSL/TLS mode **Full**. Not Flexible. Not Full (strict): Cloudflare reaches the
   server with the customer's hostname, which the server certificate does not cover.

### 3.3 API token and zone id

- **Zone ID:** Cloudflare -> `mytourverse.com` -> Overview -> API box (right column) -> copy.
- **API token:** profile icon -> My Profile -> API Tokens -> Create Token -> Custom token.
  Permission **Zone -> SSL and Certificates -> Edit**, Zone Resources **Include ->
  Specific zone -> mytourverse.com**. The token is shown once. Keep it only in Forge.

### 3.4 Forge: certificate for `origin`

Forge -> site `app.mytourverse.com` -> Domains: add `origin.mytourverse.com` as an alias,
then SSL: Let's Encrypt covering it.

### 3.5 Forge: nginx on port 8444 (shared server)

Forge -> site -> **Nginx configuration**. Two `listen` lines were added to the existing
`server` block (everything else is Forge's own and stays):

```nginx
server {
    http2 on;
    listen 443 ssl;
    listen [::]:443 ssl;
    listen 8444 ssl default_server;      # added
    listen [::]:8444 ssl default_server; # added
    server_name app.mytourverse.com;
    ...
}
```

Then:

- **Open the port (easy to forget, causes Cloudflare error 522):** Forge -> Server ->
  Network -> Add rule: name `Cloudflare 8444`, port `8444`, From IP address empty (any),
  type Allow. Same as the existing `Cloudflare 8443` rule. If the droplet has a cloud
  firewall or `ufw` is active, allow TCP 8444 there too.
- `sudo nginx -t && sudo systemctl reload nginx`
- Confirm nginx listens and Tourverse answers on that port, from the server itself:

  ```bash
  sudo ss -tlnp | grep 8444
  curl -k -I https://127.0.0.1:8444/ -H "Host: test.mapmaticapp.com"
  ```

  Expect `LISTEN 0.0.0.0:8444` and `HTTP/2 200` with Laravel cookies (not MapMatic's
  "This page does not exist").
- Check: `sudo grep -Rn "default_server" /etc/nginx/sites-enabled/` must list one
  default per port (443 MapMatic, 8443 socifusion, 8444 mytourverse).
- Forge can rewrite nginx files (certificate renewals, site changes). Re-run the check
  after any such change.
- Never leave `.bak` files inside `sites-enabled` (nginx loads them and reports a
  duplicate default server).

### 3.6 Cloudflare Origin Rule (zone `mytourverse.com`)

Rules -> Origin Rules -> Create rule.

- Custom expression:

  ```text
  (http.host ne "mytourverse.com" and not ends_with(http.host, ".mytourverse.com"))
  ```

- Action: **Destination port -> Rewrite to** `8444`. Leave Host Header, SNI and DNS
  Record on **Preserve** (the rewrite options for those are Enterprise-only and not
  needed). Setting only the name and expression and leaving the port on Preserve does
  nothing. Click **Deploy** (not "Save as draft") and check the rule shows enabled.

Cloudflare does not document that Origin Rules apply to Custom Hostname traffic, but
it **works** (confirmed 21 Dec 2026 for Tourverse, and for the v2 app on port 8443).
Confirm each new setup with one test domain before offering domains to customers.

### 3.7 Environment (Forge -> site -> Environment)

```env
APP_URL=https://app.mytourverse.com
DOMAINS_CNAME_TARGET=sites.mytourverse.com
DOMAINS_APP_HOSTS=app.mytourverse.com,origin.mytourverse.com
CLOUDFLARE_API_TOKEN=<token>
CLOUDFLARE_ZONE_ID=<zone id>
CLOUDFLARE_ORIGIN_HOSTNAME=origin.mytourverse.com
CLOUDFLARE_CUSTOM_ORIGIN=false
```

`CLOUDFLARE_CUSTOM_ORIGIN` stays `false` on the Free plan: turning it on sends
`custom_origin_server` / `custom_origin_sni`, which the Free plan refuses (Cloudflare
error 1456). Traffic uses the Fallback Origin instead.

After changing the environment: `php artisan config:clear` (or `config:cache`) and
restart the queue worker.

The scheduler must run. These commands keep domains current:

- `domains:verify` every 30 minutes (DNS check for pending and failed domains),
- `domains:refresh-cloudflare` (finishes certificates).

### 3.8 Confirm

Admin -> **Cloudflare hostnames** lists the zone's hostnames. While the token and zone id
are missing it says "Cloudflare is not configured". Admin -> **Provider health** also
shows Cloudflare.

---

## 4. What a customer does

1. Open **Connect domain** in the website editor (or Brand & domain), enter a domain,
   for example `www.theiragency.com`. Needs a plan with custom domains.
2. Add the records the window shows at their DNS provider:

   | Type | Name | Value |
   | --- | --- | --- |
   | TXT | `_tour-verify.<host>` | code shown (proves ownership) |
   | CNAME | `<host>` | `sites.mytourverse.com` |
   | TXT | name shown (only if the certificate stays pending) | Cloudflare ownership value |

   If the customer's DNS is also on Cloudflare, set their CNAME to **DNS only** (grey).
3. Click **Check now**. Status: Waiting for DNS -> Verified, setting up the certificate
   -> Connected and secure (HTTPS). Only open the domain once it says secure.

Removing the domain in the app deletes the Cloudflare custom hostname.

---

## 5. How the app serves it

| Piece | Role |
| --- | --- |
| `config/domains.php`, `.env` | CNAME target, app hosts, Cloudflare keys |
| `App\Services\Domains\DomainService` | connect / verify / remove, `forHost()`, `serves()`, app hosts |
| `App\Services\Cloudflare\CloudflareCustomHostnames` | Cloudflare API client |
| `App\Services\Cloudflare\SyncCloudflareHostname` | registers and refreshes the custom hostname, `isLive()` |
| `App\Http\Middleware\HandleCustomDomain` | for a non-app host: unknown host -> 404; verified host serves that workspace only: home (agency website when published, otherwise the tour gallery), website pages, public tours and videos, enquiry form |
| `App\Services\Domains\DomainPanel` | domain, DNS records and plan check for the screens |
| `App\Http\Controllers\BrandController` | store / verify / destroy domain, `domains/tls-check` |
| `resources/js/components/website/DomainDialog.vue` | the connect window in the website editor |
| `resources/js/pages/brand/Index.vue` | the same, on Brand & domain |
| `resources/js/pages/admin/CloudflareHostnames.vue` | admin list, delete orphans |
| `tests/Feature/Domains/CustomDomainTest.php` | covers verification, plan limits, scoping, downgrade, website pages on a domain (DNS and Cloudflare are faked) |

Login, dashboard and every other route stay on `app.mytourverse.com`.

---

## 6. Troubleshooting

| What you see | Cause | Fix |
| --- | --- | --- |
| Another app's "Page not found" on the customer domain | Traffic reached port 443 (MapMatic is default there). Origin Rule missing, in draft, or its port left on Preserve | Section 3.6: expression correct, port rewritten to 8444, deployed and enabled |
| Cloudflare **522 Connection timed out** on the customer domain | The Origin Rule works, but port 8444 is blocked | Section 3.5: Forge firewall rule for 8444 (and cloud firewall / `ufw`) |
| Cloudflare 521 | nginx not listening on 8444 | `sudo ss -tlnp \| grep 8444`, reload nginx |
| TLS error `unrecognized name` | No `default_server` for the port, or wrong port | Section 3.5 |
| Admin page: "Cloudflare is not configured" | `CLOUDFLARE_API_TOKEN` or `CLOUDFLARE_ZONE_ID` missing, config cached | Section 3.7, `config:clear` |
| Domain stays "Waiting for DNS" | Records not published, or wrong name | Check the TXT and CNAME with `dig`; wait up to an hour |
| Cloudflare error 1456 | `CLOUDFLARE_CUSTOM_ORIGIN=true` on the Free plan | Set it to `false` |
| Domain says "does not CNAME to this zone" | CNAME missing or points elsewhere | CNAME to `sites.mytourverse.com` |
| Certificate stays pending | Cloudflare ownership TXT not added | Add the third record the window shows |
| Domain works then shows the platform address | Plan no longer includes custom domains | Upgrade the plan |
| Domain never reaches Tourverse but DNS is right | Hostname is already a custom hostname or DNS name in another Cloudflare zone, such as `test.mapmaticapp.com` (MapMatic's own preview host) | Use a hostname that no other app on the server uses, or remove it from the other app and zone first |

Useful commands:

```bash
sudo grep -Rn "default_server" /etc/nginx/sites-enabled/
dig +short customer.example.com
dig +short sites.mytourverse.com
curl -Ik https://customer.example.com/
```

---

## 7. Adding another app to this server (checklist)

1. Pick the next free port (8445, ...). Note it in the table in section 2.
2. In that app's own Cloudflare zone: DNS `origin` + a CNAME target, Fallback Origin,
   Custom Hostnames enabled, token and zone id (as section 3, with that app's zone).
3. In Forge, add `listen <port> ssl default_server;` (and the IPv6 line) to that app's
   nginx config, allow the port, reload nginx, re-run the `default_server` check.
4. In that app's zone, add the Origin Rule that rewrites the port, using that app's own
   domain in the expression.
5. Set that app's environment, then test with one domain before offering domains to customers.

The v2 app does the same thing for `app.socifusion.com` (port 8443); its notes are in
`v2_linkedin_outreach_crm/docs/white-label.md`. MapMatic's are in
`sitemap/docs/CLOUDFLARE_FOR_SAAS.md` (it is the default on 443, so it needs no Origin Rule).

---

## 8. Order of work, and how to diagnose (do not guess)

Do the steps in this order. Each has a check; do not move on until it passes.

| # | Step | Check |
| --- | --- | --- |
| 1 | DNS `origin`, `sites` (3.1) | `nslookup sites.mytourverse.com` returns Cloudflare IPs |
| 2 | Custom Hostnames on, Fallback Origin Active, SSL Full (3.2) | Fallback Origin shows Active |
| 3 | Token and zone id, environment on Forge (3.3, 3.7) | Admin -> Cloudflare hostnames lists hostnames |
| 4 | `origin.mytourverse.com` alias and certificate in Forge (3.4) | `https://origin.mytourverse.com` has a valid certificate |
| 5 | nginx `listen 8444 ... default_server`, reload (3.5) | `default_server` grep shows one per port |
| 6 | Firewall: allow 8444 (3.5) | `curl` from outside does not time out; 522 gone |
| 7 | Origin Rule, deployed (3.6) | Customer domain no longer shows another app's page |
| 8 | Connect a test domain in the app, add the records | Window shows "Connected and secure (HTTPS)", site opens |

If a customer domain misbehaves, read the error and go straight to its row in section 6:

- **Another app's page** -> request is on port 443: Origin Rule.
- **522** -> rule works, port blocked: firewall.
- **TLS error** -> no default server for the port, or the certificate is not issued yet.
- **Tourverse's own 404** -> the host is not a verified, serving domain: check the window status.

Mistakes made while setting this up on 21 Dec 2026, so they are not repeated:

- Suggested Caddy although the project already uses Cloudflare for SaaS.
- Assumed a single-app server ("make this app the only `default_server`"). This server is
  shared, so each app needs its own port and Origin Rule.
- Tested with `test.mapmaticapp.com`, which is MapMatic's own preview hostname. It works
  once the steps above are done, but it is a poor test name because MapMatic's pages answer
  on it if anything is misconfigured. Prefer a name no other app uses.
- Forgot the firewall rule for the new port (caused 522).
- The "connected" message used to appear before the certificate was live; it now waits.

---

## 9. Status

| Part | State |
| --- | --- |
| App code (connect, verify, Cloudflare sync, website pages on a domain) | Done; automated tests pass with faked DNS and Cloudflare |
| Nginx port 8444, firewall rule, Origin Rule | Done 21 Dec 2026 |
| End-to-end with a real domain | **Verified 21 Dec 2026:** `test.mapmaticapp.com` (CNAME to `sites.mytourverse.com`) serves the Tourverse agency site over HTTPS |
| `origin.mytourverse.com` alias in Forge (step 4) | Not seen done; `origin.mytourverse.com` still shows MapMatic's 404 because nginx has no `server_name` for it |
| Subdomains of the platform domain (`name.mytourverse.com`) | Not built |
