<?php
/**
 * বীজ ফানেল — Telegram / WhatsApp অ্যালার্ট
 */
if (!defined('ABSPATH')) {
    exit;
}

/* ---------- ভার্সন ৪.৯: অর্ডার অ্যালার্ট (Telegram / WhatsApp) ---------- */
function bijf_wa_num($ph)
{
    $d = preg_replace('/\D/', '', (string) $ph);
    if (strpos($d, '01') === 0) {
        $d = '88' . $d;
    }
    return $d;
}
function bijf_msg($ord, $kind)
{
    if ($kind !== 'new') {
        $lb = $kind === 'up' ? 'আপসেল' : 'ডাউনসেল';
        return '➕ ' . $lb . ' গৃহীত — অর্ডার #' . $ord->get_id() . "\n💰 নতুন মোট: ৳" . bijf_n($ord->get_total()) . "\n🔗 " . $ord->get_edit_order_url();
    }
    $it = [];
    foreach ($ord->get_items() as $x) {
        $it[] = '• ' . $x->get_name() . ' × ' . $x->get_quantity() . ' — ৳' . bijf_n($x->get_total());
    }
    $ship = (float) $ord->get_shipping_total();
    $disc = (float) $ord->get_discount_total();
    $z = $ord->get_shipping_method();
    $ph = $ord->get_billing_phone();
    $m = "🛒 নতুন অর্ডার #" . $ord->get_id() . "\n👤 " . $ord->get_billing_first_name() . "\n📞 " . $ph . "\n📍 " . $ord->get_billing_address_1() . ($z ? ' (' . $z . ')' : '') . "\n" . implode("\n", $it) . "\n🚚 ডেলিভারি: " . ($ship > 0 ? '৳' . bijf_n($ship) : 'ফ্রি');
    if ($disc > 0) {
        $m .= "\n🎟️ ছাড়: −৳" . bijf_n($disc);
    }
    return $m . "\n💰 মোট: ৳" . bijf_n($ord->get_total()) . "\n💬 https://wa.me/" . bijf_wa_num($ph) . "\n🔗 " . $ord->get_edit_order_url();
}
function bijf_tg_send($text, &$err = null, $force = false)
{
    $o = bijf_opt();
    $tok = trim((string) $o['tg_token']);
    $err = 'টোকেন বা চ্যাট আইডি ফাঁকা/ভুল ফরম্যাটে আছে।';
    if (!$force && empty($o['tg_on']) || !preg_match('/^\d+:[A-Za-z0-9_-]+$/', $tok)) {
        return false;
    }
    $ok = false;
    $err = '';
    foreach (array_filter(array_map('trim', explode(',', (string) $o['tg_chat']))) as $c) {
        if (!preg_match('/^(-?\d+|@[A-Za-z0-9_]+)$/', $c)) {
            continue;
        }
        $r = wp_remote_post('https://api.telegram.org/bot' . $tok . '/sendMessage', ['timeout' => 5, 'body' => ['chat_id' => $c, 'text' => mb_substr($text, 0, 3500), 'disable_web_page_preview' => 'true']]);
        if (!is_wp_error($r) && wp_remote_retrieve_response_code($r) === 200) {
            $ok = true;
        } else {
            $err = is_wp_error($r) ? $r->get_error_message() : wp_remote_retrieve_body($r);
            update_option('bijf_err', bijf_stamp() . ' — Telegram: ' . $err, false);
        }
    }
    if (!$ok && $err === '') {
        $err = 'কোনো সঠিক চ্যাট আইডি পাওয়া যায়নি।';
    }
    return $ok;
}
function bijf_wa_send($text, &$err = null, $force = false)
{
    $o = bijf_opt();
    $err = 'ফোন নম্বর বা API Key ফাঁকা।';
    if (!$force && empty($o['wa_on']) || trim((string) $o['wa_phone']) === '' || trim((string) $o['wa_key']) === '') {
        return false;
    }
    $r = wp_remote_get('https://api.callmebot.com/whatsapp.php?phone=' . rawurlencode(bijf_wa_num($o['wa_phone'])) . '&text=' . rawurlencode(mb_substr($text, 0, 900)) . '&apikey=' . rawurlencode(trim((string) $o['wa_key'])), ['timeout' => 6]);
    if (is_wp_error($r) || wp_remote_retrieve_response_code($r) !== 200) {
        $err = is_wp_error($r) ? $r->get_error_message() : wp_strip_all_tags(wp_remote_retrieve_body($r));
        update_option('bijf_err', bijf_stamp() . ' — WhatsApp (CallMeBot): ' . $err, false);
        return false;
    }
    $err = '';
    return true;
}
$GLOBALS['bijf_q'] = [];
function bijf_notify($ord, $kind = 'new')
{
    $o = bijf_opt();
    $tg = !empty($o['tg_on']) && trim((string) $o['tg_token']) !== '' && trim((string) $o['tg_chat']) !== '';
    $wa = !empty($o['wa_on']) && trim((string) $o['wa_phone']) !== '' && trim((string) $o['wa_key']) !== '';
    if (!$tg && !$wa || $kind !== 'new' && empty($o['al_up'])) {
        return;
    }
    try {
        $GLOBALS['bijf_q'][] = bijf_msg($ord, $kind);
    } catch (Throwable $e) {
        return;
    }
    static $hk = false;
    if (!$hk) {
        $hk = true;
        add_action('shutdown', 'bijf_notify_flush', 99);
    }
}
function bijf_notify_flush()
{
    $q = $GLOBALS['bijf_q'];
    $GLOBALS['bijf_q'] = [];
    if (!$q) {
        return;
    }
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    } elseif (function_exists('litespeed_finish_request')) {
        litespeed_finish_request();
    }
    foreach ($q as $m) {
        try {
            bijf_tg_send($m);
            bijf_wa_send($m);
        } catch (Throwable $e) {
        }
    }
}
