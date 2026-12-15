# Tourverse: Agency Launch & Client Acquisition Blueprint

> Additional features and flows to add to Tourverse (formerly "Virtual Tour Platform").
> This layer is built **on top of** the existing virtual tour software — it is not a rebuild.

---

## 0. Why we are building this (read first)

### The positioning

**We are not selling virtual tour software. We are selling a shortcut to launching a virtual tour agency.**

The goal is to turn Tourverse from a _virtual tour creation platform_ into a **Virtual Tour Agency Operating System**. A customer should be able to:

1. **Launch** their own branded virtual tour agency using Tourverse.
2. **Find, approach, convert and manage** businesses that will pay them for virtual tour services.

The new product layer is called the **Tourverse Agency Hub**.

### The lesson from MapMatic

MapMatic (`supreme-web-solution/sitemap`) was a client-acquisition tool for web agencies: _find a local business on Google Maps → build it a website → show the owner a preview → close the deal._

From management:

> Mapmatic didn't do well because it was a web design software — as a matter of fact they have bought tons of that already.
>
> So borrowing the same concept, we aren't giving them virtual tour software but a shortcut to launch a virtual tour agency.

What this means for the product:

- The buyer already owns plenty of "tools". Another tool is not what they want.
- What they want is **an income**: a business they can launch quickly, clients to sell to, and a way to get paid.
- So every screen should move the user closer to **their first paying client**, not just closer to "a finished tour".
- MapMatic's prospecting idea (Google Maps lead finding, a preview to show the prospect, closing the deal) is reused — but the outcome we sell is **"your own agency, with clients"**, and the virtual tour engine is how they deliver.

### Product philosophy

> A new user should be able to register, launch a branded agency, identify potential clients, generate a sales proposal, close a deal, create the virtual tour and deliver it **without leaving Tourverse**.

### Key product decision

Make the **Agency Hub the default onboarding experience**, but keep a simpler **standalone tour-creator mode** for customers who only want to make tours. This keeps the existing market while opening the bigger agency opportunity.

---

## 1. Product architecture

The existing virtual tour engine stays the foundation. Four new modules sit around it:

| Layer                                     | Contents                                                                        |
| ----------------------------------------- | ------------------------------------------------------------------------------- |
| **1. Agency Hub**                         | Branding, website, business profile, white-label settings                       |
| **2. Client Acquisition**                 | Business discovery, prospecting, AI sales, CRM                                  |
| **3. Sales & Fulfillment**                | Proposals, quotations, orders, projects, delivery                               |
| **4. Revenue Management**                 | Client billing, hosting plans, renewals, reporting                              |
| **Existing Virtual Tour Engine** (retain) | Panorama uploads, tour editor, hotspots, publishing, embeds, hosting, analytics |

The four new modules must share the existing user, workspace, property, publishing and billing infrastructure wherever possible. **Avoid building duplicate systems.**

### 1.1 What Tourverse already has (map to this, don't duplicate)

| Blueprint concept               | Existing Tourverse piece                                                                 |
| ------------------------------- | ---------------------------------------------------------------------------------------- |
| Agency (tenant)                 | `Workspace` — already the multi-tenant boundary for tours, media, properties             |
| Agency members & roles          | `WorkspaceMember`, `WorkspaceInvitation`, `WorkspaceRole` (owner, admin, editor, viewer) |
| Agency branding                 | Brand page (`BrandController`), per-tour branding settings                               |
| Agency custom domain            | `WorkspaceDomain` + Cloudflare for SaaS custom hostnames                                 |
| Agency public website (seed)    | Channel / showcase pages (`ChannelController`, `DomainShowcaseController`)               |
| Properties / business locations | `Property`, `PropertyImport` (listing link import)                                       |
| Virtual tours                   | `VirtualTour`, `TourScene`, `TourHotspot`, `TourFloorplan`                               |
| Enquiries from tours            | `TourLead` (contact form on public tours)                                                |
| Tour analytics                  | `TourVisit`, `TourEvent`, Analytics pages and exports                                    |
| Real-estate distribution        | MLS-ready (unbranded) links, embeds, Street View publishing                              |
| Platform plans & limits         | `Plan`, `Subscription`, entitlements, `CreditWallet` / credits                           |
| Admin                           | `Admin` controllers (platform dashboard)                                                 |
| Team notes                      | `Comment` on properties                                                                  |

---

## 2. Module One: Agency Hub

**Objective:** every Tourverse subscriber can launch a branded virtual tour business without a developer, designer or website agency.

### 2.1 Agency onboarding wizard

