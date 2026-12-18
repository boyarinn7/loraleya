# LORA-DELIVERY-01 — independent QA result, 2026-12-14

Disposition: HOLD_DELIVERY_TARIFF. Recovered map and selection PASS; tariff FAIL.
Test code: qa/delivery_checkout.py, commit 8f60f96b01defbafa74fa2e630bcd7a0f60fb3e4.
Sources: executor handover bef3b380f057da8bce263b933b51fb58b6446854; configurator contract 84cb1fbff7a3999bfd04c6baddb3820e5d4313de, section 10.

Actual Owner screenshots and Acer console:
- AUTH_VAULT_LOADED; CART [(39, 418, 1)]; price 980 verified by runner.
- Test checkout /test/checkout/. Fivepost selected. Map rendered with pickup markers.
- Four MAP_AJAX responses: HTTP 200, JSON dict; target UUID present in fourth; PHP_WARNING False in all four.
- Address search displayed "Сервер не смог обработать запрос". Search failure observed in guarded browser; external map service restrictions or service error not excluded. Not established as site defect.
- Owner manually selected target marker; displayed address Санкт-Петербург г, Лиговский пр-кт, 57-59.
- Actual subsequent CHECKOUT_AJAX: {"http":200,"result":"success","uuid":"3165b19c-112d-4d04-bc44-98547185f144","zone":"3","shipping_amounts":[],"total_amounts":["980,00 ₽"],"php_warning":false}.
- Checkout visible subtotal and total both 980 RUB. No positive delivery charge displayed. Initial label retained obsolete 250 RUB regional wording.
- Expected reference: 302.13 RUB delivery, 1282.13 RUB total (configurator calculation, not runtime native rate).
- No JS_ERROR visible in supplied final-run console; final close summary not supplied, no claim of exhaustive JS coverage. No PHP warning markers in six observed AJAX responses (four map and two checkout); server logs not inspected.
- Earlier runner failure loading staging and two guard denials of fivepost_load_points were QA harness issues. Final run resolved these for map selection. Prior browser-close TargetClosedError is harness cleanup, not storefront JS error.
- No checkout submission by QA, no order 1048 access or mutation, no payment or shipment action. Cart contents unchanged by test code. No site code changed.

## Executor action required
Do not repeat map selection. Request a single targeted server diagnostic of actual native fivepost rate before woocommerce_package_rates priority 120 and after it, for exact control basket and selected UUID/zone. Observe native rate presence, cost, taxes, metadata (rates/points/search_params presence only, no signed payload), chosen rate, package weight/dimensions, cache/recalculation evidence and relevant exception class if any. Preserve native map functionality and current guards. Do not call order submission, payment, shipment or edit 1048. Old source explicitly sets cost/taxes to zero at priority 120; current runtime attribution to that filter remains to be demonstrated. Search problem is separate and not yet attributed. No claim of full delivery acceptance.

QA evidence is scoped to the supplied interactive run; no final server-log or native-rate inspection. Git writes limited to authorized QA branch.

