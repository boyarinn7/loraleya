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
