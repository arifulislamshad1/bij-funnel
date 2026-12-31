<?php
/**
 * বীজ ফানেল — সাধারণ হেল্পার, বাংলাদেশ সময়, IP/বট, লক, ডিফার
 */
if (!defined('ABSPATH')) {
    exit;
}

function bijf_bn($s)
{
    return strtr((string) $s, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);
}
function bijf_en($s)
{
    return strtr((string) $s, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
}
function bijf_opt($reset = false)
{
    static $c = null; /* একই রিকোয়েস্টে বারবার হিসাব না করে একবারই বানায়; সেটিংস বদলালে নিচের হুকে রিসেট */
    if ($reset === true) {
        $c = null;
        return [];
    }
    if ($c === null) {
        $o = get_option('bijf_o', []);
        foreach (bijf_fields() as $k => $f) {
            if (is_array($f) && !isset($o[$k])) {
                $o[$k] = $f[2];
            }
        }
        $c = $o;
    }
    return $c;
}
foreach (['add_option_bijf_o', 'update_option_bijf_o', 'delete_option_bijf_o'] as $bijf_h) {
    add_action($bijf_h, function () {
        bijf_opt(true);
    });
}
unset($bijf_h);
function bijf_rows($t, $m)
{
    $r = [];
    foreach (preg_split('/\r?\n/', (string) $t) as $l) {
        $p = array_map('trim', explode('|', $l));
        if (count($p) >= $m && $p[0] !== '') {
            $r[] = $p;
        }
    }
    return $r;
}
function bijf_bump()
{
    $o = bijf_opt();
    if (empty($o['bump_on']) || !function_exists('wc_get_product')) {
        return false;
    }
    $b = wc_get_product((int) $o['bump_pid']);
    if (!$b || $b->get_status() !== 'publish' || !$b->is_purchasable() || $b->get_id() === (int) get_option('bijf_pid')) {
        return false;
    }
    $pr = (int) $o['bump_price'] > 0 ? (float) $o['bump_price'] : (float) $b->get_price();
    return ['p' => $b, 'price' => $pr, 'reg' => (float) $b->get_regular_price()];
}
function bijf_pg($k)
{
    $p = get_option('bijf_pg', []);
    return !empty($p[$k]) ? get_permalink($p[$k]) : home_url('/');
}
function bijf_prod()
{
    return function_exists('wc_get_product') ? wc_get_product((int) get_option('bijf_pid')) : false;
}
function bijf_bot()
{
    return (bool) preg_match('/bot|crawl|spider|slurp|preview|facebookexternalhit|headless|lighthouse/i', (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
}
/* বিশ্বস্ত প্রক্সি রেঞ্জ (Cloudflare)। ফিল্টার দিয়ে বদলানো যাবে (যেমন Nginx/লোড ব্যালেন্সারের IP যোগ করতে)। */
function bijf_trusted_proxies()
{
    $r = ['173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22'];
    return (array) apply_filters('bijf_trusted_proxies', $r);
}
/* IP কি CIDR-এর ভেতরে? (IPv4 ও IPv6) */
function bijf_ip_in_cidr($ip, $cidr)
{
    $parts = explode('/', $cidr, 2);
    $net = @inet_pton($parts[0]);
    $bin = @inet_pton($ip);
    if ($net === false || $bin === false || strlen($net) !== strlen($bin)) {
        return false;
    }
    $bits = isset($parts[1]) ? (int) $parts[1] : strlen($net) * 8;
    $bytes = intdiv($bits, 8);
    $rem = $bits % 8;
    if ($bytes && substr($net, 0, $bytes) !== substr($bin, 0, $bytes)) {
        return false;
    }
    if ($rem === 0) {
        return true;
    }
    $mask = chr((0xFF << (8 - $rem)) & 0xFF);
    return (ord($net[$bytes]) & ord($mask)) === (ord($bin[$bytes]) & ord($mask));
}
function bijf_is_trusted_proxy($ip)
{
    foreach (bijf_trusted_proxies() as $c) {
        if (bijf_ip_in_cidr($ip, $c)) {
            return true;
        }
    }
    return false;
}
/* ক্লায়েন্টের আসল IP। প্রক্সি হেডার (CF-Connecting-IP) শুধু তখনই মানা হয় যখন সরাসরি সংযোগ বিশ্বস্ত প্রক্সি থেকে আসে —
 * নইলে যে কেউ হেডার জাল করে রেট-লিমিট ও গ্রাহক-IP বদলে দিতে পারত। */
function bijf_ip()
{
    $remote = sanitize_text_field($_SERVER['REMOTE_ADDR'] ?? '');
    if ($remote !== '' && bijf_is_trusted_proxy($remote)) {
        $cf = trim(sanitize_text_field($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''));
        if ($cf !== '' && filter_var($cf, FILTER_VALIDATE_IP)) {
            return $cf;
        }
    }
    return $remote;
}
function bijf_rl($k, $max)
{
    $r = 'bijf_rl_' . $k . '_' . md5(bijf_ip());
    $c = (int) get_transient($r);
    if ($c >= $max) {
        return false;
    }
    set_transient($r, $c + 1, HOUR_IN_SECONDS);
    return true;
}
function bijf_ph($s)
{
    return substr(preg_replace('/\D/', '', bijf_en((string) $s)), -11);
}
/* ---------- ভার্সন ৫.০ ---------- */
$GLOBALS['bijf_dq'] = [];
function bijf_defer($fn)
{
    $GLOBALS['bijf_dq'][] = $fn;
    static $hk = false;
    if (!$hk) {
        $hk = true;
        add_action('shutdown', 'bijf_defer_flush', 98);
    }
}
function bijf_defer_flush()
{
    $q = $GLOBALS['bijf_dq'];
    $GLOBALS['bijf_dq'] = [];
    if (!$q) {
        return;
    }
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    } elseif (function_exists('litespeed_finish_request')) {
        litespeed_finish_request();
    }
    foreach ($q as $f) {
        try {
            $f();
        } catch (Throwable $e) {
        }
    }
}
/* অ্যাডমিন নিজে (অসম্পূর্ণ অর্ডার অ্যাপ্রুভ/Purchase পাঠান) ইভেন্ট পাঠালে "অ্যাডমিনকে ট্র্যাক করবেন না" সেটিং ও অ্যাডমিনের কুকি/UA যেন বাধা না হয় */
function bijf_force($set = null)
{
    static $f = false;
    if ($set !== null) {
        $f = (bool) $set;
    }
    return $f;
}
function bijf_lock($k)
{
    global $wpdb;
    $n = 'bijf_lk_' . $k;
    if ($wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,'no')", $n, (string) time()))) {
        return true;
    }
    /* মেয়াদ-শেষ লক দখল: একটি অ্যাটমিক UPDATE — শুধু একটি রিকোয়েস্ট সফল হবে (affected rows = 1) */
    $took = $wpdb->query($wpdb->prepare("UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s AND CAST(option_value AS UNSIGNED) < %d", (string) time(), $n, time() - 30));
    return (int) $took === 1;
}
function bijf_unlock($k)
{
    global $wpdb;
    $wpdb->delete($wpdb->options, ['option_name' => 'bijf_lk_' . $k]);
}

/* ------------------------------------------------------------------
 * বাংলাদেশ সময় (Asia/Dhaka, UTC+6)
 * ওয়ার্ডপ্রেসের টাইমজোন UTC বা অন্য কিছু থাকলেও প্লাগইনের সব সময় BDT-তে দেখাবে।
 * Facebook/GA4-এ যাওয়া event_time সবসময় Unix timestamp (UTC-নিরপেক্ষ) — সেটা বদলানো হয়নি।
 * ------------------------------------------------------------------ */
function bijf_tz()
{
    static $tz = null;
    if ($tz === null) {
        $tz = new DateTimeZone('Asia/Dhaka');
    }
    return $tz;
}
/* Unix timestamp → BD সময়ের ফরম্যাট করা টেক্সট (ts না দিলে এখনকার সময়) */
function bijf_date($fmt = 'Y-m-d H:i:s', $ts = null)
{
    return wp_date($fmt, $ts === null ? time() : (int) $ts, bijf_tz());
}
/* BD দেয়ালঘড়ির টেক্সট ("2026-10-22 22:52:08", ডেটাবেসে যেভাবে রাখা হয়) → Unix timestamp */
function bijf_wall_ts($mysql)
{
    $d = date_create_from_format('Y-m-d H:i:s', (string) $mysql, bijf_tz());
    return $d ? $d->getTimestamp() : 0;
}
/* এরর/নোটের জন্য ছোট টাইমস্ট্যাম্প: "২২/১০ রাত ১০:৫২ BDT" ধরনের */
function bijf_stamp()
{
    return bijf_date('d/m/Y h:i A') . ' BDT';
}