## Expanded GA-approved scope — desktop staging, 14.12.2026
Current business acceptance criterion supersedes historical 302.13 reference: Moscow and Moscow oblast 0 RUB, other regions 250 RUB. Native rate remains a different concept. Exact installed revision source/hash not independently established.
Runner 4f5508082dd5243c49280b006a42449512934e08, actual Owner console and screenshots.
Basket 39/418 qty1 980 RUB + 50/718 qty1 1900 RUB; subtotal 2880. No quantity/composition change during this run. CART_PRESERVED True.
Selected points, actual successful update_order_review:
- SPb 5POST-01125, UUID 3165b19c-112d-4d04-bc44-98547185f144 zone3, delivery 250, total 3130.
- Moscow 5POST-00701, UUID d2ace8cf-7dae-4dc3-8162-b732993ebb5b zone1, delta0, total2880.
- Ramenskoye OM122268, UUID 727890bd-cb3f-4d8c-92b5-8709f7cbfa03 zone2, delta0, total2880. City classifier in log OTHER; actual point label and screenshot confirm Ramenskoye.
- Kazan 9072, UUID 7e8122e7-0e87-4817-b991-e60d4670dcce zone4, delivery250 total3130.
- Kazan J552, UUID b5f85dd5-80a5-4c45-b145-60ff08f1c27d zone4, delivery250 total3130. Same-city point replacement verified.
46 checkout successful HTTP200 JSON responses; 29 map HTTP200 JSON dict responses; no reported PHP warning markers. SUMMARY JS_ERRORS 0 HTTP_ERRORS 0 BLOCKED 0 MATCH_UUID_ZONE True. One separately logged NETWORK_ERROR /test/ TimeoutError, subsequent successful update. No exhaustive server log inspection.
Both consent boxes present and initially unchecked in authenticated session, checked by Owner, both true in subsequent UI and serialized AJAX through region/PVZ changes. This does not prove fresh guest behavior or server-side order validation. Guest attempt blocked at HOME_JS by staging authorization; do not treat as storefront defect.
Findings for executor:
D01 CONFIRMED: checkout privacy anchor href=https://loraleya.ru/test/checkout/ (self-link). Offer href=https://loraleya.ru/test/oferta/; destination content/access not yet tested.
D02 UI: regional 250 shown in selected shipping label and AJAX amount; summary table only subtotal and total, not a separate delivery row. Moscow/MO labels have no explicit free amount; total correct. Old blanket wording absent in observed checkout labels, not globally audited.
D03 OBSERVATION: screenshots Kazan region field empty after selection, field marked required; AJAX accepted recalculation. Cause and final validation not established. Do not submit to check.
Search not independently retested in this run. Map markers and manual selection PASS. Pending: public read-only comparison, legal link destinations, mobile, new customer, quantity/composition changes, negative validation/error messaging, targeted commercial regression. No production mutations, no order creation, no access to 1048.