After registration, don't drop the user on the ordinary dashboard. Take them through **"Launch your virtual tour agency"**:

1. **Agency name** — e.g. Elite Virtual Tours, Vista Property Experiences.
2. **Logo** — PNG, JPG, SVG.
3. **Brand colours** — primary, secondary, accent.
4. **Target market** — real estate, hotels, restaurants, commercial property, schools, automotive, other.
5. **Business location** — country, city, service areas, operating currency.
6. **Contact information** — business email, phone, WhatsApp, website.
7. **Publish agency website** — generated from the information above.

### 2.2 White-label agency website

Every user automatically gets a public agency website, e.g. `elitevirtualtours.tourverse.com`, and can connect their own domain, e.g. `www.elitevirtualtours.com`.

Pre-designed templates per niche. Required pages:

| Page        | Purpose                          |
| ----------- | -------------------------------- |
| Home        | Introduce the agency             |
| Services    | Explain virtual tour services    |
| Portfolio   | Display completed tours          |
| Industries  | Target business categories       |
| About       | Agency information               |
| Contact     | Enquiry form and contact details |
| Book a Tour | Client booking / request form    |

### 2.3 Website customisation

Users can: edit text and headlines; upload logos and banners; change colours and fonts; add portfolio projects, testimonials and pricing packages; add contact info, social links and WhatsApp buttons; connect custom domains; set SEO titles and descriptions.

> **Important:** build a **template-driven** website builder, **not** a drag-and-drop builder. Drag-and-drop would massively expand development time — and it is exactly the "web design software" trap MapMatic fell into.

### 2.4 Agency business resources

A resource centre of ready-to-use, **editable and downloadable** materials:

- Virtual tour agency launch guide
- Pricing calculator
- Client acquisition playbook
- Cold email templates
- WhatsApp sales scripts
- Phone call scripts
- Proposal templates
- Service agreement templates
- Client onboarding checklist
- Photography and equipment guide
- Sales objection handling guide
- Real estate virtual tour sales guide
- Hotel virtual tour sales guide

---

## 3. Module Two: Client Acquisition Centre

**Highest-priority new module.** Help users find businesses that need virtual tours and convert them into paying customers. This is what makes Tourverse worth more than ordinary virtual tour software.

### 3.1 Business Opportunity Finder

Search for prospective clients using Google Maps/Places or another compliant business data provider (MapMatic used a `LeadFinder` contract so the provider can be swapped — reuse that pattern).

| Filter                           | Examples                                       |
| -------------------------------- | ---------------------------------------------- |
| Business category (multi-select) | Hotels, real estate agencies, restaurants      |
| Location                         | City, state, country, radius                   |
| Rating                           | 1–5 stars                                      |
| Number of reviews                | Min / max                                      |
| Website availability             | With / without website                         |
| Business status                  | Open / closed                                  |
| Virtual tour status              | Unknown / verified available / verified absent |
| Business size                    | Where reliable data exists                     |

Example: _Hotels in Austin, no verified virtual tour, has a website, more than 20 reviews._

### 3.2 Prospect database

Search results are saved into the user's prospect database. Each record holds: business name, category, address, city, country, phone, website, email (only where legally and reliably sourced), Google Maps link, rating, review count, photos (where licensing permits), verified virtual tour URL, **source and date of retrieval**.

Users can: save individually or in bulk, export to CSV, add to campaigns, assign to team members, add notes and custom fields.

> **Developer requirement:** never label a business as "no virtual tour" just because a provider returned no tour URL. Use **three states: verified available, verified absent, unknown.** Tour detection is an opportunity _signal_, not a fact.

### 3.3 AI opportunity scoring

Score each prospect (e.g. _Oceanview Hotel — High opportunity, 87/100_) and **explain why**:

- No verified virtual tour
- Attractive physical premises
- Multiple rooms or locations
- Strong online presence / high review activity
- High-value property inventory
- Existing investment in digital marketing
- Potential for recurring tour hosting

Weights must be configurable and based on available evidence. **Never claim the score predicts whether a business will buy** — it is a prioritisation tool.

### 3.4 AI website & virtual tour audit

User enters a business website URL; Tourverse produces a **Virtual Tour Opportunity Report** showing: whether virtual tours are displayed, whether property images and galleries exist, whether there are booking/enquiry options, visual-presentation opportunities, and the benefits of adding an interactive tour.

Example — _Grand Palace Hotel_: website quality **Good**, property photography **Available**, interactive virtual tour **Not detected**, booking enquiry system **Available**. AI recommendation: _"An interactive tour showcasing the hotel's rooms, restaurant and leisure facilities could improve how prospective guests explore the property before booking."_

