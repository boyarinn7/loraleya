# SB-D04 single scan — checkpoint 1, 2026-12-19
BASE=e512d31fd0f8bc7bcd1bf6789afc88806f1e38df
APPROVAL=98cc1b6f5912c46eaac4b3bc9665866cfeba270c
SB_REVIEW=9b8a759e175f2191e7cd958d4cd5f869050ffbc1
STATUS=DRAFT_CORE_ONLY / DO_NOT_INSTALL

Owner's phpMyAdmin screenshot confirms wpstg0_options and wpstg0_fivepost_pickup_points are both InnoDB. This permits a same-connection transaction in principle; does not yet prove transactional publishing, no reconnect, lock ownership, actual schema/trigger behavior or deployment. Prior staging accepted delivery stays unchanged. No site or API calls.

Implemented a separate pure core (no hooks) for independent published proof/attempt state, NORMAL/DEGRADED/UNSAFE, failure counter, single-manifest vs local projections, aggregate delta, generation transitions; reuse existing manifest. No live integrity certification from a count, old date, or failed download. Tests cover new pure logic only; no earlier acceptance is reopened. A complete unchanged candidate must be checked against actual working table; no unnecessary rewrites, but vendor date filters need addressed compatibility.

## Configurator: narrow confirmation, not new research
Prior CONFIGURATION-JOURNAL.md at 9e64298b437728d3ede41fabf19dc1abe51f3f60 identifies fivepost/classes/fivepost-wp.class.php:98 wp_ajax_five_post_send_order, handler 2472–2774 and outgoing Send(). This is a feasible early server-side interception point; all effective paths and posted form/metadata binding still require exact confirmation. Please provide exact 1.0.12 writer mapping, including gabs_hash, complete rate/work_hours storage, inactive-row semantics, date_sync and any dependent tables, and confirm any native date_sync filters (including 10-day rate/point selection) and all actual shipment paths. Do not repeat tariff/API research or send a shipment. Use current archived evidence or exact vendor file. Confirm supported way to keep valid old points available without falsifying dates. Test guard remains unchanged.

## Next implementation gates
- Reuse B read-only page capture and existing manifest/lock; candidate rows separate, bounded and durable. No in-place A, no second network scan. Check actual schema/indexes/engine at runtime. Candidate delta aggregate plus approved anomaly policy before replacing; no threshold invented here.
- Use one non-reconnecting transaction connection, no DDL during transaction, verify actual active projection before commit, CAS proof/attempt in same transaction, verify uncertain commit outcome before retry. Do not fabricate old proof. Old snapshot remains available during download only if proven intact; no manual resets. Do not start new runtime until prior abandoned request safely resolved.
- Existing R3 line 41 and completion adapter lines 171–186 enforce 7-day date_sync. Vendor calculator has a historical 10-day date filter in provided source; exact path/version/current semantics need confirmation. Do not remove all price TTLs, invent timestamps or patch vendor blindly. Preserve SB-D01/D02 and checkout generation binding.
- Server flag on degraded orders, including unsent orders when degradation starts; pre-checkout notice, binding order/UUID/zone/conditions/manager/date, invalidation on change, no transmission until checked. Existing native admin AJAX route alone is not proof of complete coverage; verify all paths before release.
- No automation, no production, no real shipment/payment/email. No conclusion on old 502 root cause. Prior files and loader not modified. Next address only affected delta.

## Checkpoint 2 — transactional publication kernel
Checkpoint 1 CI: run 50433985713, job 155614037250, personally read logs: 27 PASS and PHP lint PASS.

New kernel uses one caller-owned mysqli connection without wpdb reconnect/retry, common named mutex, exact state/manifest/candidate binding, schema/engine/unique index checks, reviewed anomaly decision, local verification and state CAS before COMMIT. It leaves inactive historical rows and stable point_id; unchanged effective set does not rewrite rows. Any pre-commit exception rolls back; lost COMMIT response is explicitly unknown and must be reconciled, not automatically retried. No DDL in publication. Separate MySQL fixture test exercises real transaction and fault after writes. No vendor mapping or WordPress runtime integration claimed. Candidate table creation/page persistence and lifecycle, exact writer mapping, stale-order flags, gate on all shipment routes, and runtime checks remain.

Correction to checkpoint 1: the archived exact shipping.class.php text shows its 10-day date_sync predicate COMMENTED OUT in _prepare_points_filter. Do not treat it as an active filter. Still verify map and any other native route, and address the explicit seven-day R3/locality guards. No vendor file modifications.

Checkpoint 2 CI run 50434810860, job 155616760676, personally read logs: PHP lint PASS, 27 core PASS, 14 SQL PASS on disposable MySQL 8.0. Includes exact rollback of live rows and state on injected failure after mutation, preservation of point_id/inactive history and unchanged dates, stale state and mutex refusal. Fixture not the live WordPress schema. Refined schema gate to support explicit date_sync DEFAULT CURRENT_TIMESTAMP used by the archived vendor schema; fixture now includes this default. Added point_id unique check.

## Checkpoint 3 — order review model
Added pure server-side decision/confirmation functions: sticky red flag on unsent degraded orders, flag remains after global refresh, verify order ID/UUID/zone/conditions/review revision, actual manager identity/date/source and positive confirmation of availability/limits/tariff. Proposed confirmation in the Moscow day of dispatch as advised by SB. Existing guards remain mandatory and UNSAFE remains denied. Missing flag cannot bypass review while DEGRADED. No WooCommerce hook or actual transmission allowed by these files. Runtime must bind to actual saved order AND actual shipment inputs, use capability/nonce and protect all send routes; map alone cannot prove parcel eligibility/tariff. No commercial payment or refund policy assumed. Do not install.

Remaining material dependencies: exact vendor writer mapping (including gabs_hash, JSON representation, inactive semantics), durable candidate-page staging and runtime integration, exact shipment entry routes and posted parameters, actual host transaction duration, staging order and API acceptance. Addressed Configurator request in checkpoint 1 remains. No repeated broad research, no change to staging or production.