## Expanded follow-up — actual Acer run, 14.12.2026
RUNNER_COMMIT=3925ed80790006aa6c2a1fa8886b5ec545bb871d
Public comparison (HTTP GET, separate cookie context, no production cart or checkout POST):
- Production /, /oferta/, /privacy-policy/, /individualnyy-zakaz/: HTTP 200, expected page titles/headings; legal pages not password forms. This proves accessibility and document identity, not legal sufficiency.
- Production /checkout/: HTTP 302 in empty public session; redirect not followed. Not a checkout failure or a completed production checkout comparison.
- Production /catalog/: HTTP 404 on runner's assumed path; actual menu target was not discovered in this run. Do not classify as a broken catalog link without resolving actual href.
- Test /, /test/oferta/, /test/privacy-policy/: HTTP 200 in authorized session, expected page identity. Offer checkout anchor targets the accessible document; privacy checkout anchor instead targets /test/checkout/ (LEGAL_SELF_LINK FAIL). D01 confirmed independently again. Correct existing test document URL /test/privacy-policy/.
- Separate clean test context with HTTP credentials but no WP session: HTTP 200 containing WordPress access login form, PASSWORD_FORM True. GUEST_ACCESS_PROBE AUTH_FORM NO_WP_SESSION. Test storefront guest checkout remains HOLD due to staging access gate; no protection bypass attempted.
Mobile emulation 390x844, authorized session, initial basket 39/418 qty1 + 50/718 qty1 (subtotal 2880):
- Both consent controls present and unchecked initially; actual DOM and serialized AJAX verified after offer unchecked (privacy true/offer false), rechecked (true/true), with selected point and total preserved. MOBILE_CONSENT_TOGGLE PASS. Server-side submit validation not exercised; no reliance on verbal Owner confirmation.
- Kazan OM127242, UUID a6df0d81-7783-4f1c-abde-9c65c8db4343 zone4, actual map selection and 250 RUB charge; total 3130; MOBILE_TARIFF PASS; no horizontal overflow in sampled state.
- Quantity increase of existing textile 39/418 from 1 to 2: checkout total 4110, shipping 250; original quantity restored and checkout total 3130. QUANTITY_RESTORE PASS, CHECKOUT_QUANTITY_CHANGE PASS.
- Add pilot curtain parent1038/variation1039 qty1, price5900: checkout total 9030, shipping250; remove only test-added line; original total 3130. COMPOSITION_RESTORE PASS, CHECKOUT_COMPOSITION_CHANGE PASS.
- CART_FINAL_PRESERVED True (original row fingerprints including price/subtotal/variation matched). Individual-order mobile modal shade/photo/qty2 and form fields via existing library: INDIVIDUAL_ORDER_MODAL_MOBILE PASS. Targeted regression, not full rerun of 51 historical tests.
- FOLLOWUP_COMPLETE AJAX 8 JS_ERRORS 0 HTTP_ERRORS 0 BLOCKED 0. Two map AJAX HTTP200 JSON dict, no detected PHP warning markers in eight checkout and two map responses. No claim about full server logs or unobserved external traffic. Mobile emulation, not real handset.
- No orders submitted by runner, no 1048 access or mutation, no payment or shipment. Production public GET only; temporary cart changes restricted to staging and verified restored.
Disposition: FIXED_RATE_CHECKOUT_TEST=PASS_SCOPED; PRIVACY_CHECKOUT_LINK=FAIL; FULL_ACCEPTANCE=NOT_GRANTED.
D02 summary presentation and D03 required region blank in Kazan remain as previously documented; offer link/access and toggling PASS in tested scope. Remaining limitations: address search not independently retested after previous guarded-browser error; fresh guest checkout blocked; production checkout/map/tariff/consent/mobile flows unverified because production cart/session mutation is prohibited; submit-time error validation not executed. Actual catalog URL must be resolved rather than assuming /catalog/. Request Executor fix D01, assess D02/D03, and provide safe staging guest access method without disabling protection. No repeated geography or cart regression needed unless affected by a subsequent fix.

## Final targeted run — address search and catalog, 14.12.2026
RUNNER_COMMIT=b0b377881dee7e5b11bb96feb883967f856bedcb
Actual Owner screenshot and Acer console:
- Production main menu actual Catalog href /shop/, HTTP 200, title Магазин - LoraLeya and H1/H2 Каталог, Готовый набор — всё в одном цвете, Дорожка на стол. CATALOG_TARGET PASS_HTTP_PAGE.
- Staging corresponding actual href /test/shop/, HTTP 200 and same expected title/headings. CATALOG_TARGET PASS_HTTP_PAGE.
- The previous /catalog/ 404 was a QA assumed-path mistake, not a confirmed storefront defect. Catalog finding CLOSED.
- Staging Kazan checkout, original basket 39/418 qty1 + 50/718 qty1 subtotal2880. Map loaded, pickup markers displayed, two MAP_AJAX HTTP200 JSON dict, no detected PHP warning markers. Observed Yandex script responses HTTP200.
- Search input Аделя Кутуя, 16, confirmed by screenshot and SEARCH_DOM target_input true. Transition from service_error false to true, suggestions 0; visible text «Сервер не смог обработать запрос». This address corresponds to a previously successfully selected point OM127242. SEARCH_UI=FAIL_REPRODUCED in guarded Chromium, not an absence of pickup points.
- SEARCH_SUMMARY AJAX 1 JS_ERRORS 0 HTTP_ERRORS 0 BLOCKED 0; CART_PRESERVED True. No blocked route logged in this run. A service-level error is possible even with successful HTTP; full external request payload/response and unguarded browser equivalence not established. Root cause not assigned to theme, 5Post, Yandex key, provider or QA harness without further evidence.
- D04 address search: investigate actual search/geocoder request and response, authorization/key/domain restrictions if relevant; compare ordinary browser with guarded QA, do not expose credentials or weaken staging protections.
- No cart mutations in this run; no order creation, payments, shipment, 1048 access or production mutation.