The audit must distinguish **genuinely absent** from **couldn't detect**.

### 3.5 AI sales assistant

For a selected prospect, buttons to generate: cold email, WhatsApp message, Instagram DM, LinkedIn message, phone call script, follow-up message.

Uses the prospect's data and audit results — e.g. for a Miami hotel: a personalised introduction, why virtual tours help hotels, a suggested package, a call to action for a demo, and follow-ups. Output can be edited, copied and saved.

### 3.6 Outreach campaign manager

Create campaigns, select saved prospects, choose email or manual WhatsApp/DM outreach, write templates with prospect-field personalisation, schedule follow-ups, track contact status and (where integrations allow) replies, manage unsubscribes and suppression.

Statuses: **Not contacted → Contacted → Replied → Interested → Proposal sent → Won / Lost**

> First release: **copy-and-send outreach plus email integration.** Bulk automated outreach only later, with proper provider integration, authentication, consent, sending limits and compliance controls.

---

## 4. Module Three: Sales & Fulfillment Centre

**Objective:** turn prospects into customers and deliver professionally, connected directly to the existing tour engine.

### 4.1 CRM pipeline

Built-in CRM for every agency, with a pipeline summary (e.g. 48 new prospects, 16 contacted, 7 interested, 3 proposals sent).

Stages: **1 New prospect → 2 Contacted → 3 Responded → 4 Qualified → 5 Proposal sent → 6 Negotiation → 7 Won → 8 Lost**

Every prospect has a full **activity timeline**: messages, notes, calls, proposals, project history.

### 4.2 Service & pricing catalogue

Agencies create their own packages (examples only, not Tourverse pricing):

| Package                      | Example price |
| ---------------------------- | ------------- |
| Basic property tour          | $149          |
| Premium property tour        | $299          |
| Luxury property experience   | $499          |
| Hotel virtual tour           | Custom        |
| Multi-location business tour | Custom        |

Each package: name, description, price, number of scenes, number of hotspots, floor plan included, branding options, delivery time, hosting duration, optional add-ons.

### 4.3 AI proposal generator

Pick a prospect and a package → Tourverse writes a professional proposal with: agency logo and branding, client details, project overview, recommended solution, scope of work, deliverables, price, timeline, payment terms, **Accept** button.

Export as PDF and share via a public link. Tracking: **Viewed, Accepted, Declined, Expired.**

### 4.4 Client onboarding & payment

When a proposal is accepted: convert prospect → client, generate an order, generate an invoice, collect payment or deposit, create a project, assign it to the owner or a team member.

Payment providers must be **configurable per agency country** — do not hard-code one provider globally.

### 4.5 Project fulfillment (where the existing engine earns money)

The agency can: create a client project; select or create the property; upload panoramas; build the tour; apply the client's branding; preview and request approval; publish; deliver.

Statuses: **Awaiting payment → Awaiting assets → In production → Client review → Revisions → Published → Delivered**

### 4.6 Client portal

Each paying client gets a **branded** portal to: view purchased tours, open published links, download approved deliverables, request revisions, view invoices, renew hosting, submit new project requests, contact the agency.

This makes the agency look like a professional technology provider.

---

## 5. Module Four: Recurring Revenue Management

**Objective:** agencies keep earning after the first project, instead of constantly hunting new clients.

### 5.1 Hosting subscriptions

Every published tour supports hosting plans (agency sets its own prices):

| Plan         | Features                                  |
| ------------ | ----------------------------------------- |
| Basic        | Tour hosting and shareable link           |
| Professional | Custom branding and analytics             |
| Premium      | Custom domain and advanced analytics      |
| Enterprise   | Multi-property management and team access |

Support: monthly and annual billing, auto-renewal, expiry reminders, failed-payment notices, grace periods, suspension and reactivation, cancellation.

### 5.2 Multi-property management

Many tours under one client — e.g. a hotel with reception, standard room, executive suite, restaurant, pool and conference tours — managed from one client account with one consolidated monthly fee.

### 5.3 Revenue dashboard

Total sales, monthly revenue, recurring revenue, outstanding invoices, active clients, active hosting subscriptions, upcoming renewals, project profitability (where costs are entered), revenue by service category.

---

## 6. Real estate & Zillow publishing layer

Build a **publishing assistant**, not a promised direct Zillow API integration:

