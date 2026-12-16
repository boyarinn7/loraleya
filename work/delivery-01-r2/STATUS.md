# LORA-DELIVERY-01 — R2 development checkpoint
Date: 2026-12-16. PLAN_REV=R2. SB_PLAN_REVIEW=REVIEW_OK. GA_PLAN_ACCEPTANCE=GRANTED. STAGING_IMPLEMENTATION=AUTHORIZED. Owner explicitly authorized Git publication in this work branch.
STATUS=DEVELOPMENT_ONLY. DO_NOT_INSTALL. FULL_ACCEPTANCE=HOLD. PRODUCTION_ACCEPTANCE=NOT_GRANTED.

## Sources
- Base: 12469ff51d95857a6f77f716a2bd0110ded8855d, archive/delivery-01/2026-12-16/HANDOVER.md and R3 / Interface R1.
- Configurator contract: 9e64298b437728d3ede41fabf19dc1abe51f3f60, docs/5post/CONFIGURATION-JOURNAL.md §§10–11.
- SB review of accepted plan: 0e10852ed70d0bcd05b857211e4b408ac59b0bae, sb/reviews/LORA-DELIVERY-01/2026-12-16-R2.md.

## Current artifacts
- lora-delivery-order-guard.php: independent classic checkout validation and pre-save guard; fails closed when adapter callback is missing or fails. Installing this incomplete module alone will deliberately block 5Post order placement on test.
- lora-delivery-locality-core.php: read-only lookup and tuple identity checks; no AJAX/UI integration, no vendor SQL interception. The vendor schema remains an explicit dependency.
- test-order-guard.php and test-locality-core.php: local model tests; not a WordPress integration test, not independent QA.

## Reproduction
From this directory, PHP CLI:
```sh
php -l lora-delivery-order-guard.php
php -l lora-delivery-locality-core.php
php -l test-order-guard.php
php -l test-locality-core.php
php test-order-guard.php
php test-locality-core.php
```
Actual repeat run on PHP 8.4.24: lint 4/4 PASS; guard 15/15 PASS; locality 15/15 PASS. Simulated verifier exception intentionally emits a generic log message. No database or live WooCommerce runtime exercised. Four PHP blobs checked against local git hash-object: match.

## Remaining
- Verify vendor map extension point and safe full-cycle refresh contract from exact 5Post version; no repeated inventory or tariff investigation.
- Complete locality UI, server-side quote binding and verification against actual order shipping lines and cart, integration with native R3, visible errors, directory refresh and operational controls.
- Verify fail-closed behavior against actual chosen rate, missing adapter, multiple packages, stale directory and invalid inputs in staging. No order placement or external effects without isolated environment and explicit permission.
- Prepare controlled staging installer, independent QA and production transfer/rollback plan. No production modification; preserve existing guards and payment flow. D04 Yandex and broader update diagnostics deferred.
No server files changed in this checkpoint. No installation authorized by this document.