## Current consolidated independent QA disposition (supersedes earlier historical dispositions)
TASK_ID=LORA-DELIVERY-01
FIXED_RATE_TEST=PASS_SCOPED
DESKTOP_PVZ_SELECTION=PASS
MOBILE_PVZ_SELECTION=PASS_EMULATED
CONSENT_UI_AND_AJAX=PASS_SCOPED
OFFER_LINK_TEST=PASS
PUBLIC_LEGAL_DOCUMENTS_TEST_AND_PRODUCTION=PASS_HTTP_IDENTITY
CATALOG_TEST_AND_PRODUCTION=PASS_HTTP_IDENTITY
CART_QUANTITY_AND_COMPOSITION=PASS_RESTORED
INDIVIDUAL_ORDER_REGRESSION=PASS_SCOPED
D01_PRIVACY_CHECKOUT_SELF_LINK=FAIL_CONFIRMED
D02_DELIVERY_PRESENTATION=UI_FINDING
D03_REQUIRED_REGION_EMPTY=OBSERVATION_VALIDATION_UNVERIFIED
D04_ADDRESS_SEARCH=FAIL_REPRODUCED_ROOT_CAUSE_UNVERIFIED
NEW_GUEST_CHECKOUT=HOLD_STAGING_ACCESS
PRODUCTION_CHECKOUT_INTERACTION=NOT_TESTED_READONLY_SCOPE
ORDER_SUBMIT_VALIDATION=NOT_TESTED_PROHIBITED
FULL_ACCEPTANCE=HOLD
Available authorized tests completed. Executor next: correct D01, investigate D04, assess D02/D03, provide safe guest test access and source identity; then request targeted retest of affected paths only. No repeated tariff geography, mobile/cart or commercial regression without a change affecting them. Production checkout requires a separately approved safe testing strategy; no creation of orders or mutation authorized here. QA library retained on qa/automated-tests; store code untouched.


## Independent acceptance of installed locality checkout — 18.12.2026
TASK_ID=LORA-DELIVERY-01; QA_LOCALITY_STAGING=PASS_SCOPED; PRODUCTION=NOT_AUTHORIZED.
Runner: `qa/delivery_locality_acceptance.py`, commit `7bc94aa15589196b9af5d40c975635075066b775`, blob `7efb10d51d9e059ad6a368e027ba72977c4eb914`. Candidate reviewed before installation: `6ddb49eadd3ad8337aa9d754dd45402f8f4e295d`; GitHub Actions run 50151057803, job 154648551105 independently read: PHP syntax 5 files OK, 62 PHP model tests PASS, 21 JS model tests PASS; 7 manifest entries matched. Prior independent delta model 5 PASS / 1 FAIL (stale displayed total during simulated lookup failure when native checkout events omitted). Executor reported installation and initial Owner PASS; actual guarded checkout displayed working locality/receipt/interface markers. Installed server file hashes not independently read back in this live run.

### Actual staging evidence
Owner supplied complete Acer PowerShell console (SHA256 of supplied text bytes: `cffa4a4fa0bacd368a80cf190560c70a8f77eb3f666e7310768aa69b132726ee`). The first two attempts stopped before site navigation (Windows DPAPI timeout then bundled Chromium launch timeout); successful run used installed Chrome in isolated Playwright context, DPAPI timeout 120s and browser launch timeout 180s. No change to network/submit guards. These startup failures are local QA environment issues, not website failures.

Baseline read-only cart: 39/418 qty1 + 50/718 qty1, subtotal 2880 RUB.

