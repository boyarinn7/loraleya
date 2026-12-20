# SB-D04 / A1 — narrow recovery of v1, review candidate

BASE_RUNTIME=dcb8a7efab31618dabafd627170d8b918af578ff  
SCOPE=https://loraleya.ru/test/ / wpstg0_options  
STATUS=REVIEW_ONLY_DO_NOT_INSTALL  
PRODUCTION=FORBIDDEN

A1 preflight reported by WP Operator: FTPS home directory matches test MU root, local backup 13/13, 12/12 reference comparisons, unchanged test guard, old phase UPDATING, JSON_TYPE(inflight) reported NULL. Report is not independent proof of server activity; SQL NULL may mean missing path, not explicit JSON null.

## Why this delta

The pinned v1 code has a single serialized writer shared by old AJAX begin/step and controlled native page calls. Each page reserves durable inflight before API/writes, holds the common named mutex, and clears the claim only after completion/failure. The existing recovery transition is deliberately CLI-only and accepts externally established quiescence. We do not have verified WP-CLI or a process monitor. This helper is a **new proposed narrow recovery path only for an explicitly null claim**. It is not a replacement for inflight recovery, does not claim global drain, and cannot certify previous directory contents.

Use maintenance hold plus exclusion of all old refresh initiators, exact old source and guard hashes, runtime hook checks, shared nonblocking writer mutex, exact current snapshot, and v1 transition `llsd_cycle_abandon`. The update additionally checks ownership of the mutex on the actual SQL connection and performs a binary compare-and-swap on the one staging option; preserves all other state, manifests, rows, timestamps and evidence; verifies readback; never retries an unknown result. No SQL runs on install and no API, orders, payments, mail or production operations. The helper does not reset a reservation, set a verification timestamp, publish v2 or bypass an unknown state.

## Before admission — review only

- Run PHP lint and the isolated fixture `php test-v1-abandon.php` on a PHP runner. Model fixture tests transition and simulated lock/CAS behavior. The separate disposable MySQL fixture tests the exact lock predicate and raw CAS on real SQL without any credentials to loraleya.ru. Neither is live WordPress integration. Require positive QA for the narrow delta; do not reopen unrelated checks. Explicitly acknowledge the risk-based replacement of full worker drain by targeted conflict exclusion and its stated limits.
- Before server writes, Owner must separately authorize installation and one recovery action. Do not infer this from A0/preflight or review approval.
- Confirm old browser refresh tabs are closed, no other authorized operator/administrator is initiating refresh, no manually scheduled v1/native refresh. If a separate initiator is identified, exclude it before proceeding. No stopping production or changes to shared cron. Existing test guard remains untouched. Restore path is the actual local backup; not reference-old.
- Use only the initialized FTPS TEST account. Panel home path is evidence, not proof of a forced server chroot; never attempt escape. No expanded credentials.

## Operator — only after admission

1. Use the preflight backup and pinned package; compare the maintenance-hold file and helper hashes against approved Git/CI. Do not install review-mu or replace old runtime yet. Use a same-directory temporary non-PHP upload, verify uploaded bytes, then rename to final name and verify readback. If rename/write fails stop; no destructive test of permissions.
2. Upload the exact existing `maintenance-hold/lora-delivery-sync-rollback-hold.php` first. SHA-256 `51b2e71cad2232e40bc80d897c72644bcc8e5efae52c520166418fbf602f74b9`. Then upload the approved `lora-delivery-v1-abandon.php` to MU root. Preserve old loader, all support files and guard.
3. In an existing authorized test WordPress admin session (both manage_options and manage_woocommerce), open **Tools / Завершение v1**; no new account or password sharing. If the operator lacks this session, Owner can perform the one click via existing session. GET shows phase and explicit-null status only. Any HOLD, missing UI, guard mismatch, busy mutex, unknown state, or non-null/missing inflight => stop. Do not change the state or retry.
4. Only when phase UPDATING / INFLIGHT_EXPLICIT_NULL YES and operator has excluded other refresh initiators, check the confirmation and click **Завершить v1 один раз**. POST protected by capability, nonce, snapshot digest and writer lock. No browser repeat. After success page shows FAILED/STOPPED and explicit null. No real API query.
5. Read back once more using the existing authorized read-only phpMyAdmin session; do not show tokens or raw option data:

```sql
SELECT JSON_UNQUOTE(JSON_EXTRACT(option_value,'$.phase')) AS phase,
       JSON_UNQUOTE(JSON_EXTRACT(option_value,'$.stage')) AS stage,
       JSON_CONTAINS_PATH(option_value,'one','$.inflight') AS inflight_present,
       JSON_TYPE(JSON_EXTRACT(option_value,'$.inflight')) AS inflight_type,
       JSON_UNQUOTE(JSON_EXTRACT(option_value,'$.error')) AS error_code
FROM wpstg0_options
WHERE option_name='ll_delivery_sync_state_v1';
```

Expected: FAILED, STOPPED, 1, JSON NULL, OPERATOR_ABANDONED. Keep hold and temporary helper in place. Report exact hashes, state outcome, and any error. If state changes between checks or result uncertain, HOLD and read-only review; no second recovery attempt. Require fresh legacy-state check before A2, because a request that bootstrapped before installing hold is not proven terminated by the helper. In A2 remove old loader first and helper only under active hold; remove hold only per approved A2 procedure. No real shipments; production HOLD.

No PHP process enumeration is claimed. No provider wait is cleared; confirm provider cooldown separately before A3. This helper does not admit A2/A3 or close the separate external notification or SEND gates.

## Failure / rollback

Keep maintenance hold in place. If only helper upload causes a PHP fatal, after confirming test scope use FTPS to remove exactly that newly uploaded helper and verify test site responds; leave verified hold and old guard. Do not restore old state by SQL. If update outcome is unknown, only read state and report. Never restore shared database. If any baseline hash differs, no state write; report the filename discrepancy from read-only checksum comparison.
