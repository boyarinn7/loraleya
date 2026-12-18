<?php
/** Plugin Name: LoraLeya SB-D04 staging loader */
if (!defined('ABSPATH')) return;
if (rtrim(home_url('/'),'/') !== 'https://loraleya.ru/test'
    || rtrim(site_url('/'),'/') !== 'https://loraleya.ru/test'
    || substr(rtrim(str_replace('\\','/',ABSPATH),'/'),-5) !== '/test'
    || $GLOBALS['wpdb']->base_prefix !== 'wpstg0_') return;
(function () {
    $dir = __DIR__.'/lora-delivery-sync';
    $expected = [
    'sync-cycle.php' => 'be22cb3c5ef5e86320a72c6ad8dd249304fefbf7000fc101112179f122e135da',
    'sync-double-scan.php' => '2a6615215c6cfca02f170be1777562863a12c97ab5fc92d0c4be32edaa9c9720',
    'sync-manifest.php' => 'c47e68017140225a1af944cd3d6f01558260d9ed06051363c5e70cd2bee6657f',
    'sync-notice.php' => '0afaf85f5fc8694d6265880ab4b4ecae1f7092a3dcd7e047b72206cd3dc3c24c',
    'sync-projection.php' => '207d85c2aef8a059fc16d229c5cc4886aeecaafe5235aa962afb5b7f946e2e3b',
    'sync-state-db.php' => '372637f65264be2c3b28bbc0589e0d57db7f83dbc2f81d87a42874d82ca5f42e',
    'sync-state-policy.php' => '7a0575a7677d5d373454fa2c696a53a3c1b68f516edda286bf136a5f2ff0d3b6',
    'sync-wordpress.php' => '697dfba19109a15a97839def25d014f33e089f090e53aeadab87f05a8ec2472e',
    ];
    foreach ($expected as $name => $sha) {
        $path = $dir.'/'.$name;
        if (!is_file($path) || !is_readable($path) || !hash_equals($sha, (string)hash_file('sha256',$path))) {
            error_log('Lora SB-D04: incomplete or changed controller file set');
            return;
        }
    }
    require_once $dir.'/sync-wordpress.php';
})();