| Case | Result | Observed evidence |
|---|---|---|
| A01_AUTO_REGION_AND_250 | PASS | Saint Petersburg lookup UNIQUE/1; hidden region Санкт-Петербург город; confirmed receipt unlocks map; point 3165b19c-112d-4d04-bc44-98547185f144 zone3; delivery 250, total 3130. |
| A02_CHANGE_PVZ | PASS | Distinct point 3a8f8c7b-f84d-42f9-8c24-6c5d65eb854b zone3; confirmed 250, total 3130. |
| A03_LOOKUP_FAILURE_AFTER_CONFIRMED | PASS | Exactly one simulated 503 on llra_lookup in the browser only after confirmed 250; switch to Kazan. While city remains focused and after blur: token/receipt/UUID/zone absent, map hidden and locked, summary pending, total 2880 (old 250 removed); 3 successful checkout reviews. The previous P1 stale-display concern did not reproduce in actual WooCommerce integration. |
| A04_MOSCOW_OBLAST_FREE | PASS | Ramenskoye UNIQUE/1, hidden region Московская область; point 5f593611-1403-4b39-aa2b-aed64918c9b8 zone2; confirmed summary Бесплатно, total 2880. |
| A05_SWITCH_CARRIER | PASS | 5Post -> CDEK: manual region visible, old UUID/zone/token/receipt and pickup-derived address cleared; manager delivery summary, total 2880. Return to 5Post: fresh token/receipt, hidden region, no old point/zone, pending summary. |
| A06_AMBIGUOUS_LOCALITY | PASS | Берёзовка AMBIGUOUS, 4 distinct option labels, no auto-selection/old point; explicit first option resolves Березовка, Красноярский край, subsequent review receipt ready and pending delivery. |
| A07_ERROR_LINK_DESKTOP | PASS | Synthetic client-side region error decorated and redirected to #billing_city_field; actual focus and visibility true, no horizontal overflow. |
| A08_ERROR_LINK_MOBILE_VIEWPORT | PASS | Same synthetic error at 390x844 viewport: correct target, actual focus, visible field, no horizontal overflow. Not physical mobile device or real submit validation. |

Final console: LOCALITY_ACCEPTANCE_SUMMARY {"PASS": 8, "FAIL": 0, "HOLD": 0} EXPECTED 8 LOOKUPS 5 REVIEWS 21 MAP 13 FAULT_INJECTIONS 1 JS_ERRORS 0 HTTP_ERRORS 0 BLOCKED 0. All 21 checkout reviews and 13 map AJAX responses HTTP 200; no observed PHP warning markers. The intentionally injected 503 is not a real server HTTP error and is counted separately. CART_PRESERVED True (exact cart fingerprints). No order submission, no order 1048 access, payments, shipments, production requests or cart mutations by this runner. No full server log access.

### Disposition and remaining scope
- Targeted installed locality/UI and 0/250 checkout review acceptance: **PASS (8/8)**. D02 separate delivery summary and the targeted D03 region automation now PASS in tested flows. QA-L01/02 manual-switch and async lookup concerns resolved in exercised flow; previous independent model omission of native events is not a verified live defect. P0 aggregate total consistency addressed in source/isolated executor CI; no actual order created to test before-save callbacks. No need to rerun these eight or previously proven broad commerce scenarios without relevant changes.
- This is not full end-to-end order acceptance or production migration approval. Exact installed MU source hashes, actual before-save/Store API behavior, wrong-region PVZ tamper against live review, same-region tuple ambiguity on actual directory, Moscow city on new adapter (Moscow oblast free tested here), fresh guest, and real-device mobile remain outside this run; relevant negative PHP models were verified in CI, but do not replace runtime validation. Prior privacy-link finding not retested here. Yandex address search remains deferred by Owner (separate from simulated locality directory lookup).
- SB-D04 directory complete-cycle/freshness warning remains OPEN; no new automatic refresh or cron approval. Preserve seven-day rejection and independent guard. Production readiness/installation only with GA/SB and separate Owner decision. No repeated inventory or tariff discovery.
