# RIZQ × Commerce Affiliate Network — audited master implementation program (v3: engine consolidation)
**Status:** Version-controlled second-pass planning baseline, 2026-12-14. This is a scope and acceptance specification, not a live progress ledger. Track implementation status in [RIZQ #7](https://github.com/AIArmada/rizq/issues/7) and [Commerce #128](https://github.com/AIArmada/commerce/issues/128). All checklist items are unverified at publication.
**Reviewed baseline:** [Commerce f2859f025b9e19bf7e388f5249caab116c7f58a1](https://github.com/AIArmada/commerce/tree/f2859f025b9e19bf7e388f5249caab116c7f58a1), [RIZQ e251427347db3387f53c59dcf53038bef8040550](https://github.com/AIArmada/rizq/tree/e251427347db3387f53c59dcf53038bef8040550); RIZQ CI pin 6e707f00a41aa1a6d71fff2fc1f3f10c5300102f. Revalidate heads in W00.
**Goal:** a complete, trustworthy, commercially viable multi-merchant affiliate marketplace. RIZQ is the reference consumer, not a duplicate domain engine. Parity means correctness, security, completeness and usability, not identical features or file counts.

**Commerce companion tracker:** [AIArmada/commerce#128](https://github.com/AIArmada/commerce/issues/128). Commerce-side work uses the same wave IDs and paired release gates.

**Architecture revision (2026-12-14):** [Commerce integration audit PR #129](https://github.com/AIArmada/commerce/pull/129) — A01–A12 are required dispositions within existing W00–W14 deliverables. Affiliates is the canonical program/commission/creator-payout engine; Affiliate Network owns merchant–creator commercial relationships, marketplace, funding, network fees and settlement. Target: one-way native dependency from Network to Affiliates, no circular dependency, direct Affiliates works independently. RIZQ directly requires the packages it calls and operates both. Do not ship a dependency-only change before the owner/program/quote/funding contracts and clean cutover pass. Official remote merchant connector remains platform-neutral.

## 1. Architectural decisions and boundaries
- **Commerce Affiliates** owns canonical affiliate identities, programs, program membership, commission rules/tiers/bonuses, creator attribution/conversions, fraud, creator earnings and payout lifecycle. **Commerce Affiliate Network** owns merchant onboarding, agreements, merchant–creator commercial relationships, marketplace offers, integration, merchant funding/receivables, network fees, settlement, merchant risk/disputes and network reporting. It uses Affiliates public contracts for managed programs; one authoritative implementation per invariant.
- **RIZQ** owns brand, marketing, auth/account experience, actor/workspace selection, customer-facing Livewire creator/merchant/public experiences, product orchestration, education, acquisition, retention, recommendations and presentation. No duplicate financial logic or security predicates. Native Laravel dependency injection; no internal HTTP hop.
- **Filament Affiliate Network** is the generic operator back office: operations, finance, moderation, risk, support, audit and management. No second creator/merchant customer portal. RIZQ configures/brands it.
- **Links** owns redirects, tracking links and click evidence; **Signals** owns behavioral analytics, consent, ingestion, rollups and alerts; merchant financial truth stays in the network commercial ledger and creator obligations/actual payouts in Affiliates. **Authz** roles/scopes, **Organizations/Membership** team ownership, **Communications** delivery/preferences, **Contacting** contact data, **Commerce Support** currency/owner utilities, **CHIP** payment transport if approved. Inspect actual APIs before adding dependencies. Tax package is not an e-invoicing/compliance solution.
- Target one-way Affiliate Network → Affiliates dependency with explicit official integration; no mandatory reverse dependency. RIZQ currently uses standalone identity/manual fulfillment, and installing Affiliates silently switches adapters: replace that behavior only after program ownership, membership, calculation, funding and payout gates are proven. Remove superseded standalone engine paths at clean cutover. Do not create speculative shared packages. External merchants need neither package.
- Native Eloquent reads may remain where intentional, scoped and presentation-specific. Do not move all UI queries into packages for purity; centralize authoritative lifecycle/financial/authorization semantics. Dune must understand native Laravel, not distort Laravel to satisfy static analysis.
- External merchant integration HTTP is appropriate; package-to-host calls use PHP APIs. Preserve third-party merchant independence. No microservices or separate databases unless measured need.
- Scope exclusions: duplicate portals, forced traditional affiliate parity/MLM/ranks/downlines, general-purpose wallet or creator transfers, duplicated redirects or telemetry, speculative APIs, AI financial authorization/calculation, native apps until web evidence, universal commerce connectors, unrestricted international cash activation.

## 2. Source-grounded findings and evidence
All findings are static observations or testable risk hypotheses, not runtime-certified vulnerabilities. Reproduce, classify, remediate and add regression tests at current exact head.
| ID | Severity | Finding / evidence | Wave |
|---|---|---|---|
| F01 | P0 | [EnginePayoutFulfillmentDriver](https://github.com/AIArmada/commerce/blob/f2859f02/packages/affiliate-network/src/Drivers/Affiliates/EnginePayoutFulfillmentDriver.php) may return fulfilled on posting, whereas [CreatorBalancesQuery](https://github.com/AIArmada/commerce/blob/f2859f02/packages/affiliate-network/src/Features/Ledger/Queries/CreatorBalancesQuery.php) classifies fulfilled posted legs as paid. Transfer of obligation != cash payment. | 04–05 |
| F02 | P0 | [ReportNetworkConversionController](https://github.com/AIArmada/commerce/blob/f2859f02/packages/affiliate-network/src/Features/Ledger/EntryPoints/Http/Controllers/ReportNetworkConversionController.php) early duplicate response bypasses matching-terms checks in [PostConversionLeg](https://github.com/AIArmada/commerce/blob/f2859f02/packages/affiliate-network/src/Features/Ledger/Actions/PostConversionLeg.php). | 03 |
| F03 | P0 | Link/coupon-dependent conversion keys may permit multiple credits for one merchant transaction; concatenated maximum lengths exceed [191-character key column](https://github.com/AIArmada/commerce/blob/f2859f02/packages/affiliate-network/database/migrations/2002_07_01_000007_create_affiliate_network_conversion_legs_table.php). Define merchant event/item identity, test cross-link replay and legitimate distinct items. | 03 |
| F04 | P0 | [MarkMerchantStatementPaid](https://github.com/AIArmada/commerce/blob/f2859f02/packages/affiliate-network/src/Features/Ledger/Actions/MarkMerchantStatementPaid.php) does not explicitly require issued state; optional reference, no partial allocation in inspected action. | 04–05 |
| F05 | P0 | [FulfillConversionLeg](https://github.com/AIArmada/commerce/blob/f2859f02/packages/affiliate-network/src/Features/Ledger/Actions/FulfillConversionLeg.php) invokes adapter inside row-locked transaction. Do not extend directly to external banking I/O. | 05 |
| F06 | P0 | [RIZQ owner config](https://github.com/AIArmada/rizq/blob/e2514273/config/affiliate-network.php) defaults scoping off; [AppServiceProvider](https://github.com/AIArmada/rizq/blob/e2514273/app/Providers/AppServiceProvider.php) broad admin Gate::before, service unscoped reads. Audit explicit actor/tenant authorization before money movement; not proof of a leak. | 01–02 |
| F07 | P1 | [OfferMetricsQuery](https://github.com/AIArmada/commerce/blob/f2859f02/packages/affiliate-network/src/Features/Catalog/Queries/OfferMetricsQuery.php) mixes lifetime link totals with windowed ledger metrics; check cohort, currency and reversal definitions. | 04,11 |
| F08 | P0 | [GenerateMerchantStatementsCommand](https://github.com/AIArmada/commerce/blob/f2859f02/packages/affiliate-network/src/Features/Ledger/EntryPoints/Console/GenerateMerchantStatementsCommand.php) expects affiliate-network.models.site absent from inspected config; [RIZQ test](https://github.com/AIArmada/rizq/blob/e2514273/tests/Feature/ConsoleScheduleTest.php) only verifies scheduler registration. Verify actual execution/config and overdue prior-period legs. | 00,04,13 |
| F09 | P1 | CreatorBalancesQuery loads all creator legs in memory. Use bounded SQL/projections reconciled to ledger; benchmark mature creators. | 04,13 |
| F10 | P1 | [Registration](https://github.com/AIArmada/rizq/blob/e2514273/app/Livewire/Auth/RegisterPage.php) immediately authenticates; [UserKeyIdentityDriver](https://github.com/AIArmada/commerce/blob/f2859f02/packages/affiliate-network/src/Drivers/UserKeyIdentityDriver.php) findIdForVerifiedEmail lacks explicit verification check. | 02 |
Additional mandatory investigation: post-commit conversion/fulfillment/event crash gaps; maturity/statement late arrivals, statement issuance replay events, root/adjustment/reversal accounting after paid statements; provider receipts and payout allocations; cookie window and click evidence; link/coupon conflicts; merchant terms versioning and creator acceptance; currency mismatch, cap/prepaid accounting; signed postbacks/URL safety/secret handling; account deletion with financial retention. Validate hypotheses instead of assuming defects.

## 3. Personas and lifecycle coverage
Personas: new and professional creators; merchant owner/marketing/developer/finance/analyst and multi-site enterprise; shopper/public visitor; integrator; network operations, finance maker/checker, risk, support, compliance, audit, administrator, infrastructure and executive management. One person may have creator and merchant contexts; explicit scoped switching.
Lifecycle: acquire merchant → verify business/domain → integrate/test → approve offer/terms/budget → creator signup/discovery/enrollment → generate/promote tracked links/coupons → customer conversion → authenticated evidence/deduplication/attribution/risk → validation/maturity/adjustment → merchant collection/settlement → eligible creator obligation → reserve/submit/confirm payout → reconcile, receipts/tax/support/dispute → optimize and retain. Every transition needs permission, validation, failure/recovery, audit, and user-facing status.
Creator: guided onboarding, verified profile, discovery/comparison, applications/invitations, link studio/deep links/SubIDs/UTM/QR, creatives, saved offers/campaigns, receipts/history, earnings by status, withdrawals, reports, notifications, education, compliance/account closure. Merchant: business/team, verification, integration wizard, offer lifecycle and effective terms, budgets/funding, recruiting/deals/coupons, assets, conversion review, refunds, statements/payment, profitability, integration health, support. Public: trustworthy offers and redirects, clear disclosures, privacy, accurate terms, accessible mobile experience. Operator: action queues, assignment, bulk actions with per-record checks, audit/drilldown, financial approval, risk cases, dispute and escalation, receivables/settlement/payout exceptions, system health. Developer: docs, isolated sandbox and test conversion, credentials, API errors/idempotency, tracking diagnostics, redacted webhook logs, catalog sync, health and third-party merchant integration.
End-to-end acceptance: creator can earn, understand status, get paid and dispute; merchant can integrate, publish, recruit, report and settle; operator handles routine operations without DB edits; integrator can onboard without internal developer support.

## 4. Financial, attribution and risk design
Financial states are distinct: recorded, validation pending/held/rejected, approved, matured, receivable, merchant funds confirmed, creator payable, reserved, processing, actually paid, compensating reversal/clawback. Network commercial ledger and Affiliates creator obligations/payout ledger each own their distinct financial facts; distinguish cleared cash vs budgets/credit/prepaid liabilities. Per-currency integer minor units, exact rounding, auditable pricing/fee snapshots, atomic allocations, no double reserve/payment, no financial history overwrite. Example fee-from-commission: MYR 1,000 sale × 10% = MYR 100 merchant obligation; 15% network fee = MYR 15; creator MYR 85 before applicable taxes/charges. Do not treat a fulfillment or external ledger post as cash.
Reuse the canonical Affiliates payout engine and its reservation/lease/reconciliation mechanisms; integrate approved CHIP Send transport as appropriate. Network supplies verified commercial eligibility and funding evidence, not a second payout engine. Provider I/O outside transactions, durable handoff, idempotency key, verified callback/status/reconciliation, explicit unknown/returned/failed/cancelled states and manual evidence. Partial merchant payments and allocation, credits, overdue aging, pay-when-paid gate, hold/reserve/currency safety, post-payout clawbacks. Maker-checker for sensitive approvals, verified payout destinations, no negative/overallocated available funds.
Attribution: one documented merchant event identity independent of source, explicit legitimate item/event identity; same payload replay returns original result, conflicting payload fails; link/coupon/native-engine precedence, click evidence vs merchant-asserted time, attribution window, late conversion, revoked enrollment/suspended offer, pricing effective at relevant time, partial/full refunds, currency and caps. Signed/authenticated merchant event protocol, scoped credentials, size/time/rate limits, stable errors, audit redaction, sandbox, safe retries, durable processing. Links remains redirect/click source. Signals never authorizes financial credit.
Risk: bot/velocity/fingerprint signals with privacy controls, cookie stuffing, self-referral, fake conversion, coupon/identity abuse, takeover, payout changes, merchant underreporting/excessive reversals/insolvency, operator abuse and postback security. Evidence-driven scores and explicit decisions/holds; review, appeal, reason codes, dispute deadlines and linked ledger corrections. No automatic irreversible payment or adverse decision based solely on AI.

## 5. Reporting, business, privacy and infrastructure
Existing [AffiliateNetworkSignalRecorder](https://github.com/AIArmada/commerce/blob/f2859f02/packages/signals/src/Features/Ingestion/Actions/Recorders/AffiliateNetworkSignalRecorder.php) records offers/applications/conversions; extend native integration, do not duplicate. Links = click truth; Network = merchant commercial truth; Affiliates = creator earnings and payout truth; Signals = behavioral truth. Define metrics with time window, cohort, currency, status, owner, freshness: human/unique clicks, conversions, CVR, EPC, GMV/net GMV, gross commission, network fee, creator earnings/liabilities, receivables, approval time, reversal rate, payout success, contribution margin. Reconcile identical filters across APIs, Filament, RIZQ. Deterministic explainable recommendations: high-fit offers, campaign conversion issues, merchant reversal anomalies, funding shortages, tracking outages. AI assistance only after data quality proven.
Commercial: Malaysia-first planning assumption, international-ready currency/locale. Initial fee-from-commission; validate unit economics, merchant acquisition/onboarding fees, optional subscriptions/premium analytics/managed campaigns later, transparent sponsored placement and actual withdrawal costs; avoid early creator paywall. North star: successfully settled affiliate-generated commercial value, supported by contribution margin, CAC, activation/time to first conversion, liquidity, merchant/creator retention and payout success. Controlled pilot with reliable merchants and attractive offers before broad acquisition. Existing CellMaxx integration is starting point, require independent non-Commerce merchant.
Privacy/compliance: data inventory, consent/withdrawal, access/correction/deletion subject to statutory financial retention, least privilege, processor/cross-border assessment, breach response, privacy/merchant/creator terms and affiliate disclosure, identity/business verification, taxes/withholding/e-invoicing/self-billing and legal entity mapping. Counsel/accountant/payment provider must approve custody, settlement, money movement and jurisdiction-specific obligations before real-money activation. No legal conclusion from source review. Reference official authorities during implementation (https://www.pdp.gov.my/, https://www.hasil.gov.my/, https://www.bnm.gov.my/). 
Reliability: Laravel modular monolith, PostgreSQL 19, Redis queues/cache/locks when warranted, separate finance/tracking/integration/comms workers, TLS/WAF/CDN, owner-aware caches, safe media uploads, structured logs/redaction/correlation IDs, metrics/alerts, durable queue/event recovery, distributed scheduler locks, backups and actual restore drills, incident runbooks, reproducible builds. Operational recovery is permanent, not a temporary migration guard.

## 6. Implementation ledger (154 deliverables; 15 waves)
All items are OPEN until exact-head evidence is recorded. Wave owners: C=Commerce core, F=Filament Affiliate Network, R=RIZQ. Exit gates are required. Independent work may overlap; foundations and release gates are not optional.

### W00 — Baseline and synchronization (C/R, P0)
- [ ] W00.1 Sync RIZQ to current Commerce main.
- [ ] W00.2 Canonical exact-SHA dependency pin and installation verification.
- [ ] W00.3 Read repository rules and Dune requirements.
- [ ] W00.4 Inventory RIZQ Commerce imports/integration paths.
- [ ] W00.5 Execute existing tests and benchmark baseline.
- [ ] W00.6 Execute scheduled commands against real fixtures.
- [ ] W00.7 Inventory migrations/configuration/domain ownership.
- [ ] W00.8 Inventory deployment and live-data constraints.
- [ ] W00.9 Audit accessible consumers, A01–A12, engine ownership and official integration modes.
- [ ] W00.10 Maintain acceptance/implementation ledger.
Gate: reproducible exact baseline, failures resolved or explicitly dispositioned, no unknown live-schema assumptions.

### W01 — Native application APIs (C/R, P0)
- [ ] W01.1 Canonical catalog discovery/offer accessibility.
- [ ] W01.2 Merchant directory/verified site projections.
- [ ] W01.3 Enrollment and invitation eligibility.
- [ ] W01.4 Active deals and coupons readers.
- [ ] W01.5 Atomic default-link provisioning (RIZQ decides when).
- [ ] W01.6 Batched tracking-link projections.
- [ ] W01.7 Creator financial summaries/conversion reads.
- [ ] W01.8 Merchant dashboard/offer performance reads.
- [ ] W01.9 Postback endpoint/delivery reads.
- [ ] W01.10 Adopt APIs; remove duplicate domain calculations/predicates in RIZQ.
- [ ] W01.11 Typed domain failures, native HTTP/UI mapping.
- [ ] W01.12 Verify official integration, canonical program/membership/commission APIs and scoped consumer boundaries.
Gate: authoritative rules implemented once; no gratuitous wrappers.
Source inventory: [MarketplaceService](https://github.com/AIArmada/rizq/blob/e2514273/app/Services/AffiliateMarketplaceService.php), [MerchantService](https://github.com/AIArmada/rizq/blob/e2514273/app/Services/AffiliateMerchantService.php), [DashboardService](https://github.com/AIArmada/rizq/blob/e2514273/app/Services/AffiliateDashboardService.php). Review publicOfferQuery, accessibleOffer, findActiveInvitation, couponsForOffer, dealForOffer, ensureDefaultLink, defaultLinkUrls, summary, clicksTrend, owns, offer field restrictions. Formatting, embed presentation, auto-mint workflow remain app-owned.

### W02 — Identity, organizations, authorization (C/R/F, P0)
- [ ] W02.1 Define actor/tenant/creator ownership model and privileged system contexts.
- [ ] W02.2 Merchant organizations/team membership using native packages.
- [ ] W02.3 Authz permission inventory and integration.
- [ ] W02.4 Explicit workspace switching.
- [ ] W02.5 Replace broad admin bypass with granular permission model.
- [ ] W02.6 Verified email, password recovery, secure sessions.
- [ ] W02.7 Privileged MFA, sensitive-operation reauthentication.
- [ ] W02.8 Suspension, revocation, account closure/retention.
- [ ] W02.9 Audit direct actions, HTTP, Livewire, Filament, jobs, exports.
- [ ] W02.10 Cross-tenant and privilege escalation adversarial tests.
Gate: explicit actor context, isolation, revoked permissions fail closed.

### W03 — Attribution and merchant ingestion (C/R, P0)
- [ ] W03.1 Merchant conversion identity with legitimate item/event granularity.
- [ ] W03.2 Bounded collision-resistant idempotency representation.
- [ ] W03.3 Unified replay/conflict validation.
- [ ] W03.4 Attribution evidence and precedence.
- [ ] W03.5 Cookie window, occurrence vs receipt time.
- [ ] W03.6 Link/coupon/native engine conflict resolution.
- [ ] W03.7 Scoped credentials and request authorization.
- [ ] W03.8 Refund/cancel/adjustment semantics.
- [ ] W03.9 Durable ingestion/recovery.
- [ ] W03.10 Multi-merchant/creator and concurrent replay regression tests.
Gate: no duplicate credit, unauthorized attribution or accepted conflicting replay.

### W04 — Ledger correctness (C, P0)
- [ ] W04.1 Financial states/obligations/invariants.
- [ ] W04.2 Effective-dated terms and immutable snapshots.
- [ ] W04.3 Exact commission, fee and currency computation.
- [ ] W04.4 Caps/prepaid funding consistency.
- [ ] W04.5 Reversal/refund accounting, including late/settled adjustments.
- [ ] W04.6 Separate merchant obligation, canonical creator obligation, ledger handoff and actual cash payment.
- [ ] W04.7 Use bounded Affiliates balance/payout reads; reconcile distinct Network funding projections.
- [ ] W04.8 Receivables/financial reconciliation.
- [ ] W04.9 Currency isolation/rounding tests.
- [ ] W04.10 Property/invariant/concurrency suite.
Gate: exact reconciliation, conserved obligations and no unexplained minor units.

### W05 — Merchant settlement and payouts (C/R/F, P0)
- [ ] W05.1 Statement lifecycle, issuance and late-period billing.
- [ ] W05.2 Payment receipts/allocations.
- [ ] W05.3 Partial payment, credits, overdue treatment.
- [ ] W05.4 Explicit Network funding evidence and canonical Affiliates payout eligibility/holds.
- [ ] W05.5 Atomic payout reservations.
- [ ] W05.6 Verified payout destination management.
- [ ] W05.7 Integrate canonical Affiliates payout engine and assess CHIP transport; sandbox.
- [ ] W05.8 External submission outside DB locks.
- [ ] W05.9 Provider confirmation and unknown-outcome recovery.
- [ ] W05.10 Maker-checker approvals/audited manual settlement.
- [ ] W05.11 RIZQ earnings/withdrawal UI.
- [ ] W05.12 Filament payout/settlement operations.
Gate: no double spend/disbursement, paid status requires confirmation, provider/legal approval before live money.

### W06 — Risk, disputes and compliance (C/R/F, P0)
- [ ] W06.1 Risk assessment contracts/evidence.
- [ ] W06.2 Creator/merchant risk rules.
- [ ] W06.3 Conversion/payout holds.
- [ ] W06.4 Fraud investigation workflow.
- [ ] W06.5 Missing conversion cases.
- [ ] W06.6 Financial dispute/correction workflow.
- [ ] W06.7 Appeals/reasoned decisions.
- [ ] W06.8 Privacy lifecycle/data minimization.
- [ ] W06.9 Tax/document/identity/custody assessment.
- [ ] W06.10 Compliance review and real-money activation controls.
Gate: reviewable adverse decisions; case resolution cannot bypass ledger/security.

### W07 — Creator product (R, P1)
- [ ] W07.1 Guided onboarding.
- [ ] W07.2 Creator profile/audience info.
- [ ] W07.3 Discovery/comparison.
- [ ] W07.4 Applications/invitations.
- [ ] W07.5 Link studio/creative library.
- [ ] W07.6 Campaign organization/performance.
- [ ] W07.7 Conversion history/receipts.
- [ ] W07.8 Earnings, withdrawal/payment history.
- [ ] W07.9 Support/notifications/education.
- [ ] W07.10 Mobile/accessibility/localization.
Gate: creator end-to-end browser journey through confirmed sandbox payment.

### W08 — Merchant product (R, P1)
- [ ] W08.1 Business/team onboarding.
- [ ] W08.2 Domain verification/integration wizard.
- [ ] W08.3 Offer lifecycle/effective terms.
- [ ] W08.4 Recruitment/relationships.
- [ ] W08.5 Budgets/promotions/assets.
- [ ] W08.6 Conversion validation/adjustments.
- [ ] W08.7 Merchant analytics/profitability.
- [ ] W08.8 Statements/payments/finance workspace.
- [ ] W08.9 Support/integration diagnostics.
- [ ] W08.10 Multi-site/team browser verification.
Gate: merchant independently integrates, launches, recruits, reports and settles.

### W09 — Operator command centre (F/C, P1)
- [ ] W09.1 Executive dashboard.
- [ ] W09.2 Merchant verification queue.
- [ ] W09.3 Creator/offer moderation.
- [ ] W09.4 Conversion exceptions.
- [ ] W09.5 Fraud investigation.
- [ ] W09.6 Receivables aging/settlement.
- [ ] W09.7 Payout queue/approvals.
- [ ] W09.8 Reconciliation/operational exceptions.
- [ ] W09.9 Disputes/support administration.
- [ ] W09.10 Audit/export/reporting.
Gate: routine operations without database edits; every sensitive bulk action authorized per record.

### W10 — Merchant developer platform (C/R, P1)
- [ ] W10.1 Integration docs and examples.
- [ ] W10.2 Isolated sandbox.
- [ ] W10.3 Test conversion wizard.
- [ ] W10.4 API contracts/errors.
- [ ] W10.5 Credential management/rotation.
- [ ] W10.6 Webhook diagnostics/history.
- [ ] W10.7 Catalog sync monitoring.
- [ ] W10.8 Integration health dashboard.
- [ ] W10.9 Verify Commerce merchant (CellMaxx reference).
- [ ] W10.10 Verify independent non-Commerce merchant.
Gate: independent developer onboarding without RIZQ developer intervention.

### W11 — Analytics and Signals (C/R/F, P1)
- [ ] W11.1 Canonical metric registry.
- [ ] W11.2 Extend existing Signals recorder with consent/owner correctness.
- [ ] W11.3 Creator analytics.
- [ ] W11.4 Merchant analytics.
- [ ] W11.5 Network analytics.
- [ ] W11.6 Funnel/cohort analysis.
- [ ] W11.7 Time-window/currency consistency.
- [ ] W11.8 Saved reports/controlled exports.
- [ ] W11.9 Alerts/anomalies.
- [ ] W11.10 Analytics-to-ledger reconciliation.
Gate: shared definitions and filters produce consistent results across consumers.

### W12 — Growth and decisions (R, P2)
- [ ] W12.1 Landing pages and SEO.
- [ ] W12.2 Public discovery policy and consumer trust.
- [ ] W12.3 Creator activation/retention.
- [ ] W12.4 Merchant acquisition/onboarding optimization.
- [ ] W12.5 Explainable offer recommendations.
- [ ] W12.6 Campaign recommendations.
- [ ] W12.7 Recruitment recommendations.
- [ ] W12.8 Network profitability intelligence.
- [ ] W12.9 Experiments and measurable funnels.
- [ ] W12.10 Pricing/commercial validation.
Gate: measurable activation, retention, conversion, settlement and contribution margin.

### W13 — Reliability and production engineering (C/R/F, P0 release gate)
- [ ] W13.1 PostgreSQL query plans/indexes.
- [ ] W13.2 Bounded ledger/catalog reads.
- [ ] W13.3 Queue isolation/worker monitoring.
- [ ] W13.4 Scheduler execution/recovery/distributed locks.
- [ ] W13.5 Durable financial/webhook processing.
- [ ] W13.6 Logging/metrics/alerting.
- [ ] W13.7 Secret rotation and incident response.
- [ ] W13.8 Backup and restore drills.
- [ ] W13.9 Reproducible deployments/dependency verification.
- [ ] W13.10 Load/stress/soak/failure-injection.
Gate: measured representative capacity, crash recovery and restore evidence. Reliability is implemented throughout earlier waves, not deferred here.

### W14 — Final assurance and controlled release (C/R/F, P0)
- [ ] W14.1 Domain and architecture audit.
- [ ] W14.2 Financial reconciliation certification.
- [ ] W14.3 Security and tenant isolation review.
- [ ] W14.4 Merchant integration E2E.
- [ ] W14.5 Creator E2E.
- [ ] W14.6 Operator E2E.
- [ ] W14.7 Mobile/accessibility review.
- [ ] W14.8 Legal/accounting/provider approval.
- [ ] W14.9 Pilot readiness/runbooks.
- [ ] W14.10 Exact-head CI/downstream verification/release approval.
Gate: no unresolved critical/high financial, security or integrity issues; approvals for actual money and production pilot.

### Mandatory package-boundary and official integration gates
- W00: inventory and disposition A01–A12, all feature/migration ownership and actual consumers, both Filament adapters, owner/payer identities and live data. Existing standalone Network is the baseline to consolidate, not a target mode.
- W01–W02: canonical Affiliate identity, program, membership and effective commission terms; Network managed program/offer/merchant references and offer-specific permission only when distinct; native public APIs for program provisioning, quote/commit, conversion, funding eligibility, balance and payout. Explicit actor/program/payer context, no global owner bypass. Deterministic binding and Composer dependency after proving the contracts; no provider-presence switching.
- W03–W05: canonical event identity and attribution arbitration, one commission engine, immutable gross/fee/net snapshot; Network retains merchant receivables/funding/fee ledger, Affiliates owns creator obligations, available balances, payout reservations, provider confirmation and payout reconciliation. Prefunded new third-party merchants by default subject to approval, optional pay-when-paid/approved credit, separate owned-company obligations. One legal payer/currency per consolidated payout. No duplicate approval, maturity, balance or payout authority; actual cash paid only on verified confirmation. All manual, scheduled, API and provider paths honor funding gate. No provider I/O under DB locks.
- W06–W12: reuse creator fraud, tiers, bonuses, support and payout capabilities; Network handles merchant risk, commercial disputes, agreements, marketplace and merchant integration; RIZQ owns product UI, Filament adapters stay aligned. Links click truth, Signals behavioral truth; separate merchant and creator financial projections reconciled by stable references.
- W13–W14: prove Affiliates-only, RIZQ Network+Affiliates, separate Commerce merchant, independent third-party API merchant, same-runtime coexistence, and optional RIZQ own referral program. Test cross-merchant membership/tier isolation, one creator across programs, event replay, promotion idempotency, unfunded payout rejection, confirmed payment, reversals and exact-head paired CI. No destructive deployment or legacy/backfill/leftovers.

## 7. Engineering and acceptance standards
Laravel 13, PHP 8.6, PostgreSQL 19 only, Pest 5, PHPStan level 8, Dune, Livewire 4/Tailwind 4, Filament 5. UUID v7 internally owned IDs (respect external IDs); UTC timestamptz and configurable display timezone; JSONB where justified; no DB FKs, no blanket SoftDeletes, no unnecessary comments, canonical base migrations, sequential new tables. No backwards compatibility, legacy, transition backfills or leftovers. **No destructive live-data deployment**: inventory real data and block unsafe cutover until approved data-preserving decision. Apply repo rules at current head. Avoid unrelated work.
Test layers: unit, domain integration, property/invariant, architecture, concurrency, API/provider contract, security, consumer, browser, accessibility, performance, resilience, operational. Mandatory cases: 100 concurrent identical conversions; changed amount/currency replay; same merchant event via different links; legitimate multi-item; link/coupon conflict; expired/late attribution; competing withdrawals; partial/full refund before/after payment; provider accepts then times out; duplicate/out-of-order callbacks; partial merchant payment; mixed currency; cross-creator/merchant access; revoked staff; unauthorized finance approval; concurrent invitation; SSRF; crashes after conversion acceptance/payment submission; duplicate scheduler; Redis outage; DB restore/reconciliation; wrong Commerce SHA. Exercise Affiliates-only, official Network + Affiliates, independent and Commerce remote merchants, same-runtime coexistence and separate RIZQ referral program; no destructive production testing.
Proposed targets (confirm W00 workload): p95 redirect server ≤100ms, durable acceptance ≤200ms, marketplace query ≤300ms, dashboard server ≤500ms, analytics freshness ≤60s normally; 1M clicks/day and 100/s peak synthetic, realistic mature datasets and mixed workloads. Zero duplicate reservations, unexplained minor units, known cross-tenant disclosure. 99.9% availability objective, RPO ≤5min, RTO ≤60min. Targets not existing measurements; record hardware, dataset, duration, p95/p99, resource limits, cost and failure cases.
PR groups A W00–02, B W03–04, C W05–06, D W07–08, E W09–10, F W11–12, G W13–14. Use cohesive paired PRs; upstream candidate SHA consumer CI → upstream merged SHA → repin → exact consumer CI. No merging with unverified pins, green-only claims without required jobs, or temporary historical guards. Each item has code/documentation/test evidence, owner, commit, status and blockers. API without adoption or UI without correct domain does not meet completion. Update master and Commerce companion as work progresses; no duplicate task identifiers.

## 8. Second-pass self-audit / scope correction
Replaced file-count parity with ecosystem outcomes; removed duplicated portals and, in v3, selected native Affiliates engine reuse rather than duplicate Network program infrastructure; elevated financial correctness, deduplication, replay and payment evidence; added merchant credit/custody/receivables, multi-actor Authz, merchant developer journey, risk on both sides, disputes, exact metric definitions and native Signals, scheduler execution, recovery and provider ambiguity, legal activation gates, growth/cold-start, operational and paired exact-head acceptance. Audit coverage: product/commercial, architecture/APIs, creators/merchants/consumers/developers/operators, attribution/commission/settlement/payout/risk/disputes, identity/Authz/tenancy/privacy/tax/comms, analytics/decision intelligence, DB/queues/infra/testing/release.
Open decisions/evidence: real production data/deployment state; completeness of external consumer inventory (search not exhaustive); legal entity and custody/settlement treatment; payment provider approval and sandbox; actual traffic projections and measured baselines; runtime tests and representative UX. These block only dependent live activation/unsafe release, not independent engineering tasks.
Review limitations: source-grounded planning and self-review, not exhaustive line-by-line monorepo audit, runtime testing, penetration test, financial certification or legal advice. No implementation claimed. Malaysia-first, performance targets, payout architecture and grouping are proposed decisions to validate, not binding external facts.

## 9. Initial execution ledger snapshot
Initial status: W00–W14 open; 0/154 implementation items verified by this planning activity. Next action: W00.1–W00.10, then independent W01/W02 and P0 reproductions. Do not mark this issue closed on documentation completion; close only after verified scoped implementation and release-gate disposition.