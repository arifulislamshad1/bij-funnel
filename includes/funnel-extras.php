<?php
/**
 * বীজ ফানেল — প্যাক, A/B টেস্ট, কুপন, এক্সট্রা প্রোডাক্ট
 */
if (!defined('ABSPATH')) {
    exit;
}

/* ---------- ভার্সন ৪.৭: প্যাক/ভ্যারিয়েশন, কুপন, A/B টেস্ট ---------- */
function bijf_packs()
{
    static $r = null;
    if ($r !== null) {
        return $r;
    }
    $r = [];
    if (!function_exists('wc_get_product')) {
        return $r;
    }
    $o = bijf_opt();
    foreach (preg_split('/\r\n|\r|\n/', (string) $o['packs']) as $ln) {
        $x = array_map('trim', explode('|', $ln));
        $id = (int) bijf_en($x[0] ?? '');
        if ($id < 1) {
            continue;
        }
        $p = wc_get_product($id);
        if (!$p || $p->get_status() !== 'publish' || !$p->is_purchasable()) {
            continue;
        }
        $pr = (float) preg_replace('/[^0-9.]/', '', bijf_en($x[2] ?? ''));
        if ($pr <= 0) {
            $pr = (float) $p->get_price();
        }
        $sv = mb_strtolower(bijf_en($x[4] ?? ''));
        $shp = null;
        if ($sv !== '') {
            $shp = preg_match('/free|ফ্রি/u', $sv) ? 0 : (float) preg_replace('/[^0-9.]/', '', $sv);
        }
        $r[] = ['p' => $p, 'id' => $id, 'label' => ($x[1] ?? '') !== '' ? $x[1] : $p->get_name(), 'price' => $pr, 'reg' => max(0, (float) $p->get_regular_price()), 'badge' => $x[3] ?? '', 'ship' => $shp];
        if (count($r) >= 6) {
            break;
        }
    }
    return $r;
}
function bijf_ab()
{
    static $v = null;
    if ($v !== null) {
        return $v;
    }
    $o = bijf_opt();
    if (empty($o['ab_on'])) {
        return $v = 'a';
    }
    if (isset($_GET['ab']) && in_array($_GET['ab'], ['a', 'b'], true) && current_user_can('manage_options')) {
        return $_GET['ab'];
    }
    return $v = ($_COOKIE['bijf_ab'] ?? '') === 'b' ? 'b' : 'a';
}
add_action('template_redirect', function () {
    $o = bijf_opt();
    if (empty($o['ab_on']) || isset($_COOKIE['bijf_ab']) || bijf_bot() || !bijf_is_funnel()) {
        return;
    }
    $v = wp_rand(0, 1) ? 'b' : 'a';
    setcookie('bijf_ab', $v, time() + 30 * DAY_IN_SECONDS, '/', '', is_ssl(), true);
    $_COOKIE['bijf_ab'] = $v;
});
function bijf_ncdf($x)
{
    $t = 1 / (1 + 0.3275911 * abs($x) / M_SQRT2);
    $y = 1 - ((((1.061405429 * $t - 1.453152027) * $t + 1.421413741) * $t - 0.284496736) * $t + 0.254829592) * $t * exp(-$x * $x / 2);
    return 0.5 * (1 + ($x < 0 ? -$y : $y));
}
add_action('wp_ajax_nopriv_bijf_coupon', 'bijf_coupon_ajax');
add_action('wp_ajax_bijf_coupon', 'bijf_coupon_ajax');
function bijf_coupon_ajax()
{
    $o = bijf_opt();
    $er = function ($m) {
        wp_send_json_error(['msg' => $m]);
    };
    if (empty($o['coupon_on']) || !class_exists('WC_Coupon') || !wp_verify_nonce(wp_unslash($_POST['_n'] ?? ''), 'bijf_js') || !bijf_rl('cp', 30)) {
        $er('কুপন এখন কাজ করছে না, কিছুক্ষণ পর চেষ্টা করুন।');
    }
    $code = wc_format_coupon_code(sanitize_text_field(wp_unslash($_POST['code'] ?? '')));
    if ($code === '') {
        $er('কুপন কোড লিখুন।');
    }
    $c = new WC_Coupon($code);
    if (!$c->get_id()) {
        $er('কুপন কোডটি সঠিক নয়।');
    }
    $ex = $c->get_date_expires();
    if ($ex && $ex->getTimestamp() < time()) {
        $er('কুপনের মেয়াদ শেষ।');
    }
    $ul = (int) $c->get_usage_limit();
    if ($ul > 0 && (int) $c->get_usage_count() >= $ul) {
        $er('কুপনের ব্যবহারের সীমা শেষ।');
    }
    $q = max(1, min(5, (int) ($_POST['qty'] ?? 1)));
    $pks = bijf_packs();
    $i = (int) ($_POST['pack'] ?? 0);
    $unit = 0;
    $mpc = !empty($_POST['mp']) && bijf_mp_on();
    if ($mpc) {
        $q = 1;
        $unit = 0;
    } elseif ($pks) {
        if (!isset($pks[$i])) {
            $i = 0;
        }
        $unit = $pks[$i]['price'];
    } else {
        $p = bijf_prod();
        $unit = $p ? (float) $p->get_price() : 0;
    }
    $sub = $unit * $q;
    if (!empty($_POST['bump']) && $bm = bijf_bump()) {
        $sub += $bm['price'];
    }
    if (!empty($_POST['xs'])) {
        $xj = json_decode((string) wp_unslash($_POST['xs']), true);
        $xpl = $mpc ? bijf_mitems() : bijf_xprods();
        if (is_array($xj)) {
            foreach ($xj as $xid => $xqq) {
                $xid = $mpc ? sanitize_key($xid) : (int) $xid;
                if (isset($xpl[$xid])) {
                    $xq_ = max(1, min(5, (int) $xqq));
                    $sub += $xpl[$xid]['price'] * $xq_;
                }
            }
        }
    }
    $mn = (float) $c->get_minimum_amount();
    if ($mn > 0 && $sub < $mn) {
        $er('এই কুপনের জন্য ন্যূনতম অর্ডার ৳' . bijf_n($mn) . ' লাগবে।');
    }
    $mx = (float) $c->get_maximum_amount();
    if ($mx > 0 && $sub > $mx) {
        $er('এই অর্ডারে কুপনটি প্রযোজ্য নয়।');
    }
    $t = $c->get_discount_type();
    $a = (float) $c->get_amount();
    $d = $t === 'percent' ? $sub * $a / 100 : ($t === 'fixed_product' ? $a * $q : $a);
    $d = (int) round(min($d, $sub));
    wp_send_json_success(['discount' => $d, 'fs' => $c->get_free_shipping() ? 1 : 0, 'msg' => 'কুপন প্রয়োগ হয়েছে — ছাড় ৳' . bijf_n($d)]);
}
/* এক্সট্রা প্রোডাক্ট */
function bijf_xprods()
{
    static $r = null;
    if ($r !== null) {
        return $r;
    }
    $r = [];
    if (!function_exists('wc_get_product')) {
        return $r;
    }
    $o = bijf_opt();
    $main = (int) get_option('bijf_pid');
    foreach (preg_split('/\r\n|\r|\n/', (string) $o['xprods']) as $ln) {
        $x = array_map('trim', explode('|', $ln));
        $id = (int) bijf_en($x[0] ?? '');
        if ($id < 1 || $id === $main || isset($r[$id])) {
            continue;
        }
        $p = wc_get_product($id);
        if (!$p || $p->get_status() !== 'publish' || !$p->is_purchasable() || !$p->is_in_stock()) {
            continue;
        }
        $pr = (float) preg_replace('/[^0-9.]/', '', bijf_en($x[2] ?? ''));
        if ($pr <= 0) {
            $pr = (float) $p->get_price();
        }
        $r[$id] = ['p' => $p, 'id' => $id, 'label' => ($x[1] ?? '') !== '' ? $x[1] : $p->get_name(), 'price' => $pr, 'reg' => max(0, (float) $p->get_regular_price()), 'desc' => $x[3] ?? '', 'img' => wp_get_attachment_image_url($p->get_image_id(), 'thumbnail')];
        if (count($r) >= 8) {
            break;
        }
    }
    return $r;
}

