#!/usr/bin/env python3
"""Build a review-only staging bundle from a pinned Git checkout.
No deployment, network or credentials. All paths relative to repository root.
"""
import argparse
import hashlib
import io
import json
from pathlib import Path
import subprocess
import zipfile

ROOT = Path(__file__).resolve().parents[2]
NEW = ROOT / "work/delivery-01-single-scan"
OLD = ROOT / "work/delivery-01-sync-manual"
RUNTIME = (
    "single-scan-a4.php", "single-scan-yookassa.php", "single-scan-admin.php", "single-scan-candidate.php",
    "single-scan-checkout.php", "single-scan-core.php",
    "single-scan-dispatch.php", "single-scan-dispatch-inputs.php", "single-scan-notice.php", "single-scan-shipment-contract.php", "single-scan-shipment-expected.php", "single-scan-shipment-reservation.php",
    "single-scan-order-flags.php", "single-scan-order-review.php",
    "single-scan-publish.php", "single-scan-readonly.php",
    "single-scan-vendor.php", "single-scan-wordpress.php",
)
REPLACEMENTS = (
    "lora-delivery-checkout-fix-r3.php",
    "lora-delivery-locality-adapter.php",
    "lora-delivery-order-guard.php",
)
DEPS = ("sync-manifest.php", "sync-projection.php")
OLD_ROOT = {
    "lora-delivery-checkout-fix-r3.php": ROOT / "archive/delivery-01/2026-12-16/sources/lora-delivery-checkout-fix-r3.php",
    "lora-delivery-locality-adapter.php": ROOT / "work/delivery-01-completion/lora-delivery-locality-adapter.php",
    "lora-delivery-order-guard.php": OLD / "integration/lora-delivery-order-guard.php",
    "lora-delivery-sync-loader.php": OLD / "integration/lora-delivery-sync-loader.php",
}
OLD_RUNTIME = (
    "sync-cycle.php", "sync-double-scan.php", "sync-manifest.php",
    "sync-notice.php", "sync-projection.php", "sync-state-db.php",
    "sync-state-policy.php", "sync-wordpress.php",
)
def sha(data):
    return hashlib.sha256(data).hexdigest()

def load(path):
    if not path.is_file() or path.is_symlink():
        raise ValueError(f"Missing regular file: {path}")
    return path.read_bytes()

def make_loader(runtime_hashes):
    # Fail closed until QA has authorized installation, and until the exact
    # legacy writer and rollback hold have been removed during maintenance.
    pairs = "\n".join(f"        '{p}' => '{h}'," for p, h in sorted(runtime_hashes.items()))
    return ("""<?php
/** Plugin Name: LoraLeya single-scan staging loader (review candidate) */
if (!defined('ABSPATH')) return;
if (rtrim(home_url('/'),'/')!=='https://loraleya.ru/test'
    ||rtrim(site_url('/'),'/')!=='https://loraleya.ru/test'
    ||substr(rtrim(str_replace('\\\\','/',ABSPATH),'/'),-5)!=='/test'
    ||$GLOBALS['wpdb']->base_prefix!=='wpstg0_') return;
(function(){
    $dir=__DIR__;
    if (defined('LLSD_ROLLBACK_HOLD')
        ||is_file($dir.'/lora-delivery-sync-rollback-hold.php')
        ||is_file($dir.'/lora-delivery-sync-loader.php')) {
        error_log('Lora single scan: legacy/hold conflict');
        return;
    }
    $expected=[
""" + pairs + """
    ];
    foreach($expected as $name=>$sha){
        $p=$dir.'/'.$name;
        if(!is_file($p)||!is_readable($p)||!hash_equals($sha,(string)hash_file('sha256',$p))){
            error_log('Lora single scan: incomplete or changed reviewed package');
            return;
        }
    }
    require_once $dir.'/delivery-01-single-scan/single-scan-wordpress.php';
    lls1_wp_register();
})();
""").encode("utf-8")

def assemble():
    files = {}
    runtime_hashes = {}
    for name in RUNTIME:
        path = "delivery-01-single-scan/" + name
        data = load(NEW / name)
        files["review-mu/" + path] = data
        runtime_hashes[path] = sha(data)
    for name in DEPS:
        path = "delivery-01-sync-manual/" + name
        data = load(OLD / name)
        files["review-mu/" + path] = data
        runtime_hashes[path] = sha(data)
    for name in REPLACEMENTS:
        data = load(NEW / "integration" / name)
        files["review-mu/" + name] = data
        runtime_hashes[name] = sha(data)
    files["review-mu/lora-delivery-single-scan-loader.php"] = make_loader(runtime_hashes)
    # Archived Git baselines are for comparison, never a substitute for a
    # backup/readback of the actual installed bytes.
    for name, path in OLD_ROOT.items():
        files["reference-old/" + name] = load(path)
    for name in OLD_RUNTIME:
        files["reference-old/lora-delivery-sync/" + name] = load(OLD / name)
    files["maintenance-hold/lora-delivery-sync-rollback-hold.php"] = load(
        OLD / "integration/lora-delivery-sync-rollback-hold.php")
    files["private-cli/a4-notice-cli.php"] = load(NEW / "a4-notice-cli.php")
    files["A4.md"] = load(NEW / "A4.md")
    files["QA-HANDOFF.md"] = load(NEW / "QA-HANDOFF.md")
    files["STATUS.md"] = load(NEW / "STATUS.md")
    commit = subprocess.check_output(["git", "rev-parse", "HEAD"], cwd=ROOT, text=True).strip()
    manifest = {
        "commit": commit, "status": "REVIEW_ONLY_DO_NOT_INSTALL",
        "scope": "test/wpstg0_", "files": {p: sha(v) for p, v in sorted(files.items())},
    }
    files["MANIFEST.json"] = (json.dumps(manifest, ensure_ascii=False, indent=2)+"\n").encode()
    return files

def zip_bytes(files):
    stream = io.BytesIO()
    with zipfile.ZipFile(stream, "w", compression=zipfile.ZIP_DEFLATED, compresslevel=9) as z:
        for path, data in sorted(files.items()):
            info = zipfile.ZipInfo(path, (2026, 12, 19, 0, 0, 0))
            info.compress_type = zipfile.ZIP_DEFLATED
            info.external_attr = 0o100644 << 16
            z.writestr(info, data, compress_type=zipfile.ZIP_DEFLATED, compresslevel=9)
    return stream.getvalue()

def verify(data):
    with zipfile.ZipFile(io.BytesIO(data)) as z:
        if len(z.namelist()) != len(set(z.namelist())):
            raise ValueError("Duplicate archive paths")
        m = json.loads(z.read("MANIFEST.json"))
        if set(m["files"]) != set(z.namelist()) - {"MANIFEST.json"}:
            raise ValueError("Manifest path mismatch")
        for p, digest in m["files"].items():
            if sha(z.read(p)) != digest:
                raise ValueError("Manifest digest mismatch")
        return len(m["files"])

def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--out", type=Path, required=True)
    args = parser.parse_args()
    files = assemble()
    data = zip_bytes(files)
    count = verify(data)
    if zip_bytes(files) != data:
        raise ValueError("Non-deterministic build")
    args.out.parent.mkdir(parents=True, exist_ok=True)
    args.out.write_bytes(data)
    args.out.with_suffix(".sha256").write_text(f"{sha(data)}  {args.out.name}\n", encoding="ascii")
    print(f"{count} PACKAGE FILES VERIFIED; deterministic archive; REVIEW_ONLY")

if __name__ == "__main__":
    main()
