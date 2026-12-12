# LORA-COMMERCE-01 — QA status

SOURCE_COMMIT=09a486a512e2968dffbd99adeb23cd0a46f7b84d
SOURCE_BLOB=7fd39a06809bb414b70522aaa52fa8d5be5fc133
BASELINE=5/5 functional + 6/6 JS/AJAX (legacy)
QA_RUNNER_DEFECT=combined original runner timed out before baseline; not a site defect.
INSTALLATION=PASS_REPORTED_BY_EXECUTOR
TEST_CODE_COMMIT=904cadbb0c2c2e20394a8e7b4fef535f7a5fae99
TEST_CODE_BLOB=0469a904aea38808c7020bcfa49b1955ff898d27
LIVE_READONLY=21/21 PASS
DEFECTS_CONFIRMED=0_IN_TESTED_SCOPE
QA_STATUS=IN_PROGRESS

## Actual Acer console evidence (Owner supplied, 2026-12-12)
Fast-forward 04f528d -> 8ba5a34; py_compile succeeded; AUTH_VAULT_LOADED; both QA_ACCESS_PASS.

| Variation | Shade | Price RUB | Physical stock | Available | API | Desktop UI | Mobile UI |
|---|---|---:|---:|---:|---|---|---|
|1039|Изумрудный|5900|5|5|PASS|PASS|PASS|
|1040|Изумрудный|6500|0|0|PASS|PASS|PASS|
|1041|Бордовый|6100|3|3|PASS|PASS|PASS|
|1042|Бордовый|6700|7|7|PASS|PASS|PASS|
|1044|Белый|2400|6|6|PASS|PASS|PASS|
|1045|Белый|2900|0|0|PASS|PASS|PASS|
|1046|Молочный|2500|4|4|PASS|PASS|PASS|
|1047|Молочный|3000|8|8|PASS|PASS|PASS|

API 8/8; UI groups 4/4 (16 individual selection checks, including zero-stock and excessive-quantity button disabled); modal-to-form regression 3/3; JS/AJAX 6/6 (each errors=0, network=0, http=0, cart=1).
COMMERCE_READONLY_SUMMARY 21 / 21

## Scope and next stage
No cart mutation or checkout in phase 1. No direct server hash readback by QA; source identity based on executor handoff. No external asset or real mobile device coverage. Prices verified in quote response; note stock/availability and buy enable/disable verified in UI, rendered price string not separately asserted. Phase 1 did not cover cart/parent metadata or ordinary add/update paths; see phase 2 below. Legacy table textile purchase, order metadata and stock transition remain pending. Order/stock transition requires safe checkout route and separate permission if destructive. No payment, production or 1C interaction. No defect fix requested from executor at this stage.

## Phase 2 — actual mixed cart run (2026-12-12)
CART_TEST_COMMIT=139f93b6db08c9d3e5b54a95d5ceb6af66e57f27
CART_TEST_BLOB=55a7125f21411c99b83c2d1a9ef5a76080d68dbc
LIVE_CART=17/17 PASS
CLEANUP=PASS
Baseline 3 nonpilot lines, 4 units. Initial attempt stopped safely because cart not empty; revised test preserves existing lines, rejects preexisting pilot items. Intermediate subtotal false failure fixed by HTML entity decoding in QA only. Final actual console:
C01 UI add velvet PASS (5900)
C02 repeated add PASS (3 units, 17700)
C03 repeated overstock PASS
C04 zero velvet PASS
C05 zero tulle PASS
C06 invalid quantity zero PASS
C07 invalid quantity fractional PASS
C08 legacy add tulle PASS (2 units, 4800)
C09 legacy overstock PASS
C10 legacy zero stock PASS
C11 mixed cart PASS
C12 update to exact stock PASS (5 units, 29500)
C13 update overstock PASS
C14 update fractional PASS
C15 reduce quantity PASS (1 unit, 5900)
C16 separate shade PASS (6100)
C17 physical stocks unchanged PASS
QA_CART_CLEANUP PASS (original keys, parent/variation IDs, quantities, attributes, prices, subtotals, count and formatted total restored).
COMMERCE_CART_SUMMARY 17 / 17 EXPECTED 17

