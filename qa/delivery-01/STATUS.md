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