- Zillow-ready virtual tour URL
- Instructions for sharing with an agent or MLS
- Copy tour link
- AI property description
- Property marketing package
- QR code for brochures
- Embed code for the agent's website
- Visit and enquiry tracking on the Tourverse tour

> Verify Zillow's third-party provider requirements and MLS rules before advertising direct integration. Don't assume every Tourverse URL qualifies for Zillow's prominent virtual-tour placement.

The value: agencies sell a **complete property marketing service**, not just a tour link. (Tourverse already has MLS-ready unbranded links, embeds and Street View publishing to build on.)

---

## 7. The three essential user journeys

Build around these journeys — not isolated features.

### Journey A — A freelancer launches an agency

Registers → chooses **"Start my virtual tour agency"** → enters agency details → uploads logo and sets branding → generates agency website → creates packages and prices → publishes website → opens acquisition resources → finds potential clients.

**Success:** a working branded agency launched with no outside development help.

### Journey B — An agency wins a hotel client

Searches hotels in a location → saves prospects → runs AI opportunity audit → generates a personalised message → contacts the hotel → records the reply in CRM → generates a proposal → hotel accepts → pays a deposit → project is created automatically.

**Success:** prospect discovery to paid project, entirely inside Tourverse.

### Journey C — Agency delivers and earns recurring revenue

Uploads panoramas → creates the tour → sends preview to client → client approves → publishes → client gets tour and delivery portal → agency activates monthly hosting → client receives recurring invoices → agency tracks tour performance.

**Success:** one-time project revenue becomes an ongoing client relationship.

---

## 8. Developer implementation requirements

### 8.1 Multi-tenant architecture

Each agency has its own: branding, website, clients, prospects, CRM, pipeline, service catalogue, proposals, invoices, projects, tours, team, hosting subscriptions, analytics.

One agency's data must **never** be visible to another unless explicitly shared through an authorised mechanism. Enforce tenant isolation at the **database and API** levels (in Tourverse: scope everything by `workspace_id`, authorise with policies).

### 8.2 Suggested entities

Map to the existing database and **reuse existing entities** (see §1.1).

| Entity              | Purpose                         | Existing?                                      |
| ------------------- | ------------------------------- | ---------------------------------------------- |
| Users               | Tourverse accounts              | ✅ `User`                                      |
| Agencies            | Agency tenants                  | ✅ `Workspace`                                 |
| AgencyBranding      | Logo, colours, identity         | Partly (Brand page)                            |
| AgencyWebsites      | Website config and domains      | Partly (`WorkspaceDomain`, channel)            |
| AgencyMembers       | Team and permissions            | ✅ `WorkspaceMember`                           |
| Prospects           | Potential business customers    | New                                            |
| ProspectSources     | Data origin and retrieval date  | New                                            |
| OpportunityAudits   | AI prospect analysis            | New                                            |
| OutreachCampaigns   | Prospecting campaigns           | New                                            |
| OutreachActivities  | Emails, messages, follow-ups    | New                                            |
| Clients             | Paying agency customers         | New                                            |
| CRMActivities       | Notes, calls, interactions      | New (consider reusing `Comment`/`ActivityLog`) |
| ServicePackages     | Agency pricing catalogue        | New                                            |
| Proposals           | Sales proposals                 | New                                            |
| Invoices            | Billing records                 | New                                            |
| Orders              | Purchased services              | New                                            |
| Projects            | Fulfillment workflow            | New                                            |
| Properties          | Property and business locations | ✅ `Property`                                  |
| VirtualTours        | Tour records                    | ✅ `VirtualTour`                               |
| TourHostingPlans    | Hosting packages                | New                                            |
| ClientSubscriptions | Recurring client billing        | New                                            |
| Payments            | Payment transactions            | New                                            |
| AgencyResources     | Training and templates          | New                                            |
| Notifications       | Alerts and reminders            | Laravel notifications                          |

Relationships:

- A user can own or belong to multiple agencies (subject to plan limits).
- An agency has many members, prospects and clients.
- A client has many properties and many projects.
- A property has many virtual tours.
- A project produces many deliverables.
- A published tour has one or more hosting subscriptions, per the billing model.

### 8.3 Roles & permissions

| Role                 | Permissions                         |
| -------------------- | ----------------------------------- |
| Agency Owner         | Full agency control                 |
| Agency Admin         | Operations and team                 |
| Sales Representative | Prospects, CRM, proposals           |
| Photographer         | Assigned projects and tour creation |
| Account Manager      | Clients and project management      |
| Client               | Own portal and deliverables only    |