Combined new checks 38/38; baseline separate 11/11. No confirmed material site defects in tested scope. Existing table textiles preserved in mixed cart; fresh purchase of table textiles not yet exercised. Cart mutation limited to pilot items 1039/1041/1044 plus rejected attempts for zero-stock pilot IDs. No order created, no stock reduction, no payment. No defect fix requested.

## Executor request — final safe order test
Please provide in work/commerce-01 a precise reviewed route to test a real staging WooCommerce order for one pilot variation without payment, actual delivery, email, webhooks or external integrations. Identify current checkout code, installed gateway and notification/integration hooks, order metadata readback and native stock transition/restoration method. A cart available decrease is not stock reduction. If safe isolation cannot be guaranteed, report HOLD and identify the blocker. Do not change production or trigger an order merely in response to this request. Owner authorization for destructive operations remains separate.

## Phase 3 — additional regression (actual Acer run, 2026-12-12)
EXECUTOR_RESPONSE=38766c0511111284f87238ef1f170146b8ac1603
TEST_REVISION=37c5af1fd9af58da2913e7d02ccd0224430b9fc7
READONLY_PRICE_ASSERTION=21/21 PASS (rerun of phase 1 with additional rendered price assertions on all 8 variations in both viewports; not counted twice)
QA_TEXTILE_BASELINE 3 LINES 4 UNITS
QA_TEXTILE_TARGET 39 69
QA_TEXTILE_ADD PASS
QA_TEXTILE_RESTORE PASS
QA_TEXTILE_SUMMARY 2 / 2
Textile test used existing authenticated test cart, not a separate user account; added one unit of existing variation and restored original quantity, all original cart fingerprints and total matched. API-level regression, not full UI purchase journey.
TOTAL_SCOPED=51/51 (baseline 11 + new 21 + cart 17 + textile 2)
DEFECTS_CONFIRMED=0_IN_TESTED_SCOPE
ORDER_STOCK_QA=HOLD_UNVERIFIED_EXTERNAL_EFFECTS
No browser access to Owner's WP admin/file manager from QA chat; Acer saved credentials are local and not exported. Need current checkout-workflow.php and relevant integration sources plus read-only active plugin/hook inventory as requested in ORDER-QA.md. No live order or stock mutation authorized by this protocol. Prefer existing authorized file manager for source acquisition, then evaluate isolation. No intermediate GA report.

## Phase 4 — staging diagnostic (Owner supplied, 2026-12-12)
STAGING_ADMIN_CHECK=PASS
MODULE_SHA256=cfd940db68ada06cdd0da4705e9d97f79cb299e96fc79fae3b868c2070d725c8 (matches executor manifest)
FUNCTIONS_SHA256=3ca04447b9d9545d9517c8361299fef8a5bd774f84fc70625a9451deded3f69b (matches manifest)
PHP=8.3.37 WP=7.1.3 WC=11.2.1 (as reported)
Active integrations: fivepost 1.0.10, yookassa 2.17.3, wp-mail-smtp 4.9.0. Saved yookassa_epl enabled; runtime availability not established. Enabled WC webhook rows=0; not proof of no other outbound calls. Manage stock yes, holds 60 minutes, HPOS enabled.
Relevant bootstrap callbacks: Fivepost checkout validation/create_order/update_review and Store API checkout hooks; checkout-workflow.php manager gateway process_payment at 454, update_status at 461, release_stock at 469, gateway filter at 494, early-stock reduction filter at 518; WC reserve on checkout_order_created, reduction on processing/completed/payment_complete, restoration on cancelled/failed/pending; YooKassaSecondReceipt callback on processing; transactional emails and SMTP queue; individual-delivery status synchronization. No assumption about callback conditional branches from static map.
Current checkout-workflow.php SHA256=d907c1b4cef08c1b3dda41c1d2d550c7d925c232a6da036d577d06989e43f31a; individual-delivery-payment.php=6dbdec7a4aafa01001d4e324dc0a541f7c377ad21a936fb33654a93a4ca68a59; yookassa-individual-marking.php=3582922dd1380442c4ea23d3d7affd74c8a486ec7e1a27be8c8b82dbe1077fc0. Diagnostic reports names/lines/hashes only, not function bodies. Bootstrap hook snapshot not full checkout/admin lifecycle. HTTP/mail blocks scoped to diagnostic request and do not cover direct transports or later scheduled tasks.
ORDER_STOCK_QA=HOLD_UNVERIFIED_EXTERNAL_EFFECTS. Next obtain checkout-workflow.php actual source (especially lines 339–561) and relevant integration callback bodies for review; do not export credentials. No actual order or stock mutation. Diagnostic file lora-checkout-qa-inspect.php uploaded by Owner; remove when diagnostics finished with Owner action. No intermediate GA report.

