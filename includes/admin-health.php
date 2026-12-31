<?php
/**
 * বীজ ফানেল — "সব ঠিক আছে?" হেলথ চেক
 */
if (!defined('ABSPATH')) {
    exit;
}

/* ---------- হেলথ চেক: "সব ঠিক আছে?" ---------- */
add_action('admin_menu', function () {
    add_submenu_page('bijf', 'সব ঠিক আছে?', '✅ সব ঠিক আছে?', 'manage_options', 'bijf-health', 'bijf_health_pg');
}, 21);
function bijf_checks($live = false)
{
    $o = bijf_opt();
    $c = [];
    $t = bijf_tk();
    global $wpdb;
    $a = function ($st, $ti, $de = '', $lk = '') use (&$c) {
        $c[] = [$st, $ti, $de, $lk];
    };
    $set = admin_url('admin.php?page=bijf');
    $a(version_compare(PHP_VERSION, '7.4', '>=') ? 'ok' : 'bad', 'PHP ভার্সন ' . PHP_VERSION, 'PHP ৭.৪ বা তার উপরে দরকার।');
    $a(function_exists('mb_substr') ? 'ok' : 'bad', 'mbstring এক্সটেনশন', function_exists('mb_substr') ? '' : 'বাংলা লেখা প্রসেসিংয়ে লাগে — হোস্টিংয়ের PHP Extensions থেকে mbstring চালু করুন।');
    $a(is_ssl() || strpos(home_url(), 'https://') === 0 ? 'ok' : 'warn', 'HTTPS (SSL)', is_ssl() || strpos(home_url(), 'https://') === 0 ? '' : 'সাইট https নয় — Pixel/কুকি ঠিকমতো কাজ না-ও করতে পারে।');
    $woo = class_exists('WooCommerce');
    $a($woo ? 'ok' : 'bad', 'WooCommerce', $woo ? 'ভার্সন ' . (defined('WC_VERSION') ? WC_VERSION : '?') : 'WooCommerce ইনস্টল ও Activate করুন।');
    if ($woo) {
        $p = bijf_prod();
        $pe = $p ? get_edit_post_link($p->get_id(), 'raw') : '';
        if (!$p) {
            $a('bad', 'মূল প্রোডাক্ট', 'প্রোডাক্ট পাওয়া যায়নি — সেটিংস থেকে আবার তৈরি করুন।', $set);
        } elseif ($p->get_status() !== 'publish') {
            $a('bad', 'মূল প্রোডাক্ট', 'প্রোডাক্ট পাবলিশড নয় (ড্রাফট/প্রাইভেট)।', $pe);
        } elseif ((float) $p->get_price() <= 0) {
            $a('bad', 'মূল প্রোডাক্টের দাম', 'দাম ০ বা ফাঁকা — প্রোডাক্টে দাম বসান।', $pe);
        } elseif (!$p->is_in_stock()) {
            $a('warn', 'মূল প্রোডাক্টের স্টক', '"স্টক শেষ" দেখাচ্ছে — অর্ডার আসবে না।', $pe);
        } else {
            $a('ok', 'মূল প্রোডাক্ট', $p->get_name() . ' — ৳' . bijf_n($p->get_price()), $pe);
        }
    }
    $pg = get_option('bijf_pg', []);
    foreach (['land' => ['ল্যান্ডিং পেজ', ['bijf_page', 'bijf_landing']], 'thx' => ['থ্যাংক-ইউ পেজ', ['bijf_thanks']]] as $k => $v) {
        $id = (int) ($pg[$k] ?? 0);
        $st = $id ? get_post_status($id) : false;
        if ($st !== 'publish') {
            $a('bad', $v[0], $id ? 'পেজটি পাবলিশড নয়।' : 'পেজ তৈরি হয়নি — সেটিংস পেজে "পেজ তৈরি" চাপুন।', $id ? get_edit_post_link($id, 'raw') : $set);
        } else {
            $ct = (string) get_post_field('post_content', $id);
            $has = false;
            foreach ($v[1] as $sc) {
                if (has_shortcode($ct, $sc)) {
                    $has = true;
                }
            }
            $a($has ? 'ok' : 'warn', $v[0], $has ? get_permalink($id) : 'পেজে শর্টকোড নেই — কনটেন্টে ' . '[' . $v[1][count($v[1]) - 1] . '] বসান।', $has ? get_permalink($id) : get_edit_post_link($id, 'raw'));
        }
    }
    $ib = bijf_img_issues($o);
    if ($ib) {
        $ls = [];
        foreach (array_slice($ib, 0, 4) as $x) {
            $ls[] = $x[0] . ' (' . basename(strtok($x[1], '?')) . ')';
        }
        $a('warn', 'ছবির ফাইল (' . bijf_bn(count($ib)) . 'টি পাওয়া যায়নি)', implode(', ', $ls) . (count($ib) > 4 ? '…' : '') . ' — ফাইল মুছে গেছে। পেজে নিজে থেকে বিকল্প দেখানো হয়, তবু সেটিংসে ছবি আবার বেছে নিন।', $set);
    } else {
        $a('ok', 'ছবির ফাইল', 'সেটিংসের সব ছবির ফাইল সার্ভারে আছে।');
    }
    foreach (['bijf_ev' => 'অ্যানালিটিক্স', 'bijf_leads' => 'অসম্পূর্ণ অর্ডার'] as $tb => $lb) {
        $full = $wpdb->prefix . $tb;
        $ex = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $full)) === $full;
        $a($ex ? 'ok' : 'bad', 'ডাটাবেস টেবিল — ' . $lb, $ex ? '' : 'টেবিল নেই — নিচের "ডাটাবেস ঠিক করুন" বাটন চাপুন।');
    }
    // ট্র্যাকিং
    if (!$t['on']) {
        $a('off', 'ট্র্যাকিং মাস্টার সুইচ', 'বন্ধ আছে — কোনো Pixel/সার্ভার ইভেন্ট যাচ্ছে না।', $set);
    } else {
        if ($t['fb'] === '') {
            $a('warn', 'Facebook Pixel', 'Pixel ID দেওয়া হয়নি।', $set);
        } else {
            $a(strlen($t['fb']) >= 10 ? 'ok' : 'warn', 'Facebook Pixel ID', strlen($t['fb']) >= 10 ? $t['fb'] : 'ID ছোট লাগছে — আবার দেখুন।');
            if ($t['tok'] === '') {
                $a('warn', 'Conversion API টোকেন', 'নেই — শুধু ব্রাউজার ট্র্যাকিং চলছে (ব্রাউজার ব্লক করলে ডাটা হারাবে)।', $set);
            } elseif (!$t['sst']) {
                $a('off', 'সার্ভার-সাইড ট্র্যাকিং', 'বন্ধ আছে।', $set);
            } else {
                $a('ok', 'Conversion API টোকেন', 'দেওয়া আছে, সার্ভার-সাইড চালু।');
            }
            if ($live && $t['tok'] !== '') {
                $r = wp_remote_get('https://graph.facebook.com/' . BIJF_FBV . '/' . $t['fb'] . '?fields=name', ['timeout' => 8, 'headers' => ['Authorization' => 'Bearer ' . $t['tok']]]);
                if (is_wp_error($r)) {
                    $a('bad', 'Facebook লাইভ যাচাই', $r->get_error_message());
                } else {
                    $j = json_decode(wp_remote_retrieve_body($r), true);
                    if (!empty($j['name'])) {
                        $a('ok', 'Facebook লাইভ যাচাই', 'টোকেন কাজ করছে — Pixel/Dataset: ' . $j['name']);
                    } else {
                        $a('bad', 'Facebook লাইভ যাচাই', (string) ($j['error']['message'] ?? 'টোকেন বা Pixel ID ভুল / অ্যাক্সেস নেই।'));
                    }
                }
            }
        }
        if ($t['test'] !== '') {
            $a('warn', 'FB Test Event Code এখনো বসানো', 'টেস্ট শেষ হলে মুছে দিন, নইলে সার্ভার-সেলস "টেস্ট" হিসেবে যাবে।', $set);
        }
        if ($t['ga'] !== '' && $t['sst'] && $t['gsec'] === '') {
            $a('warn', 'GA4 API Secret', 'নেই — GA4 Purchase শুধু ব্রাউজার থেকে যাবে।', $set);
        } elseif ($t['ga'] !== '') {
            $a('ok', 'Google Analytics 4', $t['ga']);
        }
    }
    // অ্যালার্ট
    if (!empty($o['tg_on'])) {
        $tok = trim((string) $o['tg_token']);
        if (!preg_match('/^\d+:[A-Za-z0-9_-]+$/', $tok) || trim((string) $o['tg_chat']) === '') {
            $a('bad', 'Telegram অ্যালার্ট', 'টোকেন বা চ্যাট আইডি ফাঁকা/ভুল।', $set);
        } elseif ($live) {
            $r = wp_remote_get('https://api.telegram.org/bot' . $tok . '/getMe', ['timeout' => 8]);
            $j = is_wp_error($r) ? null : json_decode(wp_remote_retrieve_body($r), true);
            $a(!empty($j['ok']) ? 'ok' : 'bad', 'Telegram বট', !empty($j['ok']) ? '@' . ($j['result']['username'] ?? '') . ' কাজ করছে' : 'টোকেন ভুল বা Telegram-এ পৌঁছানো যায়নি।');
        } else {
            $a('ok', 'Telegram অ্যালার্ট', 'চালু — "এখনই যাচাই" বা "Telegram টেস্ট" চাপুন।');
        }
    } else {
        $a('off', 'Telegram অ্যালার্ট', 'বন্ধ আছে।', $set);
    }
    if (!empty($o['wa_on'])) {
        $a(trim((string) $o['wa_phone']) !== '' && trim((string) $o['wa_key']) !== '' ? 'ok' : 'bad', 'WhatsApp অ্যালার্ট (CallMeBot)', trim((string) $o['wa_phone']) !== '' && trim((string) $o['wa_key']) !== '' ? 'চালু' : 'ফোন বা API Key ফাঁকা।', $set);
    }
    // ফিচার
    if ($woo) {
        if (!empty($o['bump_on'])) {
            $a(bijf_bump() ? 'ok' : 'bad', 'অর্ডার বাম্প', bijf_bump() ? 'ঠিক আছে' : 'চালু আছে কিন্তু প্রোডাক্ট ID ভুল / পাবলিশড নয় / মূল প্রোডাক্টের সমান — ফর্মে দেখাবে না।', $set);
        } else {
            $a('off', 'অর্ডার বাম্প', 'বন্ধ আছে।');
        }
        $thx = (int) ($pg['thx'] ?? 0) && get_post_status((int) $pg['thx']) === 'publish';
        foreach (['up' => 'আপসেল', 'dn' => 'ডাউনসেল'] as $k => $lb) {
            if (empty($o[$k . '_on'])) {
                $a('off', $lb, 'বন্ধ আছে।');
                continue;
            }
            if (!bijf_off($k)) {
                $a('bad', $lb, 'চালু আছে কিন্তু প্রোডাক্ট ID ভুল / পাবলিশড নয় — অফার দেখাবে না।', $set);
            } elseif (!$thx) {
                $a('bad', $lb, 'থ্যাংক-ইউ পেজ পাবলিশড নয় — অফার পেজ দেখাবে না।', $set);
            } else {
                $a('ok', $lb, 'ঠিক আছে');
            }
        }
        $lines = array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string) $o['packs'])));
        $vp = count(bijf_packs());
        if (!$lines) {
            $a('off', 'প্যাক অপশন', 'ফাঁকা — একটি প্যাকেই অর্ডার হবে।');
        } elseif ($vp === 0) {
            $a('bad', 'প্যাক অপশন', 'কোনো লাইনের প্রোডাক্ট ID ঠিক নয় — প্যাক দেখাবে না।', $set);
        } elseif ($vp < count($lines)) {
            $a('warn', 'প্যাক অপশন', count($lines) - $vp . ' টি লাইন বাদ গেছে (ID ভুল/পাবলিশড নয়)। চালু: ' . $vp . ' টি।', $set);
        } else {
            $a('ok', 'প্যাক অপশন', $vp . ' টি প্যাক চালু');
        }
        if (!empty($o['coupon_on'])) {
            $a(function_exists('wc_coupons_enabled') && wc_coupons_enabled() ? 'ok' : 'bad', 'কুপন', function_exists('wc_coupons_enabled') && wc_coupons_enabled() ? 'চালু' : 'WooCommerce → Settings → General → "Enable coupons" চালু করুন।');
        } else {
            $a('off', 'কুপন', 'বন্ধ আছে।');
        }
    }
    if (!empty($o['ab_on'])) {
        $ch = trim($o['ab_title'] . $o['ab_lead'] . $o['ab_cta'] . $o['ab_sbtn']) !== '';
        $a($ch ? 'ok' : 'warn', 'A/B টেস্ট', $ch ? 'চালু' : 'চালু আছে কিন্তু B ভার্সনে কিছুই বদলানো হয়নি — টেস্ট অর্থহীন।', $set);
    } else {
        $a('off', 'A/B টেস্ট', 'বন্ধ আছে।');
    }
    if ((int) $o['d_in'] === 0 && (int) $o['d_out'] === 0 && empty($o['ship_free'])) {
        $a('warn', 'ডেলিভারি চার্জ', 'দুটোই ৳০ — ইচ্ছাকৃত না হলে সেটিংসে ঠিক করুন।', $set);
    }
    if ((int) $o['dup_min'] === 0) {
        $a('warn', 'ডুপ্লিকেট অর্ডার গার্ড', 'বন্ধ আছে — একই নম্বরে বারবার অর্ডার ঢুকতে পারে।', $set);
    } else {
        $a('ok', 'ডুপ্লিকেট অর্ডার গার্ড', bijf_bn((int) $o['dup_min']) . ' মিনিট');
    }
    if (trim((string) $o['xprods']) !== '') {
        $xn = count(bijf_xprods());
        $a($xn > 0 ? 'ok' : 'bad', 'এক্সট্রা প্রোডাক্ট', $xn > 0 ? $xn . ' টি চালু' : 'কোনো লাইনের প্রোডাক্ট ID ঠিক নয়/পাবলিশড নয়/স্টকে নেই — সেকশন দেখাবে না।', $set);
    }
    if ($t['gtm'] !== '' && ($t['ga'] !== '' || $t['fb'] !== '')) {
        $a('warn', 'GTM + সরাসরি Pixel/GA4', 'GTM কনটেইনারের ভেতরেও Facebook/GA4 ট্যাগ থাকলে ইভেন্ট ডাবল গুনবে — একটি জায়গায় রাখুন।', $set);
    }
    if (!empty($o['ret_on'])) {
        $rt = $t['fb'] !== '' && $t['tok'] !== '' || $t['ga'] !== '' && $t['gsec'] !== '' || $t['hook'] !== '';
        $a($rt ? 'ok' : 'warn', 'ক্যানসেল/রিটার্ন সিগন্যাল', $rt ? 'চালু' : 'চালু আছে কিন্তু CAPI টোকেন, GA4 Secret বা Webhook কিছুই নেই — কোথাও যাবে না।', $set);
    }
    // ক্যাশ ও ইমেইল
    $cp = [];
    foreach (['WP_ROCKET_VERSION' => 'WP Rocket', 'LSCWP_V' => 'LiteSpeed Cache', 'W3TC' => 'W3 Total Cache', 'WPCACHEHOME' => 'WP Super Cache', 'AUTOPTIMIZE_PLUGIN_VERSION' => 'Autoptimize', 'BREEZE_VERSION' => 'Breeze'] as $k => $n) {
        if (defined($k)) {
            $cp[] = $n;
        }
    }
    if (class_exists('WpFastestCache')) {
        $cp[] = 'WP Fastest Cache';
    }
    if ($cp) {
        $a('warn', 'ক্যাশ প্লাগইন: ' . implode(', ', $cp), 'ল্যান্ডিং ও থ্যাংক-ইউ পেজ ক্যাশ থেকে বাদ (exclude) দিন, নইলে A/B, অফার ও নন্স ঠিক চলবে না।');
    } else {
        $a('ok', 'ক্যাশ প্লাগইন', 'কোনো পরিচিত ক্যাশ প্লাগইন পাওয়া যায়নি।');
    }
    if (!empty($o['mail'])) {
        $sm = defined('FLUENTMAIL') || defined('WPMS_PLUGIN_VER') || class_exists('PostmanSmtp') || defined('EASY_WP_SMTP_VERSION');
        $a($sm ? 'ok' : 'warn', 'অর্ডার ইমেইল', $sm ? 'চালু, SMTP প্লাগইন আছে' : 'চালু কিন্তু SMTP প্লাগইন নেই — ইমেইল স্প্যামে যেতে পারে।');
    } else {
        $a('off', 'অর্ডার ইমেইল', 'বন্ধ আছে (Telegram অ্যালার্ট ব্যবহার করতে পারেন)।');
    }
    $er = (string) get_option('bijf_err', '');
    if ($er !== '') {
        $a('warn', 'সর্বশেষ সতর্কতা', $er);
    } else {
        $a('ok', 'সর্বশেষ সতর্কতা', 'কোনো সতর্কতা নেই');
    }
    return $c;
}
add_action('admin_post_bijf_hc_act', function () {
    if (!current_user_can('manage_options')) {
        wp_die('অনুমতি নেই');
    }
    check_admin_referer('bijf_hc');
    $do = sanitize_key($_GET['do'] ?? '');
    $m = '';
    $er = '';
    if ($do === 'tg') {
        $ok = bijf_tg_send("✅ বীজ ফানেল টেস্ট মেসেজ\nTelegram অ্যালার্ট ঠিকমতো কাজ করছে।", $er, true);
        $m = $ok ? '✅ Telegram-এ টেস্ট মেসেজ পাঠানো হয়েছে — চ্যাট চেক করুন।' : '❌ Telegram মেসেজ যায়নি: ' . $er;
    } elseif ($do === 'wa') {
        $ok = bijf_wa_send("✅ বীজ ফানেল টেস্ট মেসেজ — WhatsApp অ্যালার্ট কাজ করছে।", $er, true);
        $m = $ok ? '✅ WhatsApp টেস্ট মেসেজ পাঠানো হয়েছে।' : '❌ WhatsApp মেসেজ যায়নি: ' . $er;
    } elseif ($do === 'db') {
        bijf_db();
        $m = '✅ ডাটাবেস টেবিল যাচাই/তৈরি হয়েছে।';
    } elseif ($do === 'clr') {
        delete_option('bijf_err');
        $m = '✅ সতর্কতা মুছে ফেলা হয়েছে।';
    }
    set_transient('bijf_hc_msg', $m, 120);
    wp_safe_redirect(admin_url('admin.php?page=bijf-health'));
    exit;
});
function bijf_health_pg()
{
    if (!current_user_can('manage_options')) {
        return;
    }
    $live = isset($_GET['run']) && wp_verify_nonce(wp_unslash($_GET['_wpnonce'] ?? ''), 'bijf_hc');
    $rows = bijf_checks($live);
    $n = ['ok' => 0, 'warn' => 0, 'bad' => 0, 'off' => 0];
    foreach ($rows as $r) {
        $n[$r[0]]++;
    }
    $msg = get_transient('bijf_hc_msg');
    if ($msg) {
        delete_transient('bijf_hc_msg');
    }
    $act = function ($do, $lb) use ($n) {
        return '<a class="button" href="' . esc_url(wp_nonce_url(admin_url('admin-post.php?action=bijf_hc_act&do=' . $do), 'bijf_hc')) . '">' . esc_html($lb) . '</a> ';
    };
    $ic = ['ok' => '✅', 'warn' => '⚠️', 'bad' => '❌', 'off' => '⚪'];
    echo bijf_admin_css();
    ?>
<div class="wrap bjx"><h1>✅ সব ঠিক আছে? — হেলথ চেক</h1>
<?php 
    if ($msg) {
        echo '<div class="notice notice-info is-dismissible"><p>' . esc_html($msg) . '</p></div>';
    }
    ?>
<div class="cd"><div><b><?php 
    echo esc_html(bijf_bn($n['ok']));
    ?></b><span>✅ ঠিক আছে</span></div><div><b><?php 
    echo esc_html(bijf_bn($n['warn']));
    ?></b><span>⚠️ সতর্কতা</span></div><div><b><?php 
    echo esc_html(bijf_bn($n['bad']));
    ?></b><span>❌ সমস্যা — ঠিক করুন</span></div><div><b><?php 
    echo esc_html(bijf_bn($n['off']));
    ?></b><span>⚪ বন্ধ ফিচার</span></div></div>
<p><a class="button button-primary" href="<?php 
    echo esc_url(wp_nonce_url(admin_url('admin.php?page=bijf-health&run=1'), 'bijf_hc'));
    ?>">🔍 এখনই যাচাই করুন (Facebook/Telegram লাইভ চেক সহ)</a> <?php 
    echo $act('tg', '📨 Telegram টেস্ট মেসেজ') . $act('wa', '💬 WhatsApp টেস্ট') . $act('db', '🛠 ডাটাবেস ঠিক করুন') . $act('clr', '🧹 সতর্কতা মুছুন');
    ?></p>
<?php 
    if (!$live) {
        echo '<p style="color:#50575e">লাইভ চেক (Facebook টোকেন ও Telegram বট) শুধু বাটন চাপলে হয়, তাই এই পেজ সবসময় দ্রুত খোলে।</p>';
    }
    ?>
<div class="bx"><table><tr><th style="width:40px"></th><th style="width:260px">পরীক্ষা</th><th>ফলাফল / কী করবেন</th></tr>
<?php 
    foreach ($rows as $r) {
        echo '<tr><td style="font-size:18px">' . $ic[$r[0]] . '</td><td><b>' . esc_html($r[1]) . '</b></td><td>' . ($r[3] !== '' && $r[0] !== 'ok' ? '<a href="' . esc_url($r[3]) . '">' : '') . esc_html($r[2]) . ($r[3] !== '' && $r[0] !== 'ok' ? ' →</a>' : '') . '</td></tr>';
    }
    ?></table></div>
<p style="color:#50575e;font-size:12.5px">টিপ: লাইভে যাওয়ার আগে একটি টেস্ট অর্ডার দিয়ে অর্ডার বাম্প, আপসেল, কুপন ও Telegram অ্যালার্ট একবার দেখে নিন।</p></div>
<?php 
}
