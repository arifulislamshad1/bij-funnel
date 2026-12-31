<?php
/**
 * বীজ ফানেল — অসম্পূর্ণ অর্ডার ক্যাপচার ও ভিজিট কাউন্টার
 */
if (!defined('ABSPATH')) {
    exit;
}

function bijf_ev($ev, $n = 1)
{
    global $wpdb;
    $wpdb->query($wpdb->prepare("INSERT INTO {$wpdb->prefix}bijf_ev (d,ev,n) VALUES (%s,%s,%d) ON DUPLICATE KEY UPDATE n=n+%d", bijf_date('Y-m-d'), $ev, (int) $n, (int) $n));
}
/* ---------- AJAX: ভিজিট/ফর্ম-স্টার্ট ইভেন্ট ও অসম্পূর্ণ অর্ডার ---------- */
foreach (['bijf_ev', 'bijf_lead'] as $a) {
    add_action('wp_ajax_nopriv_' . $a, $a . '_ajax');
    add_action('wp_ajax_' . $a, $a . '_ajax');
}
function bijf_ev_ajax()
{
    $ev = sanitize_key($_POST['ev'] ?? '');
    if (wp_verify_nonce(wp_unslash($_POST['_n'] ?? ''), 'bijf_js') && in_array($ev, ['visit', 'start'], true) && !bijf_bot() && !current_user_can('manage_options') && bijf_rl('ev', 40)) {
        bijf_ev($ev);
        $o = bijf_opt();
        if (!empty($o['ab_on'])) {
            bijf_ev(bijf_ab() . '_' . $ev);
        }
    }
    wp_send_json_success();
}
function bijf_lead_ajax()
{
    $o = bijf_opt();
    if (!empty($o['lead_on']) && wp_verify_nonce(wp_unslash($_POST['_n'] ?? ''), 'bijf_js') && !bijf_bot() && bijf_rl('ld', 40)) {
        global $wpdb;
        $t = $wpdb->prefix . 'bijf_leads';
        $ph = bijf_ph(wp_unslash($_POST['phone'] ?? ''));
        if (preg_match('/^01[3-9][0-9]{8}$/', $ph)) {
            $d = ['name' => mb_substr(sanitize_text_field(wp_unslash($_POST['name'] ?? '')), 0, 100), 'address' => mb_substr(sanitize_textarea_field(wp_unslash($_POST['address'] ?? '')), 0, 300), 'city' => mb_substr(sanitize_text_field(wp_unslash($_POST['city'] ?? '')), 0, 80), 'qty' => max(1, min(5, (int) ($_POST['qty'] ?? 1))), 'zone' => ($_POST['zone'] ?? '') === 'out' ? 'out' : 'in', 'updated' => bijf_date('Y-m-d H:i:s')];
            /* অ্যাডমিন পরে অ্যাপ্রুভ/Purchase পাঠালে ম্যাচিং ভালো রাখতে ক্লায়েন্ট তথ্যও সেভ */
            $d['pack'] = isset($_POST['pack']) && $_POST['pack'] !== '' ? max(-1, min(5, (int) $_POST['pack'])) : -1;
            foreach (['fbp' => '_fbp', 'fbc' => '_fbc', 'xid' => 'bijf_xid'] as $ck => $cn) {
                if (!empty($_COOKIE[$cn])) {
                    $d[$ck] = substr(preg_replace('/[^A-Za-z0-9._\-]/', '', (string) wp_unslash($_COOKIE[$cn])), 0, $ck === 'fbc' ? 150 : 80);
                }
            }
            $d['ua'] = substr(sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 300);
            $d['ip'] = substr((string) bijf_cip(), 0, 45);
            $ref = wp_get_referer();
            $d['url'] = $ref ? substr(esc_url_raw($ref), 0, 255) : '';
            $row = $wpdb->get_row($wpdb->prepare("SELECT id,status,address FROM {$t} WHERE phone=%s", $ph));
            bijf_lead_capi($ph, $d);
            if (!$row) {
                $wpdb->insert($t, $d + ['phone' => $ph, 'status' => 'open', 'created' => $d['updated']]);
            } elseif ($row->status !== 'converted') {
                /* FIX: পাবলিক ইনপুট দিয়ে আগের নাম/ঠিকানা বদলানো যাবে না। ঠিকানা আগে থেকে থাকলে শুধু ট্র্যাকিং তথ্য আপডেট হয়। */
                if ((string) $row->address === '') {
                    $wpdb->update($t, $d, ['id' => $row->id]);
                } else {
                    $wpdb->update($t, array_intersect_key($d, array_flip(['fbp', 'fbc', 'xid', 'ua', 'ip', 'url', 'updated'])), ['id' => $row->id]);
                }
            }
            /* FIX: converted (অর্ডার হয়ে গেছে) লিড আর কখনো "open" বা psent=0 হয় না — নইলে Purchase দ্বিতীয়বার যেত */
        }
    }
    wp_send_json_success();
}
function bijf_lead_done($phone, $oid, $info = null)
{
    global $wpdb;
    $t = $wpdb->prefix . 'bijf_leads';
    $ph = bijf_ph($phone);
    $now = bijf_date('Y-m-d H:i:s');
    $u = ['status' => 'converted', 'order_id' => (int) $oid, 'updated' => $now];
    /* অর্ডারের নাম/ঠিকানা সেভ — পরের বার যেকোনো ডিভাইসে ফোন নম্বর লিখলেই অটোফিল হবে */
    if (is_array($info)) {
        $u += ['name' => mb_substr((string) ($info['name'] ?? ''), 0, 100), 'address' => mb_substr((string) ($info['address'] ?? ''), 0, 300), 'city' => mb_substr((string) ($info['city'] ?? ''), 0, 80), 'zone' => ($info['zone'] ?? '') === 'out' ? 'out' : 'in', 'qty' => max(1, min(5, (int) ($info['qty'] ?? 1))), 'pack' => (int) ($info['pack'] ?? -1)];
    }
    $id = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$t} WHERE phone=%s", $ph));
    if ($id) {
        $wpdb->update($t, $u, ['id' => $id]);
    } elseif (is_array($info) && preg_match('/^01[3-9][0-9]{8}$/', $ph)) {
        $wpdb->insert($t, $u + ['phone' => $ph, 'created' => $now]);
    }
}
/* ---------- সব ডিভাইসে অটোফিল: ফোন নম্বর দিয়ে আগের নাম/ঠিকানা ---------- */
add_action('wp_ajax_nopriv_bijf_prefill', 'bijf_prefill_ajax');
add_action('wp_ajax_bijf_prefill', 'bijf_prefill_ajax');
/* FIX: অটোফিল শুধু সেই ব্রাউজারকে দেওয়া হয় যার bijf_xid কুকি আগের লিড/অর্ডারের সাথে মেলে।
 * শুধু ফোন নম্বর জানলেই অন্যের নাম-ঠিকানা পাওয়া যেত — এখন নম্বর জানা যথেষ্ট নয়। */