## Phase 5 — actual checkout source review
Owner provided checkout-workflow.php; local SHA256 verified d907c1b4cef08c1b3dda41c1d2d550c7d925c232a6da036d577d06989e43f31a matches staging diagnostic.
Lines 405–428: manager-confirmation and delivery metadata set by classic checkout.
Lines 433–488: offline ll_manager_confirmation gateway sets on-hold, releases stock reservation and empties current cart. No online payment invocation in this gateway body.
Lines 494–512: initial checkout restricts to manager gateway if present; if absent returns other gateways. Explicit gateway verification mandatory before submission.
Lines 518–529: early stock reduction blocked for on-hold manager-gateway order.
Lines 550–561: on-hold to pending triggers invoice email.
Expected initial order: only pilot 1039 qty1, correct variation metadata and totals, unpaid on-hold, stock remains 5, reservation released. Initial order must use a separate cart/account context because gateway empties cart. Actual physical decrement belongs to later paid lifecycle; not expected at initial order creation. Existing workflow deliberately leaves on-hold inventory unreserved; potential oversubscription policy question, not a confirmed regression.
ORDER_STOCK_QA=HOLD_UNVERIFIED_EXTERNAL_EFFECTS. Source confirms offline gateway but not absence of email, Fivepost, direct transports, deferred callbacks. Do not simulate payment or set paid status on shared staging. Executor: review this evidence and propose isolated test route with external effects controlled, or explicitly retain HOLD and scope partial acceptance. Request no production changes and no actual payment. QA has not performed any order creation/status changes. Existing 51/51 remains valid.

## Final scoped disposition — 2026-12-12
EXECUTOR_DECISION_COMMIT=77909c811ce9535b72f368c91064e8684f6878d6
EXECUTOR_DECISION_BLOB=2712815abcd50302da8d64a459841c158c57e04e
SHARED_STAGING_CYCLE=COMPLETE
BASELINE=11/11 PASS
NEW_READONLY=21/21 PASS (includes rendered price assertions on rerun)
NEW_CART=17/17 PASS
TEXTILE_REGRESSION=2/2 PASS
TOTAL_SCOPED=51/51 PASS (not exhaustive site coverage)
CONFIRMED_MATERIAL_DEFECTS=0_IN_TESTED_SCOPE
ORDER_CREATION_QA=NOT_RUN
ORDER_METADATA_QA=NOT_RUN
ORDER_STOCK_QA=HOLD_UNVERIFIED_EXTERNAL_EFFECTS
FULL_COMMERCE_ACCEPTANCE=NOT_GRANTED
No verified isolated disposable copy available to QA. No additional shared-staging diagnostics or order mutations planned. Required remaining test: actual checkout and native stock lifecycle in isolated copy with separate DB, outbound network blocked, local mail capture, no live credentials or external queue consumers, explicit Owner authorization where required. Expected initial unpaid order on-hold with stock unchanged; later native decrement exactly once and restoration on permitted cancellation, without actual payment. Existing unpaid-order reservation release is a pre-existing business policy; potential competing unpaid orders should be considered before live sales, not a confirmed regression.
No payment, production or 1C changes performed by QA. No repair requested. QA library retained in branch qa/automated-tests. Diagnostic server file lora-checkout-qa-inspect.php still pending Owner removal; active module must remain. Executor may read this scoped conclusion and prepare joint report for GA; do not claim full acceptance.
