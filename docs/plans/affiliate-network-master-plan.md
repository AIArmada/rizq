# RIZQ × Commerce Affiliate Network — audited master implementation program (v4.3: independent packages, omnichannel Affiliates and canonical creator execution)
**Status:** Version-controlled definitive architecture and findings baseline, 2026-12-14 (v4.3). The 154-item scope is provisional; the concrete refactoring plan has not been established. This document is not a live progress ledger. Track progress in [RIZQ #7](https://github.com/AIArmada/rizq/issues/7) and [Commerce #128](https://github.com/AIArmada/commerce/issues/128). All implementation items are unverified at publication.
**Reviewed baseline:** [Commerce f2859f025b9e19bf7e388f5249caab116c7f58a1](https://github.com/AIArmada/commerce/tree/f2859f025b9e19bf7e388f5249caab116c7f58a1), [RIZQ e251427347db3387f53c59dcf53038bef8040550](https://github.com/AIArmada/rizq/tree/e251427347db3387f53c59dcf53038bef8040550); RIZQ CI pin 6e707f00a41aa1a6d71fff2fc1f3f10c5300102f. Revalidate heads in W00.
**Goal:** a complete, trustworthy, commercially viable multi-merchant affiliate marketplace. RIZQ is the reference consumer, not a duplicate domain engine. Parity means correctness, security, completeness and usability, not identical features or file counts.

**Commerce companion tracker:** [AIArmada/commerce#128](https://github.com/AIArmada/commerce/issues/128). Commerce-side work uses the same wave IDs and paired release gates.
**Version-controlled planning baseline:** [RIZQ documentation PR #8](https://github.com/AIArmada/rizq/pull/8) (documentation only; living progress stays in the linked issues).
**Definitive architecture (v4.3, 2026-12-14):** [Commerce decision record and source audit](https://github.com/AIArmada/commerce/blob/20ff74c0b93c78c5da165a0ddc8cd3c7abf9eaed/docs/affiliate-network-integration-audit.md) ([PR #129](https://github.com/AIArmada/commerce/pull/129)). D01–D21 settle the architecture (D13 establishes Affiliates-owned omnichannel verification), O01–O12 define offline/service capability requirements, P01–P10 define creator promotion/tracking and product integration requirements, M01–M09 define generic deployment modes, Q01–Q15 identify evidence/design questions to resolve during refactoring planning. Affiliates and Affiliate Network remain independently usable; Network supports manual/external programs without Affiliates and is not a second automated program engine. Commerce provides explicit, official optional native integration (existing adapters preferred, dedicated bridge only if evidence warrants). RIZQ directly requires both and must explicitly activate/validate the official integration, with no manual fallback; it owns UI/product/application composition, not domain authority. This supersedes v3's mandatory dependency proposal. F01–F10 and A01–A12 remain open. The 154-item roadmap is a provisional scope inventory, not authorization to refactor or an approved sequencing plan. Documentation only in this phase.

## 1. Architectural decisions and boundaries
- **Commerce Affiliates** owns canonical affiliate program execution: affiliate identities, programs, memberships, commission rules/tiers/bonuses, creator attribution/conversions, fraud, creator earnings and payouts. **Commerce Affiliate Network** owns merchant–creator commercial relationships, onboarding, agreements, marketplace offers, funding/receivables, fees, settlement, merchant risk/disputes and external integrations. In integrated mode it delegates actual program execution through Commerce's optional integration; in standalone mode it records authorized manual/external program outcomes.
- **RIZQ** owns brand, marketing, auth/account experience, actor/workspace selection, customer-facing Livewire creator/merchant/public experiences, product orchestration, education, acquisition, retention, recommendations and presentation. No duplicate financial logic or security predicates. Native Laravel dependency injection; no internal HTTP hop.
- **Filament Affiliate Network** is the generic operator back office: operations, finance, moderation, risk, support, audit and management. No second creator/merchant customer portal. RIZQ configures/brands it.
- **Links** owns redirects, tracking links and click evidence; **Signals** owns behavioral analytics, consent, ingestion, rollups and alerts; merchant financial truth stays in the network commercial ledger; creator obligations/actual payouts are authoritative in the selected program/payout operator (Affiliates in integrated mode). **Authz** roles/scopes, **Organizations/Membership** team ownership, **Communications** delivery/preferences, **Contacting** contact data, **Commerce Support** currency/owner utilities, **CHIP** payment transport if approved. Inspect actual APIs before adding dependencies. Tax package is not an e-invoicing/compliance solution.
- Both core packages remain independently installable and operable. Affiliate Network supports first-class manual/offline/external commercial operations: authorized external program references, approved conversion/commission evidence, network fee and funding allocations, statements, recorded payment evidence and reconciliation. Do not calculate automated program rates, maintain a shadow membership or simulate withdrawable funds. This is not legacy/backward compatibility.
- Commerce owns optional official integration via native public contracts/implementations; existing Network adapters preferred, dedicated bridge only if isolation warrants. No mandatory core-to-core Composer dependency or circular dependency. RIZQ explicitly activates the integration and directly requires both; presence of Affiliates must not change behavior, missing selected dependencies fail closed, no silent fallback. Preserve standalone identity for network creators; integrated mappings connect verified host user/creator to canonical Affiliate. Remove only superseded duplicated automated responsibilities after proven clean cutover.
- Integrated mode: Affiliates owns actual program/membership, effective commission rules/tiers/bonuses, creator conversion, fraud, balance and payout. Network owns commercial merchant/creator relationship, recruitment and distinct offer permissions, agreements, marketplace, integration, funding/fees/receivables/settlement, commercial disputes and payment evidence. External/manual mode uses authorized program/payout operator and evidenced obligations. One authority per fact and transition, regardless of mode. RIZQ owns branded creator/merchant UI, auth UX, product workflows and business configuration; Filament Affiliates and Filament Affiliate Network reusable operator UI for respective domains. No duplicate business logic or integration layer in RIZQ.
- Native Eloquent reads may remain where intentional, scoped and presentation-specific. Do not move all UI queries into packages for purity; centralize authoritative lifecycle/financial/authorization semantics. Dune must understand native Laravel, not distort Laravel to satisfy static analysis.
- External merchant integration HTTP is appropriate; package-to-host calls use PHP APIs. Preserve third-party merchant independence. No microservices or separate databases unless measured need.
- Scope exclusions: duplicate portals, forced traditional affiliate parity/MLM/ranks/downlines, general-purpose wallet or creator transfers, duplicated redirects or telemetry, speculative APIs, AI financial authorization/calculation, native apps until web evidence, universal commerce connectors, unrestricted international cash activation.

### Affiliates-owned omnichannel transaction and commission lifecycle (D13; O01–O12)
[Definitive capability and acceptance matrix](https://github.com/AIArmada/commerce/blob/20ff74c0b93c78c5da165a0ddc8cd3c7abf9eaed/docs/affiliate-network-integration-audit.md#omnichannel-affiliate-program-capability--d13-2026-12-14). The independent Affiliates package must support online, offline, physical-premises, services and hybrid programs without Affiliate Network or RIZQ. Affiliates owns referral capture, attribution, evidence/verification, missing conversion claims, recognition of commissionable events, eligibility, rules, fraud/maturity, creator balance and payout. Merchant source systems own actual bookings, invoices, service delivery and payments; Affiliates verifies evidence for program purposes, not a new POS/invoice/service-management system. Network consumes verified outcome through optional integration (or authorized externally verified record in Network-only mode); owns commercial relationship, merchant funding/fees, settlement, merchant underreporting and commercial disputes. RIZQ is product UI and composition. Rewards owns optional customer points; Vouchers owns discounts; Links, Communications, Signals and payment integrations are reusable evidence/support infrastructure, not a new source of commission truth.

- O01–O04: scoped referral passes/QR/codes, offline/online attribution, typed lead/visit/service/invoice/payment/milestone/recurring events; variable-price labour/parts/item/category rules and explicit eligible amount/currency, effective terms, idempotency and no double commission on deposits/final invoices, package purchase/redemption or split payments.
- O05–O08: merchant/staff manual declarations, customer confirmation/receipt and missing transaction claims, POS/invoice/provider evidence, conflict/appeal, fraud/collusion/underreporting, replay and refund reconciliation. QR/attendance/receipt/confirmation alone is not proof of payment; risk-based evidence, privacy, audit, independent review and actual cash confirmation.
- O09–O10: optional separately authorized customer verification rewards, funded and disclosed, idempotent grants/reversals in Rewards; no incentive to confirm incorrect amounts; default deny compensated patient/legal-client referrals and other regulated programs pending qualified approval; no reward workaround or sensitive clinical/legal data exposure.
- O11–O12: merchant integration from manual portal to QR, POS/invoice, payment and API, no mandatory website/app. Standalone Affiliates physical workshop/service scenario with variable itemized invoice, missing/disputed transaction, refund, eligible commission, maturity and payout; equivalent RIZQ integrated flow plus commercial settlement; Network-only external/manual evidence remains supported.

Q13: before planning refactoring, audit actual Affiliates and supporting Commerce package capabilities against O01–O12, distinguishing implemented, partial, missing, duplicated and out-of-scope; prove native extension points and tests. Map requirements into existing provisional W00–W14 IDs, not a parallel ledger. The scope expansion is a requirement, not a source-confirmed implementation or defect claim. Exact integration mechanics and pricing/reward economics remain open.

### Creator execution and mandatory RIZQ integration (D14–D18; P01–P10)

[Definitive creator execution, identity and promotion requirements](https://github.com/AIArmada/commerce/blob/20ff74c0b93c78c5da165a0ddc8cd3c7abf9eaed/docs/affiliate-network-integration-audit.md#creator-execution-and-rizq-product-dependency--d14d18-2026-12-14). D14–D18 settle that one verified host account maps network creator and canonical affiliate participant roles; a creator is not a second affiliate engine, and membership is program-specific. Network creates the commercial earning opportunity; Affiliates executes promotion and earning (program enrollment/eligibility, tracking links, referral codes/QR, touchpoints and attribution, conversion verification, commission/tiers/bonuses, fraud/maturity, earnings and payout). Network retains offer/merchant/agreement mapping, distinct offer permissions, commercial destination/fallback restrictions, fees, funding, receivables, settlement and external evidence. Links owns generic redirect/click evidence; Vouchers owns actual discounts. Do not duplicate any automated affiliate program tracking or commission authority.

Both core packages remain independently usable. RIZQ as a fully automated product must directly require both and explicitly activate and validate the official Commerce integration (and bridge dependency if selected); missing/disabled integration is not a valid RIZQ configuration. Fail closed at readiness/configuration and protected earning entrypoints rather than silently fall back to manual mode. Generic Network-only manual/external consumers may intentionally operate with external promotion references, independently verified program outcomes and payment evidence; both-installed-disabled is valid for generic consumers, not RIZQ. No automatic provider-presence activation, mandatory core-to-core dependency or loss of legitimate standalone capability.

P01–P10 require mandatory RIZQ dependency/activation validation, verified identity mapping, program membership and distinct commercial grant, canonical tracking-link/code/pass lifecycle, attribution and sub-ID arbitration, coupon/creative boundary, canonical conversion/commission and funding, reconciled reporting, standalone external mode and creator E2E across multiple merchant programs. Q14 requires a full source/runtime disposition of both Attribution features (including Network offer links, coupons, counters, redirects, attribution/conversion paths and postbacks), supporting contracts, both Filament adapters and RIZQ call sites. Classify program execution vs commercial context vs foundational reuse vs external evidence vs duplication before planning. Remove only superseded automated implementation; preserve legitimate network mapping and external references. This supplements A03/A11/A12 and O01–O12, not a claim of new verified defects or an independent implementation ledger.

### Managed programs and external merchant integration (D19–D21; Q15)

[Definitive ownership record](https://github.com/AIArmada/commerce/blob/20ff74c0b93c78c5da165a0ddc8cd3c7abf9eaed/docs/affiliate-network-integration-audit.md#managed-merchant-programs-and-external-integration--d19d21-2026-12-14). RIZQ operates affiliate programs on behalf of merchants, including multiple programs per merchant. Merchant participation does not require either Commerce affiliate engine, an affiliate database, local commission rules or local payout infrastructure. RIZQ requires both engines; Affiliates owns managed program enrollment, canonical tracking URLs (using Links), attribution, evidence verification, calculation and creator payout. Network owns delegated commercial agreements, offer context, fees, funding and merchant settlement. Merchant source systems own actual transaction/payment facts; explicit authorized delegation, program/payer scopes, revocation and audit are required.

Internal integration is native PHP between independent Commerce packages, explicitly activated by RIZQ. External integration is an authenticated evidence/reporting protocol across applications, via a lightweight Commerce connector, independent-platform API/plugin or manual/QR portal. Existing Affiliates Merchant feature and SDK must be audited before deciding on any package extraction; no new package is approved. Managed evidence is not a merchant-supplied commission or winner: Affiliates decides for managed programs; only explicitly external-authority programs can submit verified external outcomes. A merchant can operate its own independent program alongside managed programs, with coordinated attribution, distinct payer scopes and no duplicate commission. Q15 requires source inventory and isolated merchant participation proof (Commerce without either engine, non-Commerce, offline/manual, direct plus managed, external-authority Network). Map to existing W00/W01/W03/W04/W07/W08/W10/W14, no extra ledger. No feature completion claimed.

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
Financial states are distinct: recorded, validation pending/held/rejected, approved, matured, receivable, merchant funds confirmed, creator payable, reserved, processing, actually paid, compensating reversal/clawback. Network commercial ledger and the selected program/payout operator (Affiliates in integrated mode; authorized manual/external evidence otherwise) each own distinct financial facts; distinguish cleared cash vs budgets/credit/prepaid liabilities. Per-currency integer minor units, exact rounding, auditable pricing/fee snapshots, atomic allocations, no double reserve/payment, no financial history overwrite. Example fee-from-commission: MYR 1,000 sale × 10% = MYR 100 merchant obligation; 15% network fee = MYR 15; creator MYR 85 before applicable taxes/charges. Do not treat a fulfillment or external ledger post as cash.
In integrated mode reuse canonical Affiliates payout engine and reservation/lease/reconciliation mechanisms; integrate approved CHIP Send as appropriate. In manual/external mode record and reconcile actual payment evidence from authorized contracted payer, not a second automated payout engine. Network supplies verified commercial eligibility and funding evidence, not a second payout engine. Provider I/O outside transactions, durable handoff, idempotency key, verified callback/status/reconciliation, explicit unknown/returned/failed/cancelled states and manual evidence. Partial merchant payments and allocation, credits, overdue aging, pay-when-paid gate, hold/reserve/currency safety, post-payout clawbacks. Maker-checker for sensitive approvals, verified payout destinations, no negative/overallocated available funds.
Attribution: one documented merchant event identity independent of source, explicit legitimate item/event identity; same payload replay returns original result, conflicting payload fails; link/coupon/native-engine precedence, click evidence vs merchant-asserted time, attribution window, late conversion, revoked enrollment/suspended offer, pricing effective at relevant time, partial/full refunds, currency and caps. Signed/authenticated merchant event protocol, scoped credentials, size/time/rate limits, stable errors, audit redaction, sandbox, safe retries, durable processing. Links remains redirect/click source. Signals never authorizes financial credit.
Risk: bot/velocity/fingerprint signals with privacy controls, cookie stuffing, self-referral, fake conversion, coupon/identity abuse, takeover, payout changes, merchant underreporting/excessive reversals/insolvency, operator abuse and postback security. Evidence-driven scores and explicit decisions/holds; review, appeal, reason codes, dispute deadlines and linked ledger corrections. No automatic irreversible payment or adverse decision based solely on AI.

## 5. Reporting, business, privacy and infrastructure
Existing [AffiliateNetworkSignalRecorder](https://github.com/AIArmada/commerce/blob/f2859f02/packages/signals/src/Features/Ingestion/Actions/Recorders/AffiliateNetworkSignalRecorder.php) records offers/applications/conversions; extend native integration, do not duplicate. Links = click truth; Network = merchant commercial truth; selected program/payout operator (Affiliates in integrated mode) = creator earnings and payout truth; Signals = behavioral truth. Define metrics with time window, cohort, currency, status, owner, freshness: human/unique clicks, conversions, CVR, EPC, GMV/net GMV, gross commission, network fee, creator earnings/liabilities, receivables, approval time, reversal rate, payout success, contribution margin. Reconcile identical filters across APIs, Filament, RIZQ. Deterministic explainable recommendations: high-fit offers, campaign conversion issues, merchant reversal anomalies, funding shortages, tracking outages. AI assistance only after data quality proven.
Commercial: Malaysia-first planning assumption, international-ready currency/locale. Initial fee-from-commission; validate unit economics, merchant acquisition/onboarding fees, optional subscriptions/premium analytics/managed campaigns later, transparent sponsored placement and actual withdrawal costs; avoid early creator paywall. North star: successfully settled affiliate-generated commercial value, supported by contribution margin, CAC, activation/time to first conversion, liquidity, merchant/creator retention and payout success. Controlled pilot with reliable merchants and attractive offers before broad acquisition. Existing CellMaxx integration is starting point, require independent non-Commerce merchant.
Privacy/compliance: data inventory, consent/withdrawal, access/correction/deletion subject to statutory financial retention, least privilege, processor/cross-border assessment, breach response, privacy/merchant/creator terms and affiliate disclosure, identity/business verification, taxes/withholding/e-invoicing/self-billing and legal entity mapping. Counsel/accountant/payment provider must approve custody, settlement, money movement and jurisdiction-specific obligations before real-money activation. No legal conclusion from source review. Reference official authorities during implementation (https://www.pdp.gov.my/, https://www.hasil.gov.my/, https://www.bnm.gov.my/). 
Reliability: Laravel modular monolith, PostgreSQL 19, Redis queues/cache/locks when warranted, separate finance/tracking/integration/comms workers, TLS/WAF/CDN, owner-aware caches, safe media uploads, structured logs/redaction/correlation IDs, metrics/alerts, durable queue/event recovery, distributed scheduler locks, backups and actual restore drills, incident runbooks, reproducible builds. Operational recovery is permanent, not a temporary migration guard.

## 6. Provisional implementation scope ledger (154 deliverables; 15 waves)
All items are OPEN and retained as provisional scope until the concrete refactoring plan is derived and audited. Wave owners: C=Commerce core, F=both applicable Filament adapters, R=RIZQ. Exit gates are required. Independent work may overlap; foundations and release gates are not optional.

### W00 — Baseline and synchronization (C/R, P0)
- [ ] W00.1 Sync RIZQ to current Commerce main.
- [ ] W00.2 Canonical exact-SHA dependency pin and installation verification.
- [ ] W00.3 Read repository rules and Dune requirements.
- [ ] W00.4 Inventory RIZQ Commerce imports/integration paths.
- [ ] W00.5 Execute existing tests and benchmark baseline.
- [ ] W00.6 Execute scheduled commands against real fixtures.
- [ ] W00.7 Inventory migrations/configuration/domain ownership.
- [ ] W00.8 Inventory deployment and live-data constraints.
- [ ] W00.9 Audit accessible consumers, A01–A12, F01–F10, D01–D21, M01–M09, O01–O12, P01–P10 and Q01–Q15; independent modes and mandatory RIZQ activation of optional integration.
- [ ] W00.10 Maintain acceptance/implementation ledger.
Gate: reproducible exact baseline, failures resolved or explicitly dispositioned, no unknown live-schema assumptions.

### W01 — Native application APIs (C/R, P0)
- [ ] W01.1 Canonical catalog discovery/offer accessibility.
- [ ] W01.2 Merchant directory/verified site projections.
- [ ] W01.3 Network invitations/offer grants and canonical Affiliates program enrollment/eligibility; verified creator mapping.
- [ ] W01.4 Active deals and coupons readers.
- [ ] W01.5 Atomic canonical Affiliates promotion/link/code/pass provisioning via official integration (RIZQ decides when); Network offer mapping.
- [ ] W01.6 Batched canonical tracking-link and offer-context projections without duplicate counters.
- [ ] W01.7 Creator financial summaries/conversion reads.
- [ ] W01.8 Merchant dashboard/offer performance reads.
- [ ] W01.9 Postback endpoint/delivery reads.
- [ ] W01.10 Adopt APIs; remove duplicate domain calculations/predicates in RIZQ.
- [ ] W01.11 Typed domain failures, native HTTP/UI mapping.
- [ ] W01.12 Verify official optional integration, canonical program/membership/commission APIs, isolated independent installs and scoped consumer boundaries.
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
- [ ] W03.1 Canonical merchant/source conversion identity with legitimate item/event/payment/milestone granularity.
- [ ] W03.2 Bounded collision-resistant idempotency representation.
- [ ] W03.3 Unified replay/conflict validation.
- [ ] W03.4 Affiliates-owned online/offline attribution, referral passes/QR and transaction evidence/verification, precedence and source authority.
- [ ] W03.5 Attribution window, pass expiry, occurrence vs receipt/validation/payment time.
- [ ] W03.6 Link/coupon/native engine conflict resolution.
- [ ] W03.7 Scoped credentials and request authorization.
- [ ] W03.8 Refund/cancel/adjustment, partial/deposit/recurring and milestone payment semantics without duplicate credit.
- [ ] W03.9 Durable ingestion/recovery.
- [ ] W03.10 Multi-merchant/creator and concurrent replay regression tests.
Gate: no duplicate credit, unauthorized attribution or accepted conflicting replay.

### W04 — Ledger correctness (C, P0)
- [ ] W04.1 Financial states/obligations/invariants.
- [ ] W04.2 Effective-dated terms and immutable snapshots.
- [ ] W04.3 Exact canonical Affiliates service/product/item commission and Network commercial fee/currency computation; immutable eligible base.
- [ ] W04.4 Caps/prepaid funding consistency.
- [ ] W04.5 Reversal/refund accounting, including late/settled adjustments.
- [ ] W04.6 Separate merchant obligation, canonical creator obligation, ledger handoff and actual cash payment.
- [ ] W04.7 Use bounded authoritative balance/payout reads when integrated; manual/external commercial evidence projections and distinct Network funding reconciliation.
- [ ] W04.8 Receivables/financial reconciliation.
- [ ] W04.9 Currency isolation/rounding tests.
- [ ] W04.10 Property/invariant/concurrency suite.
Gate: exact reconciliation, conserved obligations and no unexplained minor units.

### W05 — Merchant settlement and payouts (C/R/F, P0)
- [ ] W05.1 Statement lifecycle, issuance and late-period billing.
- [ ] W05.2 Payment receipts/allocations.
- [ ] W05.3 Partial payment, credits, overdue treatment.
- [ ] W05.4 Explicit Network funding evidence, canonical integrated Affiliates payout eligibility/holds and manual/external evidence path.
- [ ] W05.5 Atomic payout reservations.
- [ ] W05.6 Verified payout destination management.
- [ ] W05.7 Use canonical Affiliates payout engine via optional integration and assess CHIP transport; sandbox; preserve manual/external recorded payment evidence.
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
- [ ] W06.5 Affiliates-owned missing conversion claims, customer confirmation and evidence disputes; Network commercial disputes distinct.
- [ ] W06.6 Financial dispute/correction workflow.
- [ ] W06.7 Appeals/reasoned decisions.
- [ ] W06.8 Privacy lifecycle/data minimization, receipt evidence and regulated service confidentiality.
- [ ] W06.9 Tax/document/identity/custody assessment.
- [ ] W06.10 Industry/jurisdiction default-deny eligibility, compliance review and real-money activation controls.
Gate: reviewable adverse decisions; case resolution cannot bypass ledger/security.

### W07 — Creator product (R, P1)
- [ ] W07.1 Guided onboarding.
- [ ] W07.2 Creator profile/audience info.
- [ ] W07.3 Discovery/comparison.
- [ ] W07.4 Applications/invitations.
- [ ] W07.5 RIZQ link studio/creative library backed by canonical Affiliates promotion APIs and Network offer context.
- [ ] W07.6 Campaign organization/performance.
- [ ] W07.7 Conversion history/receipts and customer verification/claims UX via canonical APIs; optional Rewards integration.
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
- [ ] W10.3 Test conversion wizard for manual, QR, POS/invoice/payment and API evidence.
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
- [ ] W14.4 Merchant integration E2E, standalone offline/service Affiliates and integrated Network verification, Network-only external evidence.
- [ ] W14.5 Creator E2E across merchant programs, canonical promotion/tracking/earnings/payout, verified mapped identity and fail-closed RIZQ integration.
- [ ] W14.6 Operator E2E.
- [ ] W14.7 Mobile/accessibility review.
- [ ] W14.8 Legal/accounting/provider approval.
- [ ] W14.9 Pilot readiness/runbooks.
- [ ] W14.10 Exact-head CI/downstream verification/release approval.
Gate: no unresolved critical/high financial, security or integrity issues; approvals for actual money and production pilot.

### Mandatory package-boundary and official integration constraints (pre-refactoring)
- W00: inventory A01–A12 and F01–F10, all feature/migration ownership, actual consumers, both Filament adapters, owner/payer identities, current tests, schedules and live data. Resolve Q01–Q15, including O01–O12 and P01–P10 source audit, in the decision record at appropriate gates; document exact plan before implementation. Preserve standalone Affiliates and standalone manual/external Network as permanent current capabilities.
- W01–W02: verified creator/participant mapping, program/merchant/offer authority and distinct offer permissions; native public APIs for program provisioning, enrollment, quote/commit, conversion, funding eligibility, balance and payout. Explicit actor/program/payer context, no global owner bypass. Prefer existing optional adapters and explicit activation; isolated Composer/autoload/CI proof before packaging decision; never enable integration just because a provider is present. Define authority per obligation, app-wide/per-program mode design and fail-closed behavior. No new shared core.
- W03–W05: canonical event identity and arbitration, one selected commission authority, immutable gross/fee/net snapshot. Network owns commercial funding, receivables, fees and settlement; Affiliates owns integrated creator obligations/balance and payout, manual/external mode records validated external commission and actual payment evidence. No shadow automated program engine, duplicate obligation, balance, or paid authority. Prefunding proposed default for third-party merchants subject to approval; transparent pay-when-paid or authorized credit, separate owned-company obligations, no blanket guarantee. Consolidated payout only under same legal payer/currency; provider I/O outside locks; all paths honor funding/eligibility. Actual paid only on confirmed evidence.
- W06–W12: reuse canonical program tiers, bonuses, fraud, creator support and payout in integrated mode; Network handles merchant risk, agreements, marketplace and integration. RIZQ UI/product, both Filament adapters aligned. Links click truth, Signals behavioral truth, selected program operator creator program truth and Network merchant commercial truth. Prevent duplicate events and reporting.
- W13–W14: verify all M01–M09 scenarios: Affiliates only; Network-only manual/offline; Network-only external digital; RIZQ both explicitly enabled; remote Commerce merchant; independent non-Commerce merchant; same-runtime coexistence; RIZQ own independent referral program; both packages installed integration disabled. Package absence, explicit activation, missing dependency failure, no provider-presence switch, manual evidence, cross-merchant tier/owner isolation, event replay, promotion idempotency, funding gate, reversal/actual cash and exact-head paired CI. No destructive deployment, legacy compatibility/backfill/leftovers.

## 7. Engineering and acceptance standards
Laravel 13, PHP 8.6, PostgreSQL 19 only, Pest 5, PHPStan level 8, Dune, Livewire 4/Tailwind 4, Filament 5. UUID v7 internally owned IDs (respect external IDs); UTC timestamptz and configurable display timezone; JSONB where justified; no DB FKs, no blanket SoftDeletes, no unnecessary comments, canonical base migrations, sequential new tables. No backwards compatibility, legacy, transition backfills or leftovers. **No destructive live-data deployment**: inventory real data and block unsafe cutover until approved data-preserving decision. Apply repo rules at current head. Avoid unrelated work.
Test layers: unit, domain integration, property/invariant, architecture, concurrency, API/provider contract, security, consumer, browser, accessibility, performance, resilience, operational. Mandatory cases: 100 concurrent identical conversions; changed amount/currency replay; same merchant event via different links; legitimate multi-item; link/coupon conflict; expired/late attribution; competing withdrawals; partial/full refund before/after payment; provider accepts then times out; duplicate/out-of-order callbacks; partial merchant payment; mixed currency; cross-creator/merchant access; revoked staff; unauthorized finance approval; concurrent invitation; SSRF; crashes after conversion acceptance/payment submission; duplicate scheduler; Redis outage; DB restore/reconciliation; wrong Commerce SHA. Exercise M01–M09 including physically isolated Affiliates-only and Network-only installs, manual/external evidence, both packages installed but integration disabled and explicitly enabled, external merchants and independent direct programs; no destructive production testing.
Proposed targets (confirm W00 workload): p95 redirect server ≤100ms, durable acceptance ≤200ms, marketplace query ≤300ms, dashboard server ≤500ms, analytics freshness ≤60s normally; 1M clicks/day and 100/s peak synthetic, realistic mature datasets and mixed workloads. Zero duplicate reservations, unexplained minor units, known cross-tenant disclosure. 99.9% availability objective, RPO ≤5min, RTO ≤60min. Targets not existing measurements; record hardware, dataset, duration, p95/p99, resource limits, cost and failure cases.
PR groups A W00–02, B W03–04, C W05–06, D W07–08, E W09–10, F W11–12, G W13–14. Use cohesive paired PRs; upstream candidate SHA consumer CI → upstream merged SHA → repin → exact consumer CI. No merging with unverified pins, green-only claims without required jobs, or temporary historical guards. Each item has code/documentation/test evidence, owner, commit, status and blockers. API without adoption or UI without correct domain does not meet completion. Update master and Commerce companion as work progresses; no duplicate task identifiers.

## 8. Second-pass self-audit / scope correction
Replaced file-count parity with ecosystem outcomes; removed duplicated portals; v3 identified canonical engine reuse and v4 preserves independent manual/external Network with official optional integration instead of a mandatory dependency; elevated financial correctness, deduplication, replay and payment evidence; added merchant credit/custody/receivables, multi-actor Authz, merchant developer journey, risk on both sides, disputes, exact metric definitions and native Signals, scheduler execution, recovery and provider ambiguity, legal activation gates, growth/cold-start, operational and paired exact-head acceptance. Audit coverage: product/commercial, architecture/APIs, creators/merchants/consumers/developers/operators, attribution/commission/settlement/payout/risk/disputes, identity/Authz/tenancy/privacy/tax/comms, analytics/decision intelligence, DB/queues/infra/testing/release.
Open decisions/evidence: real production data/deployment state; completeness of external consumer inventory (search not exhaustive); legal entity and custody/settlement treatment; payment provider approval and sandbox; actual traffic projections and measured baselines; runtime tests and representative UX. These block only dependent live activation/unsafe release, not independent engineering tasks.
Review limitations: source-grounded planning and self-review, not exhaustive line-by-line monorepo audit, runtime testing, penetration test, financial certification or legal advice. No implementation claimed. Malaysia-first, performance targets, payout architecture and grouping are proposed decisions to validate, not binding external facts.

## 9. Initial execution ledger snapshot
Initial status: W00–W14 open; 0/154 implementation items verified by documentation. Next action: derive and audit a concrete refactoring plan from the settled D01–D21 and source findings F01–F10/A01–A12, reconcile existing provisional wave IDs and address Q01–Q15 through design/verification gates. Include O01–O12 and P01–P10 in refactoring planning. No refactoring starts in this documentation phase. Do not mark this issue closed on documentation completion; close only after verified scoped implementation and release-gate disposition.