# Agency Hub — Implementation Plan

How we build [TOURVERSE_AGENCY_HUB_BLUEPRINT.md](TOURVERSE_AGENCY_HUB_BLUEPRINT.md) on top of the existing app.

**Ground rules**

- **Workspace = agency.** Every new table carries `workspace_id` and is scoped to the current workspace. No new tenant model.
- Reuse what exists: properties, tours, media, brand, custom domains, channel page, leads, analytics, plans/credits, team roles, admin.
- Every phase ships working end to end with tests. Each phase is usable on its own.
- New paid services or packages need approval before they are added (see _Decisions needed_).

---

## Phase 1 — Agency foundation ✅ (done)

Blueprint §2.1, Journey A start.

- `workspaces.mode` (`agency` / `creator`) and `workspaces.onboarded_at`.
- Agency profile on the workspace: target markets, country, city, service areas, currency, business email, phone, WhatsApp, website, tagline.
- Brand gets secondary and accent colours next to the primary colour.
- **Onboarding wizard** at `/onboarding`, shown to the owner of any workspace that hasn't finished it (new sign-ups and every new workspace):
    1. Choose: _Start my virtual tour agency_ or _I just want to create tours_ (standalone creator mode — skips the rest).
    2. Agency name → logo → brand colours → target markets → location & currency → contact details.
    3. Publish: turns on the agency's public page (today's channel page, upgraded to the agency website in Phase 2).
- Existing workspaces are marked as already onboarded, so nobody is interrupted.
- Agency details editable afterwards (Brand page).

## Phase 2 — Agency website (template-driven) ✅ (done)

Blueprint §2.2–2.3.

- `agency_websites` (one per workspace): template, page content (JSON per page), SEO, socials, testimonials, published flag.
- Pages: Home, Services, Portfolio (published tours), Industries, About, Contact (enquiry form → existing leads), Book a Tour (request form).
- 2–3 templates by niche; edit text, banners, colours, fonts from a form — no drag-and-drop.
- Served at `tourverse.com/{agency-name}` (fallback routes, so app pages always win; names that clash with app pages are refused) and on the workspace's custom domain. **Decided: no subdomains for now**; `name.tourverse.com` comes later.
- Built as one page with sections (banner, services, industries, portfolio, about, testimonials, book a tour, contact) that the agency can hide and reorder, rather than separate pages.
- Editor at `/website`: inspector (Content / Design / Settings) plus a live preview with desktop, tablet and phone widths; click a section in the preview to edit it. Enquiries tab lists contact and booking requests, and each one is emailed to the owner.
- Replaces the channel page as the custom domain's home.

## Phase 3 — Services catalogue, prospects and clients ✅ (done)

Blueprint §3.2, §4.2, client management.

- `service_packages`: name, description, price, currency, scenes, hotspots, floor plan, branding, delivery days, hosting months, add-ons. Shown on the agency website's pricing section.
- `prospects`: business details, category, address, phone, website, email, maps link, rating, reviews, `tour_status` (unknown / verified available / verified absent), source + retrieved date, assignee, notes, custom fields, pipeline stage.
- Manual add, CSV import, CSV export, bulk actions, assign to team member.
- `clients` (a won prospect or added directly); client ↔ properties (existing `Property` gets `client_id`).

## Phase 4 — CRM pipeline and AI sales assistant ✅ (done)

Blueprint §3.5, §4.1.

- Pipeline board: New → Contacted → Responded → Qualified → Proposal sent → Negotiation → Won / Lost (drag between stages, using vue-draggable-plus already installed).
- `crm_activities` timeline per prospect/client: notes, calls, messages, stage changes, proposals, projects.
- AI messages (existing OpenAI provider + credits): cold email, WhatsApp, Instagram DM, LinkedIn, call script, follow-up — edit, copy, save to the timeline.
- Copy-and-send outreach first; one-off email send through Resend with unsubscribe/suppression.

## Phase 5 — Business discovery ✅ (done)

Blueprint §3.1.

- `BusinessFinder` contract with a Mindcase implementation (same Google Maps places agent as MapMatic, key `MINDCASE_API_KEY`); searches queued and polled until Mindcase finishes, results reviewed then saved as prospects, de-duplicated by place id.
- Filters: categories, location/radius, rating, review count, has website, open status.
- Charged against a new **prospect search** allowance per plan (admin-managed).

## Phase 6 — Proposals and closing the deal ✅ (done)

Blueprint §4.3–4.4.