Make permissions **configurable** so larger agencies control who sees financial data, the prospect database and client information. (Extends today's `WorkspaceRole`: owner, admin, editor, viewer.)

### 8.4 External integrations

| Integration                     | Purpose                           | Priority |
| ------------------------------- | --------------------------------- | -------- |
| Google Maps/Places              | Prospect discovery                | High     |
| AI API                          | Audits and sales content          | High     |
| Email provider (Resend in use)  | Outreach and notifications        | High     |
| Payment providers               | Client payments and subscriptions | High     |
| Domain/DNS (Cloudflare in use)  | White-label agency websites       | High     |
| Analytics                       | Tour and website performance      | High     |
| WhatsApp Business Platform      | Business messaging                | Medium   |
| MLS/Zillow-compatible workflows | Real estate distribution          | Medium   |
| Calendar                        | Client appointments               | Medium   |

Don't build our own email delivery or payment gateway. Use established providers behind an **abstraction layer** so they can be swapped later.

---

## 9. Tourverse admin dashboard

Platform admin can: view all agencies; view and manage subscription plans; monitor storage and bandwidth; manage AI credit usage; manage **prospect search credits**; manage hosting limits; suspend or reactivate accounts; manage resource-centre content and website templates; monitor payment transactions; handle support requests; see platform-wide revenue; manage integrations; monitor failed background jobs.

Add **usage-based limits** so a few users can't consume disproportionate infrastructure.

---

## 10. Build now vs later

The core software is ~80% complete — be disciplined about scope.

### P0 — Must have before launch

- [ ] Agency onboarding and branding
- [ ] White-label agency website templates
- [ ] Agency service and pricing catalogue
- [ ] Prospect database and manual prospect import
- [ ] Basic business discovery integration
- [ ] CRM and sales pipeline
- [ ] AI sales message generator
- [ ] Proposal generator
- [ ] Client management
- [ ] Project fulfillment integration
- [ ] Client portal
- [ ] Hosting subscription management
- [ ] Agency resource centre
- [ ] Admin and tenant management

### P1 — Second release

AI opportunity scoring · website virtual tour audits · automated outreach campaigns · WhatsApp integration · team management · advanced analytics · custom domains · advanced reporting.

### P2 — Future

Agency marketplace · photographer marketplace · freelancer hiring · white-label enterprise reseller platform · advanced AI prospecting · MLS and supported third-party publishing integrations · automated lead qualification.

> **Strongest recommendation:** don't delay launch building an all-in-one marketing automation platform. V1 must be excellent at **agency setup, finding prospects, closing deals and delivering tours.**

---

## 11. Measuring whether the new positioning works

Measure business outcomes, not just software activity:

| Metric                     | What it tells us                         |
| -------------------------- | ---------------------------------------- |
| Agency activation rate     | How many users actually launch an agency |
| Time to agency launch      | How quickly they become operational      |
| Prospects saved per agency | Whether acquisition tools are used       |
| Outreach-to-response rate  | Whether their prospecting works          |
| Proposal conversion rate   | Whether prospects become clients         |
| First paid project rate    | Whether users make their first sale      |
| Average project value      | Commercial value of acquired clients     |
| Active hosting clients     | Recurring revenue potential              |
| Agency retention           | Whether customers stay                   |

**North-star metric: Time to First Client Revenue (TTFCR)** — how long until a new Tourverse user gets their first paying client. This is the main product optimisation metric, and it follows directly from the positioning: we sell the shortcut to an income, so we measure how short the shortcut is.

---

## 12. Homepage positioning

**Start Your Own Virtual Tour Agency.**

Everything you need to launch, find clients and grow a profitable virtual tour business.

Tourverse gives photographers, freelancers and entrepreneurs the technology and business tools to create immersive virtual experiences for hotels, real estate agents, property owners and businesses.

|                       |                                              |
| --------------------- | -------------------------------------------- |
| **Launch your brand** | Your own agency website and branding.        |
| **Find customers**    | Discover businesses that need virtual tours. |
| **Close deals**       | Manage prospects, proposals and clients.     |
| **Grow revenue**      | Deliver projects and build recurring income. |

_Your agency. Your clients. Your business. — Powered by Tourverse._

---

## Final instruction to the developer

Do not treat the agency functionality as disconnected add-ons. Build Tourverse as **one integrated operating system** where agency creation, business discovery, prospect management, sales, project fulfillment, tour publishing and recurring client billing connect through a single workflow.

The most important architectural decision: **the agency is the central tenant**, with its own branding, customers, operations and revenue. That is what turns Tourverse from a virtual tour SaaS into infrastructure for a whole category of service businesses.
