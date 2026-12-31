<?php
/**
 * বীজ ফানেল — Meta Conversion API, GA4, ওয়েবহুক, ক্যানসেল/ডেলিভারি সিগন্যাল, ট্র্যাকিং লগ
 */
if (!defined('ABSPATH')) {
    exit;
}

/* সার্ভার-সাইড (Stape/GTM ছাড়াই): ব্রাউজার → আপনার সাইট → Meta Conversion API / GA4 */
/* ফোন → Meta-র ফরম্যাট: শুধু সংখ্যা, দেশের কোডসহ (8801XXXXXXXXX)। বাংলা সংখ্যাও চলবে */
function bijf_phone88($raw)
{
    $d = preg_replace('/\D/', '', bijf_en((string) $raw));
    if ($d === '') {
        return '';
    }
    if (strpos($d, '880') === 0) {
        return $d;
    }
    if (strpos($d, '01') === 0) {
        return '88' . $d;
    }
    if (strlen($d) === 10 && $d[0] === '1') {
        return '880' . $d;
    }
    return $d;
}
/* শহরের নাম Meta-র নিয়মে: ছোট হাতের, স্পেস ছাড়া ("ঢাকা" → dhaka) */
function bijf_city_norm($c)
{
    $c = trim((string) $c);
    if ($c === '') {
        return '';
    }
    return mb_strpos($c, 'ঢাকা') !== false || stripos($c, 'dhaka') !== false ? 'dhaka' : mb_strtolower(preg_replace('/\s+/u', '', $c));
}
/* Meta-র সম্পূর্ণ (absolute) URL চায় — "/path" বা অন্য সাইটের URL হলে নিজের সাইটের URL বানানো হয় */
function bijf_abs_url($u)
{
    $u = trim((string) $u);
    $home = wp_parse_url(home_url());
    $base = ($home['scheme'] ?? 'https') . '://' . ($home['host'] ?? '') . (!empty($home['port']) ? ':' . $home['port'] : '');
    if ($u === '') {
        return bijf_pg('land');
    }
    if ($u[0] === '/' && substr($u, 0, 2) !== '//') {
        return $base . $u;
    }
    $h = wp_parse_url($u, PHP_URL_HOST);
    if (!$h || $h !== ($home['host'] ?? '')) {
        return bijf_pg('land');
    }
    return $u;
}
/* Meta "contents" (প্রোডাক্ট আইডি, পরিমাণ, একক দাম) — ক্যাটালগ ও ম্যাচিং ভালো করে */
function bijf_contents($ord, $ids)
{
    $out = [];
    foreach ($ord->get_items() as $it) {
        $pid = (string) $it->get_product_id();
        if (!in_array($pid, array_map('strval', $ids), true)) {
            continue;
        }
        $q = max(1, (int) $it->get_quantity());
        $out[] = ['id' => $pid, 'quantity' => $q, 'item_price' => round((float) $it->get_total() / $q, 2)];
    }
    return $out;
}
/* Facebook-এর এরর কোড → সহজ বাংলা পরামর্শ */
function bijf_fb_hint($code, $resp)
{
    $j = json_decode((string) $resp, true);
    $e = is_array($j) && isset($j['error']) ? $j['error'] : [];
    $ec = (int) ($e['code'] ?? 0);
    $msg = (string) ($e['message'] ?? '');
    if ($code === 'ERR') {
        return 'Facebook-এ পৌঁছানো যায়নি (নেটওয়ার্ক/টাইমআউট)। স্বয়ংক্রিয়ভাবে আবার চেষ্টা হবে।';
    }
    if ($ec === 190) {
        return 'Access Token মেয়াদোত্তীর্ণ বা ভুল। Events Manager → Settings → Conversions API থেকে নতুন টোকেন নিন।';
    }
    if ($ec === 100 && stripos($msg, 'does not exist') !== false) {
        return 'Pixel/Dataset ID ভুল, অথবা এই টোকেনের ওই Pixel-এ অনুমতি নেই।';
    }
    if ($ec === 100) {
        return 'Facebook কোনো ফিল্ড মানেনি: ' . $msg;
    }
    if (in_array($ec, [10, 200, 294], true)) {
        return 'অনুমতি নেই — টোকেনটি এই Pixel/Dataset-এর জন্য তৈরি কিনা দেখুন।';
    }
    if (in_array($ec, [1, 2, 4, 17, 32, 341, 613], true) || (int) $code >= 500 || (int) $code === 429) {
        return 'Facebook সাময়িক সমস্যা/রেট লিমিট। স্বয়ংক্রিয়ভাবে আবার চেষ্টা হবে।';
    }
    return '';
}
function bijf_fbc($url)
{
    if (!empty($_COOKIE['_fbc'])) {
        return sanitize_text_field(wp_unslash($_COOKIE['_fbc']));
    }
    $q = [];
    parse_str((string) wp_parse_url($url, PHP_URL_QUERY), $q);
    return !empty($q['fbclid']) ? 'fb.1.' . time() * 1000 . '.' . preg_replace('/[^A-Za-z0-9_\-]/', '', (string) $q['fbclid']) : '';
}
function bijf_ud($ord, $url)
{
    $h = function ($s) {
        return hash('sha256', mb_strtolower(trim((string) $s)));
    };
    $ud = ['client_user_agent' => substr(sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 300), 'country' => [$h('bd')], 'client_ip_address' => $ord ? $ord->get_customer_ip_address() : bijf_cip()];
    $mu = $ord ? (string) $ord->get_meta('_bijf_ua') : '';
    if ($mu !== '' || ($ord && bijf_force())) {
        /* অ্যাডমিন অ্যাপ্রুভ করলে অ্যাডমিনের ব্রাউজার/কুকি নয় — গ্রাহকের সেভ করা তথ্য */
        $ud['client_user_agent'] = $mu !== '' ? $mu : 'Mozilla/5.0 (compatible; BijFunnel-Admin)';
        foreach (['fbp' => '_bijf_fbp', 'fbc' => '_bijf_fbc'] as $uk => $mk) {
            $mv = (string) $ord->get_meta($mk);
            if ($mv !== '') {
                $ud[$uk] = $mv;
            }
        }
    } else {
        if (!empty($_COOKIE['bijf_xid'])) {
            $ud['external_id'] = [$h(preg_replace('/[^a-z0-9]/', '', strtolower((string) wp_unslash($_COOKIE['bijf_xid']))))];
        }
        if (!empty($_COOKIE['_fbp'])) {
            $ud['fbp'] = sanitize_text_field(wp_unslash($_COOKIE['_fbp']));
        }
        $fc = bijf_fbc($url);
        if ($fc) {
            $ud['fbc'] = $fc;
        }
    }
    if ($ord) {
        $ph = bijf_phone88($ord->get_billing_phone());
        if ($ph !== '') {
            $ud['ph'] = [$h($ph)];
            $ud['external_id'] = [$h($ph)];
        }
        $xo = (string) $ord->get_meta('_bijf_xid');
        if ($xo !== '') {
            $ud['external_id'][] = $h($xo);
        }
        $nm = preg_split('/\s+/u', trim((string) $ord->get_billing_first_name()), 2);
        if (!empty($nm[0])) {
            $ud['fn'] = [$h($nm[0])];
        }
        if (!empty($nm[1])) {
            $ud['ln'] = [$h($nm[1])];
        }
        $ct = bijf_city_norm($ord->get_billing_city());
        if ($ct !== '') {
            $ud['ct'] = [$h($ct)];
        }
    }
    return $ud;
}
/* লগের জন্য সারাংশ: Meta-র রেসপন্স + কোন ক্লায়েন্ট তথ্য (fbp, fbc, IP…) গেছে কিনা (v5.4) */
function bijf_sum($p, $resp)
{
    $o = [];
    $r = json_decode((string) $resp, true);
    if (is_array($r)) {
        if (isset($r['events_received'])) {
            $o[] = 'Meta রেসপন্স: events_received=' . (int) $r['events_received'] . (!empty($r['fbtrace_id']) ? ' | fbtrace_id=' . $r['fbtrace_id'] : '');
        }
        if (!empty($r['error']['message'])) {
            $o[] = 'Meta এরর: ' . $r['error']['message'];
        }
    }
    $j = json_decode((string) $p, true);
    $e = is_array($j) && !empty($j['data'][0]) && is_array($j['data'][0]) ? $j['data'][0] : null;
    if ($e) {
        $u = isset($e['user_data']) && is_array($e['user_data']) ? $e['user_data'] : [];
        $m = function ($k) use ($u) {
            return !empty($u[$k]) ? '✅' : '❌';
        };
        $o[] = 'ক্লায়েন্ট তথ্য → fbp ' . $m('fbp') . ' | fbc ' . $m('fbc') . ' | IP ' . $m('client_ip_address') . ' | UA ' . $m('client_user_agent') . ' | external_id ' . $m('external_id') . ' | ফোন(হ্যাশ) ' . $m('ph') . ' | নাম(হ্যাশ) ' . $m('fn') . ' | শহর(হ্যাশ) ' . $m('ct');
        if (!empty($u['fbp'])) {
            $o[] = 'fbp=' . $u['fbp'];
        }
        if (!empty($u['fbc'])) {
            $o[] = 'fbc=' . $u['fbc'];
        }
        if (!empty($u['client_ip_address'])) {
            $o[] = 'IP=' . $u['client_ip_address'];
        }
        if (!empty($e['action_source'])) {
            $o[] = 'action_source=' . $e['action_source'];
        }
        if (!empty($e['event_source_url'])) {
            $o[] = 'URL=' . $e['event_source_url'];
        }
    }
    return implode("\n", $o);
}
/* লগ ডেটাবেস টেবিলে রাখা হয় (আগে অপশনে ছিল — প্রতিটি ইভেন্টে পুরো ব্লব রি-রাইট হতো, সাইট ধীর করত) */
function bijf_log($ch, $ev, $eid, $oid, $res, $http = '', $resp = '', $payload = null, $note = '')
{
    global $wpdb;
    $tb = $wpdb->prefix . 'bijf_log';
    if ($oid === '' && preg_match('/^bijf_(\d+)(?:_|$)/', (string) $eid, $m)) {
        $oid = $m[1];
    }
    $p = $payload === null ? '' : (is_string($payload) ? $payload : wp_json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    /* সারাংশ আগে বানানো হয় (পুরো পেলোড থেকে), তারপর সংক্ষিপ্ত ইভেন্টে রেসপন্স/পেলোড ছোট করা হয় */
    $sm = bijf_sum($p, $resp);
    if ($res === 'SENT' && in_array($ev, ['PageView', 'ViewContent', 'InitiateCheckout'], true)) {
        $resp = mb_substr((string) $resp, 0, 300);
        $p = mb_substr($p, 0, 1800);
    }
    if ($sm !== '') {
        $note = trim($note . ($note !== '' ? "\n" : '') . $sm);
    }
    $wpdb->insert($tb, ['t' => time(), 'ch' => mb_substr((string) $ch, 0, 40), 'ev' => mb_substr((string) $ev, 0, 40), 'eid' => mb_substr((string) $eid, 0, 80), 'oid' => mb_substr((string) $oid, 0, 20), 'res' => $res, 'http' => mb_substr((string) $http, 0, 10), 'resp' => mb_substr((string) $resp, 0, 1500), 'pl' => mb_substr($p, 0, 2500), 'note' => mb_substr((string) $note, 0, 1500)]);
    /* শেষ ৫০০টি রেখে বাকি মুছে ফেলা (প্রতি ~২৫ লগে একবার) */
    if (wp_rand(1, 25) === 1) {
        $wpdb->query("DELETE FROM {$tb} WHERE id <= (SELECT id FROM (SELECT id FROM {$tb} ORDER BY id DESC LIMIT 1 OFFSET 500) x)");
    }
}
function bijf_cpost($t, $ev, $try = 0)
{
    $body = ['data' => [$ev]];
    if ($t['test']) {
        $body['test_event_code'] = $t['test'];
    }
    $r = wp_remote_post('https://graph.facebook.com/' . BIJF_FBV . '/' . $t['fb'] . '/events', ['timeout' => 5, 'headers' => ['Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . $t['tok']], 'body' => wp_json_encode($body)]);
    $ok = false;
    $warn = false;
    $code = 'ERR';
    $resp = '';
    if (is_wp_error($r)) {
        $resp = $r->get_error_message();
    } else {
        $code = wp_remote_retrieve_response_code($r);
        $resp = wp_remote_retrieve_body($r);
        $j = json_decode($resp, true);
        $ok = $code === 200 && is_array($j) && !empty($j['events_received']);
        /* Test code মেলেনি: ইভেন্ট ঠিকই গেছে, শুধু Test Events ট্যাবে দেখাবে না */
        if ($ok && !empty($j['messages']) && is_array($j['messages'])) {
            foreach ($j['messages'] as $m) {
                if (stripos((string) $m, 'does not match an active Test Events session') !== false) {
                    $warn = true;
                }
            }
        }
    }
    $hint = $ok ? '' : bijf_fb_hint($code, $resp);
    if (!$ok) {
        update_option('bijf_err', bijf_stamp() . ' — Facebook Conversion API: ' . ($hint !== '' ? $hint : $resp), false);
        /* সাময়িক সমস্যা হলে ১ মিনিট → ৫ মিনিট → ৩০ মিনিট পরে আবার চেষ্টা (event_id একই, তাই ডুপ্লিকেট হয় না) */
        $j2 = json_decode((string) $resp, true);
        $ec = is_array($j2) ? (int) ($j2['error']['code'] ?? 0) : 0;
        $retry = $code === 'ERR' || (int) $code >= 500 || (int) $code === 429 || in_array($ec, [1, 2, 4, 17, 32, 341, 613], true);
        if ($retry && $try < 3) {
            wp_schedule_single_event(time() + [60, 300, 1800][$try], 'bijf_capi_retry', [$ev, $try + 1]);
            $hint .= ' (আবার চেষ্টা ' . ($try + 1) . '/৩ নির্ধারিত)';
        }
    }
    if ($ok && $warn) {
        $note = '⚠️ Facebook ইভেন্টটি গ্রহণ করেছে এবং লাইভ ডেটায় গেছে, কিন্তু Test Events ট্যাবে দেখাবে না — কারণ Test code "' . $t['test'] . '" ওই ট্যাবের বর্তমান কোডের সাথে মেলেনি। Events Manager → Test Events থেকে নতুন কোড কপি করে সেটিংসে বসান। লাইভে গেলে Test code ফাঁকা রাখুন।';
    } elseif ($ok && $t['test']) {
        $note = '✅ Test code ' . $t['test'] . ' মিলেছে — Events Manager-এর Test Events ট্যাবে দেখুন।';
    } elseif ($ok) {
        $note = 'Test code নেই → লাইভ ডেটাতে গেছে (Test Events ট্যাবে দেখাবে না, এটাই স্বাভাবিক)।';
    } else {
        $note = '❌ ' . ($hint !== '' ? $hint : 'Facebook ইভেন্ট নেয়নি — নিচের রেসপন্স দেখুন।') . ($try ? ' [চেষ্টা #' . ($try + 1) . ']' : '');
    }
    bijf_log('Facebook CAPI', $ev['event_name'] ?? '', $ev['event_id'] ?? '', '', $ok ? ($warn ? 'WARN' : 'SENT') : 'FAILED', $code, $resp, $body, $note);
    return $ok;
}
add_action('bijf_capi_retry', function ($ev, $try) {
    $t = bijf_tk();
    if ($t['on'] && $t['fb'] !== '' && $t['tok'] !== '' && is_array($ev)) {
        bijf_cpost($t, $ev, (int) $try);
    }
}, 10, 2);
function bijf_capi($t, $ord, $ids, $q, $eid, $v, $url = '')
{
    $page = $url ?: (get_queried_object_id() ? get_permalink(get_queried_object_id()) : bijf_pg('land'));
    /* অর্ডার তৈরির আসল সময় (ডিফার্ড হলেও ঠিক থাকে); ভবিষ্যৎ বা ৭ দিনের পুরোনো হলে এখনকার সময় */
    $ts = time();
    $cr = $ord->get_date_created();
    if ($cr && $cr->getTimestamp() <= time() && $cr->getTimestamp() > time() - 6 * DAY_IN_SECONDS) {
        $ts = $cr->getTimestamp();
    }
    $cd = ['currency' => 'BDT', 'value' => $v, 'content_ids' => $ids, 'content_type' => 'product', 'num_items' => $q, 'order_id' => (string) $ord->get_id()];
    $contents = bijf_contents($ord, $ids);
    if ($contents) {
        $cd['contents'] = $contents;
    }
    return bijf_cpost($t, ['event_name' => 'Purchase', 'event_time' => $ts, 'event_id' => $eid, 'event_source_url' => bijf_abs_url($page), 'action_source' => 'website', 'user_data' => bijf_ud($ord, ''), 'custom_data' => $cd]);
}
function bijf_gcid()
{
    if (bijf_force()) {
        return '';
    }
    if (!empty($_COOKIE['_ga'])) {
        $p = explode('.', sanitize_text_field(wp_unslash($_COOKIE['_ga'])));
        if (count($p) >= 4) {
            return $p[2] . '.' . $p[3];
        }
    }
    return '';
}
function bijf_gsend($t, $cid, $name, $params)
{
    if ($t['ga'] === '' || $t['gsec'] === '') {
        return;
    }
    if ($cid === '') {
        $cid = wp_rand(1000000000, 2147483647) . '.' . time();
    }
    $pl = ['client_id' => $cid, 'events' => [['name' => $name, 'params' => $params]]];
    $r = wp_remote_post('https://www.google-analytics.com/mp/collect?measurement_id=' . rawurlencode($t['ga']) . '&api_secret=' . rawurlencode($t['gsec']), ['timeout' => 5, 'headers' => ['Content-Type' => 'application/json'], 'body' => wp_json_encode($pl)]);
    $c = is_wp_error($r) ? 'ERR' : wp_remote_retrieve_response_code($r);
    $ok = !is_wp_error($r) && $c >= 200 && $c < 300;
    bijf_log('GA4', $name, (string) ($params['transaction_id'] ?? ''), '', $ok ? 'SENT' : 'FAILED', $c, is_wp_error($r) ? $r->get_error_message() : wp_remote_retrieve_body($r), $pl, 'GA4 Measurement Protocol সফল হলেও ভুল ডেটা ধরে না (সবসময় 2xx দেয়)');
}
function bijf_gamp($t, $ids, $q, $eid, $v, $cid = '')
{
    $items = [];
    foreach ($ids as $i) {
        $items[] = ['item_id' => (string) $i, 'quantity' => max(1, (int) $q)];
    }
    if ($cid === '') {
        $cid = bijf_gcid();
    }
    bijf_gsend($t, $cid, 'purchase', ['currency' => 'BDT', 'value' => $v, 'transaction_id' => $eid, 'items' => $items]);
}
add_action('wp_ajax_nopriv_bijf_sst', 'bijf_sst_ajax');
add_action('wp_ajax_bijf_sst', 'bijf_sst_ajax');
function bijf_sst_ajax()
{
    $t = bijf_tk();
    if (bijf_trk_active($t) && $t['sst'] && $t['all'] && $t['fb'] && $t['tok'] && wp_verify_nonce(wp_unslash($_POST['_n'] ?? ''), 'bijf_js') && !bijf_bot() && bijf_rl('sst', 120)) {
        $ev = sanitize_text_field(wp_unslash($_POST['ev'] ?? ''));
        if (in_array($ev, ['PageView', 'ViewContent', 'InitiateCheckout'], true)) {
            $url = esc_url_raw(wp_unslash($_POST['url'] ?? ''));
            $hh = wp_parse_url($url, PHP_URL_HOST);
            if (!$hh || $hh !== wp_parse_url(home_url(), PHP_URL_HOST)) {
                $url = home_url('/');
            }
            $e = ['event_name' => $ev, 'event_time' => time(), 'event_id' => substr(preg_replace('/[^A-Za-z0-9_\-]/', '', (string) wp_unslash($_POST['id'] ?? '')), 0, 64), 'event_source_url' => $url, 'action_source' => 'website', 'user_data' => bijf_ud(null, $url)];
            if ($ev !== 'PageView') {
                $ids = json_decode((string) wp_unslash($_POST['ids'] ?? '[]'), true);
                $ids = is_array($ids) ? array_slice(array_map('strval', $ids), 0, 10) : [];
                $cd = ['currency' => 'BDT', 'value' => (float) ($_POST['v'] ?? 0), 'content_ids' => $ids, 'content_type' => 'product', 'num_items' => max(1, (int) ($_POST['q'] ?? 1))];
                $nm = sanitize_text_field(wp_unslash($_POST['nm'] ?? ''));
                $ct = sanitize_text_field(wp_unslash($_POST['ct'] ?? ''));
                if ($nm !== '') {
                    $cd['content_name'] = $nm;
                }
                if ($ct !== '') {
                    $cd['content_category'] = $ct;
                }
                $e['custom_data'] = $cd;
            }
            if ($e['event_id'] !== '') {
                bijf_cpost($t, $e);
            } else {
                /* event_id ছাড়া পাঠালে Facebook ডিডুপ্লিকেট করতে পারে না — তাই পাঠানো হয় না, লগে দেখা যায় */
                bijf_log('Facebook CAPI', $ev, '', '', 'SKIPPED', '', '', null, 'স্কিপ: ব্রাউজার event_id পাঠায়নি (ডিডুপ্লিকেশন সম্ভব নয়)। ক্যাশ/JS-অপটিমাইজার প্লাগইন দেখুন।');
            }
        }
    }
    wp_send_json_success();
}
/* অর্ডার জমার সাথে সাথে সার্ভার থেকে Purchase (থ্যাংক-ইউ পেজ না খুললেও/Pixel ব্লক থাকলেও যাবে) */
function bijf_items($ord)
{
    $ids = [];
    $q = 0;
    foreach ($ord->get_items() as $it) {
        $ids[] = (string) $it->get_product_id();
        $q += (int) $it->get_quantity();
    }
    return [$ids, $q];
}
function bijf_srv_send($ord, $ids, $q, $eid, $v, $url = '')
{
    $t = bijf_tk();
    if (!bijf_trk_active($t) || !$t['sst']) {
        return false;
    }
    $cid = bijf_gcid();
    if ($cid !== '' && !$ord->get_meta('_bijf_gcid')) {
        $ord->update_meta_data('_bijf_gcid', $cid);
    }
    if ($cid === '') {
        $cid = (string) $ord->get_meta('_bijf_gcid');
    }
    bijf_defer(function () use ($t, $ord, $ids, $q, $eid, $v, $url, $cid) {
        if ($t['fb'] && $t['tok']) {
            bijf_capi($t, $ord, $ids, $q, $eid, $v, $url);
        }
        if ($t['ga'] && $t['gsec']) {
            bijf_gamp($t, $ids, $q, $eid, $v, $cid);
        }
    });
    return true;
}
function bijf_track_submit($ord, $url)
{
    list($ids, $q) = bijf_items($ord);
    if (bijf_srv_send($ord, $ids, $q, 'bijf_' . $ord->get_id(), (float) $ord->get_total(), $url)) {
        $ord->update_meta_data('_bijf_srv', 1);
    }
    bijf_hook('purchase', $ord);
    $ord->save();
}
function bijf_hook($ev, $ord)
{
    $t = bijf_tk();
    if (!$t['on'] || $t['hook'] === '') {
        return;
    }
    if ($ev === 'purchase') {
        if ($t['adm'] && current_user_can('manage_options') && !bijf_force()) {
            return;
        }
        $ord->update_meta_data('_bijf_hk', 1);
    } elseif (!$ord->get_meta('_bijf_hk')) {
        return;
    }
    $it = [];
    foreach ($ord->get_items() as $x) {
        $it[] = ['id' => (string) $x->get_product_id(), 'name' => $x->get_name(), 'qty' => (int) $x->get_quantity(), 'total' => (float) $x->get_total()];
    }
    $ph = bijf_phone88($ord->get_billing_phone());
    $body = ['event' => $ev, 'order_id' => $ord->get_id(), 'transaction_id' => 'bijf_' . $ord->get_id(), 'status' => $ord->get_status(), 'value' => (float) $ord->get_total(), 'currency' => 'BDT', 'items' => $it, 'phone_sha256' => hash('sha256', $ph), 'fbp' => (string) $ord->get_meta('_bijf_fbp'), 'fbc' => (string) $ord->get_meta('_bijf_fbc'), 'user_agent' => (string) $ord->get_meta('_bijf_ua'), 'client_ip' => $ord->get_customer_ip_address(), 'source' => (string) $ord->get_meta('_bijf_src'), 'event_time' => time(), 'site' => home_url()];
    bijf_defer(function () use ($t, $body, $ev) {
        $r = wp_remote_post($t['hook'], ['timeout' => 5, 'headers' => ['Content-Type' => 'application/json'], 'body' => wp_json_encode($body)]);
        $c = is_wp_error($r) ? 'ERR' : wp_remote_retrieve_response_code($r);
        bijf_log('Webhook', $ev, 'bijf_' . $body['order_id'], $body['order_id'], !is_wp_error($r) && $c >= 200 && $c < 300 ? 'SENT' : 'FAILED', $c, is_wp_error($r) ? $r->get_error_message() : wp_remote_retrieve_body($r), $body, $t['hook']);
    });
}
/* ক্যানসেল / রিটার্ন → Facebook (CAPI custom event), GA4 (refund), Webhook */
add_action('woocommerce_order_status_changed', 'bijf_status_chg', 20, 4);
function bijf_status_chg($id, $from, $to, $ord = null)
{
    $o = bijf_opt();
    $map = ['cancelled' => 'OrderCancelled', 'refunded' => 'OrderReturned', 'completed' => 'OrderDelivered'];
    foreach (explode(',', (string) $o['ret_st']) as $sl) {
        $sl = sanitize_key(trim($sl));
        if ($sl !== '') {
            $map[$sl] = 'OrderReturned';
        }
    }
    if (!isset($map[$to])) {
        return;
    }
    $ev = $map[$to];
    $mk = $ev === 'OrderDelivered' ? '_bijf_dlv_sent' : '_bijf_ret_sent';
    if (empty($o['ret_on'])) {
        bijf_log('সিস্টেম', $ev, '', $id, 'SKIPPED', '', '', null, 'স্কিপ: সেটিংসে "ক্যানসেল / রিটার্ন সিগন্যাল" বন্ধ আছে');
        return;
    }
    if (!$ord instanceof WC_Order) {
        $ord = wc_get_order($id);
    }
    if (!$ord) {
        bijf_log('সিস্টেম', $ev, '', $id, 'SKIPPED', '', '', null, 'স্কিপ: অর্ডার অবজেক্ট পাওয়া যায়নি');
        return;
    }
    if (!$ord->get_meta('_bijf_funnel') && !$ord->get_meta('_bijf_tracked')) {
        bijf_log('সিস্টেম', $ev, '', $id, 'SKIPPED', '', '', null, 'স্কিপ: এটা ফানেল থেকে আসা অর্ডার নয় (_bijf_funnel / _bijf_tracked মেটা নেই) — ম্যানুয়াল/অন্য সোর্সের অর্ডারে ইভেন্ট যায় না');
        return;
    }
    if ($ord->get_meta($mk)) {
        bijf_log('সিস্টেম', $ev, '', $id, 'SKIPPED', '', '', null, 'স্কিপ: এই অর্ডারে আগেই সফলভাবে পাঠানো হয়েছে (' . $mk . '=' . $ord->get_meta($mk) . '). আবার পাঠাতে ট্র্যাকিং লগ পেজের "জোর করে পাঠান" ব্যবহার করুন');
        return;
    }
    $t = bijf_tk();
    if (!$t['on']) {
        bijf_log('সিস্টেম', $ev, '', $id, 'SKIPPED', '', '', null, 'স্কিপ: ট্র্যাকিং মাস্টার সুইচ বন্ধ');
    } elseif (!$t['sst']) {
        bijf_log('সিস্টেম', $ev, '', $id, 'SKIPPED', '', '', null, 'স্কিপ: সার্ভার-সাইড ট্র্যাকিং (sst_on) বন্ধ');
    } elseif (!$ord->get_meta('_bijf_srv') && !$ord->get_meta('_bijf_tracked')) {
        bijf_log('সিস্টেম', $ev, '', $id, 'SKIPPED', '', '', null, 'স্কিপ: এই অর্ডারের Purchase সার্ভার থেকে যায়নি (_bijf_srv / _bijf_tracked নেই), তাই cancel ইভেন্টও যায়নি');
    } else {
        bijf_defer(function () use ($ord, $ev, $to, $t) {
            bijf_ret_run($ord, $ev, $to, $t);
        });
    }
    bijf_hook($ev, $ord);
}
function bijf_ret_run($ord, $ev, $to, $t)
{
    $id = $ord->get_id();
    list($ids, $q) = bijf_items($ord);
    $v = (float) $ord->get_total();
    $cid = (string) $ord->get_meta('_bijf_gcid');
    $ok = true;
    $eid = 'bijf_' . $id . '_' . ($ev === 'OrderCancelled' ? 'c' : ($ev === 'OrderDelivered' ? 'd' : 'r'));
    if ($t['fb'] !== '' && $t['tok'] !== '') {
        $ok = bijf_cpost($t, ['event_name' => $ev, 'event_time' => time(), 'event_id' => $eid, 'action_source' => 'system_generated', 'user_data' => bijf_ud($ord, ''), 'custom_data' => ['currency' => 'BDT', 'value' => $v, 'content_ids' => $ids, 'content_type' => 'product', 'num_items' => $q, 'contents' => bijf_contents($ord, $ids), 'order_id' => (string) $id, 'order_status' => $to]]);
    } else {
        bijf_log('Facebook CAPI', $ev, $eid, $id, 'SKIPPED', '', '', null, 'স্কিপ: Pixel ID বা Access Token সেট করা নেই');
    }
    if ($ev !== 'OrderDelivered' && $t['ga'] !== '' && $t['gsec'] !== '') {
        bijf_gsend($t, $cid, 'refund', ['currency' => 'BDT', 'value' => $v, 'transaction_id' => 'bijf_' . $id]);
    }
    if ($ok) {
        $ord->update_meta_data($ev === 'OrderDelivered' ? '_bijf_dlv_sent' : '_bijf_ret_sent', $to);
        $ord->save_meta_data();
    }
    return $ok;
}
/* Meta-র জন্য আসল ক্লায়েন্ট IP (Cloudflare / Nginx / Load balancer-এর পেছনে থাকলেও) */
function bijf_cip()
{
    /* প্রক্সি হেডার শুধু তখনই — যখন সরাসরি সংযোগ বিশ্বস্ত প্রক্সি থেকে (নইলে জাল করা যায়) */
    $remote = sanitize_text_field($_SERVER['REMOTE_ADDR'] ?? '');
    if ($remote !== '' && bijf_is_trusted_proxy($remote)) {
        foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP'] as $k) {
            if (!empty($_SERVER[$k])) {
                $i = trim((string) $_SERVER[$k]);
                if (filter_var($i, FILTER_VALIDATE_IP)) {
                    return $i;
                }
            }
        }
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            foreach (explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR']) as $i) {
                $i = trim($i);
                if (filter_var($i, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    return $i;
                }
            }
        }
    }
    return bijf_ip();
}
/* ব্রাউজার Pixel-এর Advanced Matching: ভিজিটর আইডি সব পেজে; থ্যাংক-ইউ পেজে অর্ডারের ফোন/নাম/শহরও (Pixel নিজে হ্যাশ করে) */
function bijf_am()
{
    $a = [];
    if (!empty($_COOKIE['bijf_xid'])) {
        $x = preg_replace('/[^a-z0-9]/', '', strtolower((string) wp_unslash($_COOKIE['bijf_xid'])));
        if ($x !== '') {
            $a['external_id'] = $x;
        }
    }
    if (isset($_GET['oid'], $_GET['k']) && function_exists('wc_get_order')) {
        $ord = wc_get_order((int) $_GET['oid']);
        if ($ord && hash_equals((string) $ord->get_order_key(), (string) wp_unslash($_GET['k']))) {
            $ph = bijf_phone88($ord->get_billing_phone());
            if ($ph !== '') {
                $a['ph'] = $ph;
            }
            $nm = preg_split('/\s+/u', trim((string) $ord->get_billing_first_name()), 2);
            if (!empty($nm[0])) {
                $a['fn'] = mb_strtolower($nm[0]);
            }
            if (!empty($nm[1])) {
                $a['ln'] = mb_strtolower($nm[1]);
            }
            $ct = bijf_city_norm($ord->get_billing_city());
            if ($ct !== '') {
                $a['ct'] = $ct;
            }
            $a['country'] = 'bd';
            $xo = (string) $ord->get_meta('_bijf_xid');
            if ($xo !== '') {
                $a['external_id'] = $xo;
            }
        }
    }
    return $a ? wp_json_encode($a, JSON_UNESCAPED_UNICODE) : '';
}
/* ফোন নম্বর লিখলেই (অর্ডার না করলেও) সার্ভার থেকে Lead ইভেন্ট — হ্যাশ করা ফোনসহ, প্রতি নম্বরে ১২ ঘণ্টায় একবার */
function bijf_lead_capi($ph, $d)
{
    $t = bijf_tk();
    if (!bijf_trk_active($t) || !$t['sst'] || $t['fb'] === '' || $t['tok'] === '') {
        return;
    }
    $k = 'bijf_ldc_' . md5($ph);
    if (get_transient($k)) {
        return;
    }
    set_transient($k, 1, 12 * HOUR_IN_SECONDS);
    $h = function ($s) {
        return hash('sha256', mb_strtolower(trim((string) $s)));
    };
    $ref = wp_get_referer();
    $url = $ref ? esc_url_raw($ref) : bijf_pg('land');
    $hh = wp_parse_url($url, PHP_URL_HOST);
    if (!$hh || $hh !== wp_parse_url(home_url(), PHP_URL_HOST)) {
        $url = home_url('/');
    }
    $ud = bijf_ud(null, $url);
    $p88 = '88' . $ph;
    $ud['ph'] = [$h($p88)];
    $ud['external_id'] = array_values(array_unique(array_merge([$h($p88)], isset($ud['external_id']) ? $ud['external_id'] : [])));
    $nm = preg_split('/\s+/u', trim((string) ($d['name'] ?? '')), 2);
    if (!empty($nm[0])) {
        $ud['fn'] = [$h($nm[0])];
    }
    if (!empty($nm[1])) {
        $ud['ln'] = [$h($nm[1])];
    }
    $ct = bijf_city_norm($d['city'] ?? '');
    if ($ct !== '') {
        $ud['ct'] = [$h($ct)];
    }
    $ids = [];
    $p = function_exists('bijf_prod') ? bijf_prod() : null;
    if ($p) {
        $ids[] = (string) $p->get_id();
    }
    $e = ['event_name' => 'Lead', 'event_time' => time(), 'event_id' => 'bijf_lead_' . substr(md5($ph . gmdate('YmdH', time() - time() % 43200)), 0, 16), 'event_source_url' => $url, 'action_source' => 'website', 'user_data' => $ud, 'custom_data' => ['currency' => 'BDT', 'content_ids' => $ids, 'content_type' => 'product', 'content_name' => 'অসম্পূর্ণ অর্ডার (ফোন নম্বর দিয়েছে)']];
    bijf_defer(function () use ($t, $e) {
        bijf_cpost($t, $e);
    });
}