function bijf_saved($ph, $xid)
{
    global $wpdb;
    if ($xid === '') {
        return null;
    }
    $r = $wpdb->get_row($wpdb->prepare("SELECT name,address,city,zone,xid FROM {$wpdb->prefix}bijf_leads WHERE phone=%s AND address<>''", $ph));
    if ($r && (string) $r->xid !== '' && hash_equals((string) $r->xid, $xid)) {
        return ['name' => (string) $r->name, 'address' => (string) $r->address, 'zone' => $r->zone === 'out' ? 'out' : 'in'];
    }
    /* লিডে না থাকলে পুরোনো WooCommerce অর্ডার থেকে — ফোন হুবহু মেলাতে হবে (ভুল মানুষের তথ্য যেন না যায়) */
    if (function_exists('wc_get_orders')) {
        foreach ([$ph, '88' . $ph, '+88' . $ph] as $v) {
            $os = wc_get_orders(['billing_phone' => $v, 'limit' => 3, 'orderby' => 'date', 'order' => 'DESC', 'return' => 'objects']);
            foreach ((array) $os as $o) {
                if ($o instanceof WC_Order && bijf_ph($o->get_billing_phone()) === $ph && $o->get_billing_address_1() !== '' && (string) $o->get_meta('_bijf_xid') !== '' && hash_equals((string) $o->get_meta('_bijf_xid'), $xid)) {
                    return ['name' => $o->get_billing_first_name(), 'address' => $o->get_billing_address_1(), 'zone' => bijf_city_norm($o->get_billing_city()) === 'dhaka' || $o->get_billing_city() === '' ? 'in' : 'out'];
                }
            }
        }
    }
    return null;
}
function bijf_prefill_ajax()
{
    $o = bijf_opt();
    if (!empty($o['pf_on']) && wp_verify_nonce(wp_unslash($_POST['_n'] ?? ''), 'bijf_js') && !bijf_bot() && bijf_rl('pf', 40)) {
        $ph = bijf_ph(wp_unslash($_POST['phone'] ?? ''));
        if (preg_match('/^01[3-9][0-9]{8}$/', $ph)) {
            $xid = isset($_COOKIE['bijf_xid']) ? preg_replace('/[^a-z0-9]/', '', strtolower((string) wp_unslash($_COOKIE['bijf_xid']))) : '';
            $d = bijf_saved($ph, $xid);
            if ($d) {
                wp_send_json_success($d);
            }
        }
    }
    wp_send_json_success(null);
}