/* ---------- ভার্সন ৭.৫: একাধিক প্রোডাক্ট মোড (চেকবক্স + ছাড় + ডেলিভারি নিয়ম) ---------- */
function bijf_mp_on()
{
    $o = bijf_opt();
    return !empty($o['mp_on']) && function_exists('wc_get_product');
}
function bijf_mp_img($p)
{
    $id = $p->get_image_id();
    if (!$id && $p->get_parent_id()) {
        $pp = wc_get_product($p->get_parent_id());
        $id = $pp ? $pp->get_image_id() : 0;
    }
    return $id ? wp_get_attachment_image_url($id, 'thumbnail') : '';
}
/* চেকবক্সের তালিকা: প্যাক (না থাকলে প্রধান প্রোডাক্ট) + এক্সট্রা প্রোডাক্ট। কী: p0, p1… / m / x123 */
function bijf_mitems()
{
    static $r = null;
    if ($r !== null) {
        return $r;
    }
    $r = [];
    if (!bijf_mp_on()) {
        return $r;
    }
    if ($pks = bijf_packs()) {
        foreach ($pks as $i => $k) {
            if (!$k['p']->is_in_stock()) {
                continue;
            }
            $r['p' . $i] = ['key' => 'p' . $i, 'p' => $k['p'], 'id' => $k['id'], 'label' => $k['label'], 'price' => $k['price'], 'reg' => $k['reg'], 'desc' => $k['badge'], 'img' => bijf_mp_img($k['p'])];
        }
    } elseif (($p = bijf_prod()) && $p->is_purchasable() && $p->is_in_stock()) {
        $r['m'] = ['key' => 'm', 'p' => $p, 'id' => $p->get_id(), 'label' => $p->get_name(), 'price' => (float) $p->get_price(), 'reg' => max(0, (float) $p->get_regular_price()), 'desc' => '', 'img' => bijf_mp_img($p)];
    }
    foreach (bijf_xprods() as $id => $x) {
        $r['x' . $id] = ['key' => 'x' . $id, 'p' => $x['p'], 'id' => $id, 'label' => $x['label'], 'price' => $x['price'], 'reg' => $x['reg'], 'desc' => $x['desc'], 'img' => $x['img'] ?: ''];
    }
    return $r;
}
/* "সংখ্যা | মান" নিয়মের তালিকা → [['n'=>, 'v'=>, 'pct'=>, 'free'=>], …] (সংখ্যা অনুযায়ী সাজানো) */
function bijf_mp_rules($txt)
{
    $r = [];
    foreach (preg_split('/\r\n|\r|\n/', (string) $txt) as $ln) {
        $x = array_map('trim', explode('|', $ln));
        $n = (int) bijf_en($x[0] ?? '');
        if ($n < 1 || ($x[1] ?? '') === '') {
            continue;
        }
        $v = mb_strtolower(bijf_en($x[1]));
        $free = (bool) preg_match('/free|ফ্রি/u', $v);
        $r[$n] = ['n' => $n, 'v' => $free ? 0.0 : (float) preg_replace('/[^0-9.]/', '', $v), 'pct' => strpos($v, '%') !== false ? 1 : 0, 'free' => $free ? 1 : 0];
    }
    ksort($r);
    return array_values($r);
}
function bijf_mp_pick($rules, $n)
{
    $b = null;
    foreach ($rules as $r) {
        if ($r['n'] <= $n) {
            $b = $r;
        }
    }
    return $b;
}
/* নির্বাচিত লাইন [[আইটেম, পরিমাণ], …] থেকে গণনা */
function bijf_mp_count($lines)
{
    $o = bijf_opt();
    $n = 0;
    foreach ($lines as $l) {
        $n += !empty($o['mp_unit']) ? (int) $l[1] : 1;
    }
    return $n;
}
function bijf_mp_disc($sub, $n)
{
    $r = bijf_mp_pick(bijf_mp_rules(bijf_opt()['mp_disc']), $n);
    if (!$r || $r['v'] <= 0) {
        return 0.0;
    }
    $d = $r['pct'] ? $sub * min(100, $r['v']) / 100 : $r['v'];
    return (float) round(min($d, $sub));
}
function bijf_mp_shipv($n)
{
    $r = bijf_mp_pick(bijf_mp_rules(bijf_opt()['mp_ship']), $n);
    return $r ? (float) $r['v'] : null;
}
/* ফ্রন্টএন্ড JS-এর জন্য কনফিগ */
function bijf_mp_cfg()
{
    $o = bijf_opt();
    $d = [];
    foreach (bijf_mp_rules($o['mp_disc']) as $r) {
        if ($r['v'] > 0) {
            $d[] = [$r['n'], $r['pct'], $r['v']];
        }
    }
    $s = [];
    foreach (bijf_mp_rules($o['mp_ship']) as $r) {
        $s[] = [$r['n'], $r['v']];
    }
    return wp_json_encode(['u' => !empty($o['mp_unit']) ? 1 : 0, 'd' => $d, 's' => $s]);
}
/* ফর্ম থেকে আসা mi[] / mq[] → [[আইটেম, পরিমাণ], …] */
function bijf_mp_lines()
{
    $out = [];
    if (empty($_POST['mi']) || !is_array($_POST['mi'])) {
        return $out;
    }
    $it = bijf_mitems();
    $q = isset($_POST['mq']) && is_array($_POST['mq']) ? $_POST['mq'] : [];
    foreach (array_slice(array_unique(array_map('sanitize_key', wp_unslash($_POST['mi']))), 0, 14) as $k) {
        if (isset($it[$k])) {
            $out[] = [$it[$k], max(1, min(5, (int) ($q[$k] ?? 1)))];
        }
    }
    return $out;
}