- `proposals`: prospect/client, package(s), AI-written overview and scope, deliverables, price, timeline, terms, expiry; public link with Accept / Decline; tracking (viewed, accepted, declined, expired).
- PDF export.
- On accept: prospect → client, `orders` + `invoices` created, `projects` created and assigned.
- **Built:** `/proposals` list and editor (form plus live branded preview), drafted from a prospect or client and a package, "Write with AI" (`CREDITS_PROPOSAL`, default 2), send by email (ProposalMail, Reply-To the sender) or share the link, public page at `/proposal/{token}` with Accept (typed name + agree) / Decline (reason), tracking of opens (team visits not counted), expiry from "valid until", timeline entries, prospect moved to Proposal sent, and an email to the author when answered. Accepting turns the prospect into a client.
- **PDF:** generated on the server with dompdf (`barryvdh/laravel-dompdf`, approved): download from the editor or the public page, and attached to the proposal email. Template: `resources/views/pdf/proposal.blade.php`; the logo is fetched and embedded (remote loading stays off).
- **Moved on:** orders and invoices are Phase 8 (payments), projects are Phase 7; they will start from accepted proposals.

## Phase 7 — Projects, fulfillment and client portal ✅ (done)

Blueprint §4.5–4.6, Journey C.

- `projects`: client, property, tours, assignee, status (Awaiting payment → Awaiting assets → In production → Client review → Revisions → Published → Delivered), deliverables.
- "Request approval" sends the client a preview link; client approves or asks for revisions.
- **Client portal**: a new `client` role scoped to that client's tours, deliverables, invoices, revision requests and new project requests, branded with the agency's brand.
- **Built:** `/projects` (list by stage; one is created when a proposal is accepted, starting at Awaiting payment, or added by hand), project page (status, assignee, property, due date, deliverables with download links, private notes, conversation), "Request approval" by email or shared link, client approve / ask for changes, new project requests, timeline entries and emails to the agency.
- **Portal is a private link, not a login** (changed from the plan): `/portal/{token}` per client, switched on, emailed, replaced or off from the client page. A `client` member role would have passed the workspace membership checks and risked exposing agency data. Draft tours are previewable only while a project is shared; deliverable links appear once Published or Delivered. Anyone holding the link can see it and approve.
- **Moved on:** invoices and hosting renewal in the portal are Phase 8.

## Phase 8 — Recurring revenue ✅ (done)

Blueprint §5.

- `hosting_plans` (agency-defined), `client_subscriptions` per tour or per client, monthly/annual, renewal reminders, grace period, suspend/reactivate (suspended tours show an "unavailable" page).
- `invoices` / `payments` records; revenue dashboard (sales, MRR, outstanding, renewals, by category).
- Collecting money from clients goes through a provider abstraction chosen per agency country — see decisions.

## Phase 9 — Resource centre, admin and metrics ✅ (done)

Blueprint §2.4, §9, §11.

- `agency_resources` managed in /admin (guides, scripts, templates, calculators); agencies copy, edit and download them.
- Admin: agencies list with agency stats, prospect-search usage, website templates, resource content.
- Outcome metrics: activation rate, time to launch, prospects saved, proposal conversion, first paid project, **Time to First Client Revenue**.

**How phases 8 and 9 were built (2026-12-14)**

- One "Invoices" page: invoices, regular payments (hosting) and "How clients pay". `/billing` stays the agency's own platform plan.
- No payment-provider integration. Agencies add their own payment link and bank details, clients pay them directly, and the agency marks the invoice paid. Automatic confirmation by provider webhooks would be a later step.
- `billing:run` (daily) raises renewal invoices 7 days ahead, sends reminders 1 and 7 days after the due date, and pauses unpaid tours only if the agency switched that on.
- Starter resources are inserted by the migration; admins edit them at /admin/resources. Figures are at /admin/agencies.
- Navigation is now Find clients / Clients / Create / My business, the pipeline board sits inside Prospects, and the dashboard shows the next step to a first paid client.

## Later (P1 / P2 from the blueprint)

AI opportunity scoring, website virtual-tour audits, automated outreach campaigns, WhatsApp Business, calendar, advanced reporting, marketplaces, MLS integrations.

---

## Decisions needed before the phase that uses them

| Phase | Decision                                                                                                                                                                             |
| ----- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Later | Agency subdomains (`name.tourverse.com`) need a wildcard DNS record and certificate on the production server. Sites live at `tourverse.com/{name}` and on custom domains until then. |
| 5     | Decided: Mindcase (same account as MapMatic), `MINDCASE_API_KEY`.                                                                                                                    |
| 6     | Decided: dompdf (barryvdh/laravel-dompdf).                                                                                                                                           |
| 8     | Which payment providers agencies can connect to collect from their clients, per country.                                                                                             |
| 4     | Decided for now: outreach email goes from Tourverse's domain under the agency's name, Reply-To the sender. Per-agency sending domains later.                                         |
