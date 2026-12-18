<?php
/** Pure SB-D04 policy; draft only, not a WordPress plugin. UTC epoch seconds. */

/* No caller can infer availability from an individual PVZ date or vendor option. */
function llsd_policy($state, $now) {
    $result = ['allow'=>false, 'generation'=>null, 'notice'=>'UNVERIFIED', 'age'=>null];
    if (!is_int($now) || $now <= 0 || !is_array($state) || ($state['schema'] ?? null) !== 1) return $result;
    $phase = $state['phase'] ?? null;
    if ($phase === 'UPDATING' || $phase === 'FAILED') {
        $result['notice'] = $phase;
        return $result;
    }
    if ($phase !== 'VERIFIED') return $result;
    $last = $state['last_verified_full_sync'] ?? null;
    $generation = $state['generation'] ?? null;
    if (!is_int($last) || $last <= 0 || $last > $now || !is_string($generation)
        || !preg_match('/\A[0-9a-f]{64}\z/D', $generation)) return $result;
    $age = $now - $last;
    $result['age'] = $age;
    if ($age >= 7 * 86400) {
        $result['notice'] = 'EXPIRED';
        return $result;
    }
    $result['allow'] = true;
    $result['generation'] = $generation;
    $result['notice'] = $age >= 5 * 86400 ? 'REFRESH_DUE' : 'OK';
    return $result;
}

/* Comparing current and bound generations invalidates pre-refresh prices, including zero. */
function llsd_matches_generation($state, $now, $bound) {
    $policy = llsd_policy($state, $now);
    return $policy['allow'] && is_string($bound) && hash_equals($policy['generation'], $bound);
}
