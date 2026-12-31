<?php
/**
 * বীজ ফানেল — নতুন অ্যাডমিন UI (v6.2)
 *
 * - সেটআপ উইজার্ড (প্রথমবার ৪ ধাপ)
 * - ড্যাশবোর্ড
 * - সহজ ফিল্ড: সুইচ, স্লাইডার, ছবি বাছাই, প্রোডাক্ট ড্রপডাউন
 * - রিপিটার কার্ড (বীজ / সুবিধা / FAQ / ট্রাস্ট লাইন / প্যাক / এক্সট্রা প্রোডাক্ট) — আগের `a|b|c` লেখা আর টাইপ করতে হয় না
 * - ট্র্যাকিং কানেক্ট কার্ড + "কানেকশন টেস্ট"
 *
 * সেভ করা ডেটার ফরম্যাট (bijf_o) আগের মতোই — তাই ফ্রন্টএন্ড কোডে হাত পড়েনি।
 */
if (!defined('ABSPATH')) {
    exit;
}

/* ====================== ছোট হেল্পার ====================== */

/* সব সেটিংসের লেবেল থেকে "শিরোনাম" ও "ছোট ব্যাখ্যা" আলাদা করা */
function bijf_ui_split_label($s)
{
    $s = trim((string) $s);
    $hint = '';
    if (strpos($s, ' — ') !== false) {
        list($a, $b) = explode(' — ', $s, 2);
        if (mb_strlen($b) >= 25) {
            $s = trim($a);
            $hint = trim($b);
        }
    }
    if (preg_match('/^(.*?)\s*\((.+)\)\s*$/us', $s, $m) && mb_strlen($m[1]) >= 3) {
        $s = trim($m[1]);
        $hint = trim($m[2] . ($hint !== '' ? ' — ' . $hint : ''));
    }
    if (preg_match('/^(px|৳)$/u', $hint)) {
        $hint = '';
    }
    return [$s, $hint];
}

/* কঠিন ফিল্ডগুলোর পরিষ্কার লেবেল ও গাইড */
function bijf_ui_labels()
{
    return [
        'phone' => ['ফোন নম্বর', 'গ্রাহক এই নম্বরে কল করবে। যেমন: 01712345678'],
        'wa' => ['WhatsApp নম্বর', 'দেশের কোডসহ, শুধু সংখ্যা। যেমন: 8801712345678'],
        'fb_px' => ['Pixel ID (Dataset ID)', 'শুধু সংখ্যা। Events Manager → আপনার Pixel → Settings-এর উপরে দেখুন।'],
        'fb_tok' => ['Conversions API Access Token', 'Events Manager → Settings → Conversions API → "Generate access token"। এটা গোপন রাখুন।'],
        'fb_test' => ['Test Event Code (শুধু টেস্টের সময়)', 'Events Manager → Test Events ট্যাব থেকে কপি করুন (যেমন TEST12345)। প্রতিবার নতুন সেশনে কোড বদলায়। লাইভে যাওয়ার আগে ফাঁকা করে দিন।'],
        'tt_px' => ['TikTok Pixel ID', 'TikTok Events Manager → Web Events থেকে।'],
        'ga4' => ['Measurement ID', 'GA4 → Admin → Data streams। দেখতে G-XXXXXXXXXX এর মতো।'],
        'ga_sec' => ['API Secret', 'ঐচ্ছিক — সার্ভার থেকে Purchase পাঠাতে লাগে। Data streams → Measurement Protocol API secrets।'],
        'gtm_id' => ['GTM Container ID', 'ঐচ্ছিক। দেখতে GTM-XXXXXXX। দিলে view_item / begin_checkout / purchase ইভেন্ট dataLayer-এ যাবে।'],
        'hook_url' => ['ওয়েবহুক / সার্ভার GTM URL', 'ঐচ্ছিক — নতুন অর্ডার, ক্যানসেল ও রিটার্নের ডেটা এই ঠিকানায় পাঠানো হবে।'],
        'ret_st' => ['রিটার্ন ধরার অতিরিক্ত স্ট্যাটাস', 'কমা দিয়ে লিখুন, যেমন: returned,rto'],
        'tg_token' => ['Telegram Bot Token', 'Telegram-এ @BotFather দিয়ে বট বানিয়ে টোকেন কপি করুন।'],
        'tg_chat' => ['Telegram Chat ID', 'বটকে একটা মেসেজ দিন, তারপর @userinfobot থেকে নিজের আইডি নিন।'],
        'wa_phone' => ['আপনার WhatsApp নম্বর', 'যে নম্বরে অ্যালার্ট আসবে। যেমন: 01712345678'],
        'wa_key' => ['CallMeBot API Key', 'ঐচ্ছিক। callmebot.com থেকে WhatsApp-এর জন্য ফ্রি কী নিন।'],
        'ship_min' => ['এত টাকা বা বেশির অর্ডারে ডেলিভারি ফ্রি', '০ দিলে এই সুবিধা বন্ধ। কুপনের ছাড়ের পরের টাকা ধরা হয়।'],
        'mp_disc' => ['একাধিক প্রোডাক্টে ছাড়', 'প্রতি লাইনে একটি নিয়ম: সংখ্যা | ছাড়। উদাহরণ — "2 | 30" = ২টি নিলে ৳৩০ ছাড়; "3 | 10%" = ৩টি নিলে ১০% ছাড়। যত বেশি সংখ্যা, তত বড় নিয়ম প্রযোজ্য হবে। ফাঁকা = ছাড় নেই।'],
        'mp_ship' => ['একাধিক প্রোডাক্টে ডেলিভারি চার্জ', 'প্রতি লাইনে একটি নিয়ম: সংখ্যা | চার্জ। উদাহরণ — "2 | 60" = ২টি নিলে ডেলিভারি ৳৬০; "3 | ফ্রি" = ৩টি নিলে ফ্রি। ফাঁকা = সাধারণ নিয়ম। "সব অর্ডারে ফ্রি", কুপনের ফ্রি শিপিং ও "এত টাকার অর্ডারে ফ্রি" থাকলে সেগুলোই আগে কাজ করবে।'],
        'vid_url' => ['YouTube ভিডিওর লিংক', 'যেকোনো YouTube লিংক বসান (youtube.com/watch?v=…, youtu.be/…, shorts)। পেজ পুরো লোড হওয়ার পরে ভিডিও লোড হবে, তাই পেজ ধীর হবে না। ফাঁকা = সেকশন নেই।'],
        'dup_min' => ['ডুপ্লিকেট অর্ডার ঠেকান (মিনিট)', 'একই ফোন নম্বর থেকে এত মিনিটের মধ্যে দ্বিতীয় অর্ডার নেওয়া হবে না। ০ = বন্ধ।'],
    ];
}

/* যেসব ফিল্ড "উন্নত" ড্রয়ারে যাবে (সাধারণ ব্যবহারকারীর দরকার কম) */
function bijf_ui_advanced_keys()
{
    return ['sst_all', 'trk_adm', 'ret_st', 'ship_val', 'ship_lbl', 'dup_min', 'ab_title', 'ab_lead', 'ab_cta', 'ab_sbtn', 'bump_price', 'up_price', 'dn_price', 'al_up'];
}

/* WooCommerce প্রোডাক্ট তালিকা (ড্রপডাউনের জন্য) — ভ্যারিয়েশনসহ */
function bijf_ui_products()
{
    static $list = null;
    if ($list !== null) {
        return $list;
    }
    $list = [];
    if (!function_exists('wc_get_products')) {
        return $list;
    }
    $main = (int) get_option('bijf_pid');
    $ps = wc_get_products(['limit' => 150, 'status' => 'publish', 'orderby' => 'title', 'order' => 'ASC']);
    foreach ($ps as $p) {
        if ($p->get_id() === $main) {
            continue;
        }
        $price = $p->get_price() !== '' ? ' — ৳' . bijf_bn(number_format((float) $p->get_price())) : '';
        $list[] = ['id' => $p->get_id(), 'label' => $p->get_name() . $price . ' (#' . $p->get_id() . ')', 'var' => false];
        if ($p->is_type('variable')) {
            foreach (array_slice($p->get_children(), 0, 30) as $vid) {
                $vp = wc_get_product($vid);
                if ($vp) {
                    $list[] = ['id' => $vid, 'label' => '↳ ' . wp_strip_all_tags($vp->get_name()) . ' — ৳' . bijf_bn(number_format((float) $vp->get_price())) . ' (#' . $vid . ')', 'var' => true];
                }
            }
        }
    }
    return $list;
}

/* "নাম|সংখ্যা|বিবরণ" ধরনের সেভ করা লেখা → সারির অ্যারে */
function bijf_ui_parse_rows($text, $n)
{
    $rows = [];
    foreach (preg_split('/\r?\n/', (string) $text) as $l) {
        if (trim($l) === '') {
            continue;
        }
        $p = array_map('trim', explode('|', $l));
        $p = array_pad($p, $n, '');
        $rows[] = array_slice($p, 0, $n);
    }
    return $rows;
}

/* রিপিটারের কনফিগ: [কী, লেবেল, ধরন, প্লেসহোল্ডার] */
function bijf_ui_rep_cfg()
{
    return [
        'products' => ['title' => '🌱 বীজের তালিকা', 'hint' => 'ল্যান্ডিং পেজে প্রতিটি সারি একটি কার্ড হয়ে দেখাবে। "বীজ সংখ্যা" যোগ হয়ে মোট সংখ্যা বসবে।', 'item' => 'বীজ', 'cols' => [['name', 'নাম', 'text', 'যেমন: টমেটো (দীপালী F1)'], ['seeds', 'বীজ সংখ্যা', 'number', '10'], ['desc', 'ছোট বিবরণ', 'textarea', 'ফলন, সময়, বিশেষত্ব…'], ['img', 'ছবি', 'image', '']]],
        'combo_list' => ['title' => '📦 কম্বো প্যাকে যা যা পাচ্ছেন (বড় তালিকা)', 'hint' => 'বীজের কার্ডের উপরে ছবিসহ বড় অক্ষরে এই তালিকা দেখাবে (যেমন: হাইব্রিড টমেটো — ১০টি)। সব সংখ্যা যোগ হয়ে "মোট ... টি বীজ" বসবে। ছবি না দিলে ওই ক্রমের বীজের ছবি বসবে।', 'item' => 'আইটেম', 'cols' => [['name', 'নাম', 'text', 'যেমন: হাইব্রিড টমেটো'], ['seeds', 'বীজ সংখ্যা', 'number', '10'], ['img', 'ছবি (ঐচ্ছিক)', 'image', '']]],
        'ben' => ['title' => '⭐ সুবিধা', 'hint' => 'কেন এই পণ্য — ছোট পয়েন্টে।', 'item' => 'সুবিধা', 'cols' => [['title', 'শিরোনাম', 'text', 'যেমন: ক্যাশ অন ডেলিভারি'], ['desc', 'বিবরণ', 'textarea', '']]],
        'faq' => ['title' => '❓ সাধারণ প্রশ্ন (FAQ)', 'hint' => 'গ্রাহকের সবচেয়ে বেশি করা প্রশ্ন ও উত্তর।', 'item' => 'প্রশ্ন', 'cols' => [['q', 'প্রশ্ন', 'text', ''], ['a', 'উত্তর', 'textarea', '']]],
        'strip' => ['title' => '🚚 ট্রাস্ট লাইন', 'hint' => 'হিরোর নিচে ছোট আইকনসহ আশ্বাসবাণী।', 'item' => 'লাইন', 'cols' => [['icon', 'আইকন (ইমোজি)', 'emoji', '🚚'], ['text', 'লেখা', 'text', 'সারা দেশে হোম ডেলিভারি']]],
        'thxs' => ['title' => '✅ থ্যাংক-ইউ পেজ — এরপর কী হবে', 'hint' => 'অর্ডারের পর গ্রাহক ধাপে ধাপে কী ঘটবে দেখবে।', 'item' => 'ধাপ', 'cols' => [['line', 'ধাপ', 'text', 'যেমন: আমরা ফোন করে কনফার্ম করব']]],
        'packs' => ['title' => '📦 প্যাক অপশন', 'hint' => 'গ্রাহক একাধিক প্যাক থেকে বেছে নিতে পারবে (সর্বোচ্চ ৬টি)। ফাঁকা রাখলে আগের মতো একটিই প্যাক।', 'item' => 'প্যাক', 'cols' => [['id', 'প্রোডাক্ট', 'product', ''], ['label', 'লেবেল', 'text', 'যেমন: ২ প্যাক'], ['price', 'দাম ৳', 'number', 'ফাঁকা = প্রোডাক্টের দাম'], ['badge', 'ব্যাজ', 'text', 'যেমন: জনপ্রিয়'], ['ship', 'ডেলিভারি', 'ship', '']]],
        'xprods' => ['title' => '➕ এক্সট্রা প্রোডাক্ট', 'hint' => 'চেকআউটে অতিরিক্ত পণ্য যোগ করার সুযোগ (সর্বোচ্চ ৮টি)। ফাঁকা রাখলে সেকশন দেখাবে না।', 'item' => 'প্রোডাক্ট', 'cols' => [['id', 'প্রোডাক্ট', 'product', ''], ['label', 'লেবেল', 'text', 'ফাঁকা = প্রোডাক্টের নাম'], ['price', 'অফার দাম ৳', 'number', 'ফাঁকা = নিজের দাম'], ['desc', 'ছোট বিবরণ', 'text', 'যেমন: ১৫টি বীজ']]],
    ];
}

/* ====================== ফিল্ড রেন্ডার ====================== */

function bijf_ui_field($k, $f, $o)
{
    $LB = bijf_ui_labels();
    list($label, $hint) = isset($LB[$k]) ? $LB[$k] : bijf_ui_split_label($f[0]);
    $id = 'bj_' . $k;
    $nm = 'bijf_o[' . $k . ']';
    $v = $o[$k];
    $t = $f[1];
    $def = $f[2];
    $secret = in_array($k, ['fb_tok', 'ga_sec', 'tg_token', 'wa_key'], true);
    $range = ['pad' => [20, 140], 'hpad' => [20, 160], 'gap' => [8, 48], 'w' => [800, 1400], 'r' => [0, 32], 'fs' => [14, 22]];
    $h = '<div class="bj-f bj-t-' . esc_attr($t) . '" data-k="' . esc_attr($k) . '">';

    if ($t === 'b') {
        if (!isset($LB[$k])) {
            $extra = rtrim(preg_replace('/^চালু\s*\(?/u', '', (string) ($f[3] ?? '')), ')');
            $hint = trim($hint . ($hint !== '' && $extra !== '' ? ' — ' : '') . $extra);
        }
        $h .= '<label class="bj-sw"><input type="hidden" name="' . $nm . '" value="0"><input type="checkbox" id="' . $id . '" name="' . $nm . '" value="1" data-def="' . (int) $def . '"' . checked(1, (int) $v, false) . '><span class="bj-sl"></span><span class="bj-swt">' . esc_html($label) . '</span></label>';
        if ($hint !== '') {
            $h .= '<p class="bj-h">' . esc_html($hint) . '</p>';
        }
        return $h . '</div>';
    }

    $h .= '<label for="' . $id . '">' . esc_html($label) . '</label>';
    if ($t === 'a') {
        $h .= '<textarea id="' . $id . '" name="' . $nm . '" rows="3" data-def="' . esc_attr($def) . '">' . esc_textarea($v) . '</textarea>';
    } elseif ($t === 'i') {
        $h .= '<div class="bj-img"><img src="' . esc_url($v) . '" alt="" onerror="this.style.visibility=\'hidden\'"><div><input type="hidden" class="bi" id="' . $id . '" name="' . $nm . '" value="' . esc_attr($v) . '" data-def="' . esc_attr($def) . '"><button type="button" class="button bpick">📷 ছবি বাছুন</button> <button type="button" class="button-link bj-imgrm">মুছুন</button></div></div>';
    } elseif ($t === 'c') {
        $h .= '<input type="text" id="' . $id . '" name="' . $nm . '" value="' . esc_attr($v) . '" class="bc" data-default-color="' . esc_attr($def) . '" data-def="' . esc_attr($def) . '">';
    } elseif ($t === 'n' && substr($k, -4) === '_pid') {
        $h .= bijf_ui_pid_select($id, $nm, (int) $v);
    } elseif ($t === 'n') {
        $unit = '';
        if (preg_match('/px/', $f[0])) {
            $unit = 'px';
        } elseif (strpos($f[0], '৳') !== false || strpos($label, 'টাকা') !== false) {
            $unit = '৳';
        } elseif (strpos($f[0], 'মিনিট') !== false) {
            $unit = 'মিনিট';
        } elseif (strpos($f[0], 'সেকেন্ড') !== false) {
            $unit = 'সেকেন্ড';
        }
        if (isset($range[$k])) {
            $h .= '<div class="bj-rg"><input type="range" min="' . $range[$k][0] . '" max="' . $range[$k][1] . '" value="' . esc_attr($v) . '" data-for="' . $id . '"><span class="bj-num"><input type="number" min="0" id="' . $id . '" name="' . $nm . '" value="' . esc_attr($v) . '" data-def="' . esc_attr($def) . '"><i>px</i></span></div>';
        } else {
            $h .= '<span class="bj-num"><input type="number" min="0" id="' . $id . '" name="' . $nm . '" value="' . esc_attr($v) . '" data-def="' . esc_attr($def) . '">' . ($unit !== '' ? '<i>' . esc_html($unit) . '</i>' : '') . '</span>';
        }
    } else {
        $ph = in_array($k, ['phone', 'wa', 'wa_phone'], true) ? $def : '';
        $type = $secret ? 'password' : 'text';
        $mode = in_array($k, ['phone', 'wa', 'wa_phone', 'fb_px', 'tt_px'], true) ? ' inputmode="numeric"' : '';
        if ($k === 'tt_px') {
            $mode = '';
        }
        $h .= '<div class="bj-inwrap"><input type="' . $type . '" id="' . $id . '" name="' . $nm . '" value="' . esc_attr($v) . '" data-def="' . esc_attr($def) . '" data-v="' . esc_attr($k) . '" autocomplete="off"' . $mode . ($ph !== '' ? ' placeholder="' . esc_attr($ph) . '"' : '') . '>' . ($secret ? '<button type="button" class="bj-eye" aria-label="দেখান/লুকান">👁</button>' : '') . '</div><p class="bj-err" hidden></p>';
    }
    if ($hint !== '') {
        $h .= '<p class="bj-h">' . esc_html($hint) . '</p>';
    }
    return $h . '</div>';
}

function bijf_ui_pid_select($id, $nm, $cur)
{
    $s = '<select id="' . esc_attr($id) . '" name="' . esc_attr($nm) . '" class="bj-pid" data-def="0"><option value="0">— কোনো প্রোডাক্ট বাছা হয়নি —</option>';
    $found = false;
    foreach (bijf_ui_products() as $p) {
        if ($p['var']) {
            continue;
        }
        $sel = $cur === $p['id'];
        $found = $found || $sel;
        $s .= '<option value="' . (int) $p['id'] . '"' . selected($sel, true, false) . '>' . esc_html($p['label']) . '</option>';
    }
    if ($cur > 0 && !$found) {
        $s .= '<option value="' . $cur . '" selected>প্রোডাক্ট #' . $cur . ' (তালিকায় নেই)</option>';
    }
    return $s . '</select><p class="bj-h"><a href="' . esc_url(admin_url('post-new.php?post_type=product')) . '" target="_blank">+ নতুন WooCommerce প্রোডাক্ট বানান</a></p>';
}

/* রিপিটার কার্ড (সারিগুলো JS বানায়; লুকানো textarea-তে সেভের ফরম্যাট থাকে) */
function bijf_ui_repeater($k, $f, $o, $wiz = '')
{
    $cfg = bijf_ui_rep_cfg()[$k];
    $n = count($cfg['cols']);
    $rows = bijf_ui_parse_rows($o[$k], $n);
    if ($k === 'products') {
        foreach ($rows as $i => &$r) {
            $r[3] = !empty($o['img' . ($i + 1)]) ? $o['img' . ($i + 1)] : $r[3];
        }
        unset($r);
    }
    $defrows = bijf_ui_parse_rows($f[2], $n);
    $h = '<div class="bj-card" data-reset="1"' . ($wiz !== '' ? ' data-wiz="' . esc_attr($wiz) . '"' : '') . '><div class="bj-ch"><h3>' . esc_html($cfg['title']) . '</h3><button type="button" class="bj-reset button-link">↺ ডিফল্টে ফেরান</button></div>';
    $h .= '<p class="bj-h">' . esc_html($cfg['hint']) . '</p>';
    $h .= '<div class="bj-rep" data-type="' . esc_attr($k) . '" data-item="' . esc_attr($cfg['item']) . '" data-cols="' . esc_attr(wp_json_encode($cfg['cols'], JSON_UNESCAPED_UNICODE)) . '" data-rows="' . esc_attr(wp_json_encode($rows, JSON_UNESCAPED_UNICODE)) . '" data-def-rows="' . esc_attr(wp_json_encode($defrows, JSON_UNESCAPED_UNICODE)) . '">';
    $h .= '<div class="bj-rows"></div>';
    $h .= '<button type="button" class="button button-secondary bj-add">+ নতুন ' . esc_html($cfg['item']) . ' যোগ করুন</button>';
    /* JS না চললেও আগের ডেটা অক্ষত থাকে */
    $h .= '<textarea class="bj-ser" name="bijf_o[' . esc_attr($k) . ']" hidden>' . esc_textarea($o[$k]) . '</textarea>';
    if ($k === 'products') {
        for ($i = 1; $i <= 8; $i++) {
            $h .= '<input type="hidden" class="bj-imgslot" data-i="' . $i . '" name="bijf_o[img' . $i . ']" value="' . esc_attr($o['img' . $i]) . '">';
        }
    }
    return $h . '</div></div>';
}

/* সেকশন → কার্ড (জেনেরিক) */
function bijf_ui_card($title, $inner, $opts = [])
{
    $wiz = $opts['wiz'] ?? '';
    $h = '<div class="bj-card"' . (!empty($opts['reset']) ? ' data-reset="1"' : '') . ($wiz !== '' ? ' data-wiz="' . esc_attr($wiz) . '"' : '') . (!empty($opts['id']) ? ' id="' . esc_attr($opts['id']) . '"' : '') . '><div class="bj-ch"><h3>' . esc_html($title) . '</h3>' . ($opts['badge'] ?? '') . (!empty($opts['reset']) ? '<button type="button" class="bj-reset button-link">↺ ডিফল্টে ফেরান</button>' : '') . '</div>';
    if (!empty($opts['intro'])) {
        $h .= '<p class="bj-h">' . wp_kses_post($opts['intro']) . '</p>';
    }
    return $h . $inner . '</div>';
}

function bijf_ui_fields_html($keys, $F, $o)
{
    $adv = bijf_ui_advanced_keys();
    $main = '';
    $more = '';
    foreach ($keys as $k) {
        if (!isset($F[$k]) || !is_array($F[$k])) {
            continue;
        }
        $x = bijf_ui_field($k, $F[$k], $o);
        if (in_array($k, $adv, true)) {
            $more .= $x;
        } else {
            $main .= $x;
        }
    }
    if ($more !== '') {
        $main .= '<details class="bj-adv"><summary>⚙️ উন্নত অপশন</summary>' . $more . '</details>';
    }
    return $main;
}

/* ====================== গ্রুপ / সেকশন ====================== */

function bijf_ui_sections()
{
    $S = [];
    $cur = null;
    foreach (bijf_fields() as $k => $f) {
        if (!is_array($f)) {
            $cur = $k;
            $S[$cur] = ['title' => $f, 'keys' => []];
            continue;
        }
        $S[$cur]['keys'][] = $k;
    }
    return $S;
}

/* ---- ডিজাইন ট্যাব ---- */
function bijf_ui_design($S, $F, $o)
{
    $h = '';
    $themes = '<div class="bj-themes" role="radiogroup" aria-label="রেডিমেড থিম">';
    foreach (bijf_ui_themes() as $i => $t) {
        $themes .= '<button type="button" class="bj-theme" data-i="' . $i . '" title="' . esc_attr($t['n']) . '"><span style="background:' . esc_attr($t['cm']) . '"></span><span style="background:' . esc_attr($t['ca']) . '"></span><span style="background:' . esc_attr($t['cc']) . '"></span><span style="background:' . esc_attr($t['cb']) . '"></span><b>' . esc_html($t['n']) . '</b></button>';
    }
    $themes .= '</div>';
    $prev = '<div class="bj-prev" id="bj-prev"><div class="pv-hero"><small>প্রিভিউ</small><b>' . esc_html($o['title']) . '</b><span class="pv-btn">' . esc_html($o['cta']) . '</span></div><div class="pv-body"><div class="pv-card">কার্ড</div><div class="pv-card">কার্ড</div><div class="pv-card">কার্ড</div></div></div>';
    $h .= bijf_ui_card('রেডিমেড থিম বাছুন', $themes . $prev, ['intro' => 'এক ক্লিকে সব রঙ বদলে যাবে। পরে নিচে নিজের মতো বদলাতে পারবেন।']);
    $h .= bijf_ui_card('রঙ (নিজের মতো)', bijf_ui_fields_html($S['h2']['keys'], $F, $o), ['reset' => 1]);
    $sp = '<div class="bj-presets" data-for="spacing"><span>জায়গার পরিমাণ:</span>';
    foreach (bijf_ui_spacing() as $i => $s) {
        $sp .= '<button type="button" class="button bj-sp" data-i="' . $i . '">' . esc_html($s['n']) . '</button>';
    }
    $sp .= '</div>';
    $h .= bijf_ui_card('ফাঁক ও সাইজ', $sp . bijf_ui_fields_html($S['h3']['keys'], $F, $o), ['reset' => 1]);
    $imgs = array_values(array_filter($S['h6']['keys'], function ($k) {
        return !preg_match('/^img\d$/', $k);
    }));
    $h .= bijf_ui_card('লোগো ও হিরো ছবি', bijf_ui_fields_html($imgs, $F, $o), ['reset' => 1, 'intro' => 'বীজের ছবি বদলাতে "পণ্য ও লেখা" ট্যাবে বীজের কার্ডে ছবি বাছুন।']);
    return $h;
}
function bijf_ui_themes()
{
    return [
        ['n' => 'সবুজ', 'cm' => '#0e3b25', 'ca' => '#c9972b', 'cc' => '#c8321f', 'cb' => '#fbf8ef', 'ct' => '#1c2a22'],
        ['n' => 'মেরুন', 'cm' => '#7a1020', 'ca' => '#e0a526', 'cc' => '#d9381e', 'cb' => '#fff8f3', 'ct' => '#2a1a1a'],
        ['n' => 'নীল', 'cm' => '#123a6b', 'ca' => '#f0b429', 'cc' => '#e8590c', 'cb' => '#f5f9ff', 'ct' => '#14202e'],
        ['n' => 'কমলা', 'cm' => '#a14a00', 'ca' => '#2e7d32', 'cc' => '#d32f2f', 'cb' => '#fff9f0', 'ct' => '#2b2118'],
        ['n' => 'বেগুনি', 'cm' => '#4a1f6e', 'ca' => '#f2b632', 'cc' => '#d6336c', 'cb' => '#faf6ff', 'ct' => '#241830'],
        ['n' => 'কালো-সোনালি', 'cm' => '#16181d', 'ca' => '#d4a537', 'cc' => '#c8321f', 'cb' => '#f7f5f0', 'ct' => '#1a1a1a'],
    ];
}
function bijf_ui_spacing()
{
    return [['n' => 'কমপ্যাক্ট', 'pad' => 40, 'hpad' => 48, 'gap' => 14], ['n' => 'স্বাভাবিক', 'pad' => 64, 'hpad' => 72, 'gap' => 22], ['n' => 'খোলামেলা', 'pad' => 88, 'hpad' => 100, 'gap' => 30]];
}

/* ---- ট্র্যাকিং ট্যাব ---- */
function bijf_ui_badge($cls, $txt, $id = '')
{
    return '<span class="bj-badge ' . esc_attr($cls) . '"' . ($id !== '' ? ' id="' . esc_attr($id) . '"' : '') . '>' . esc_html($txt) . '</span>';
}
function bijf_ui_tracking($F, $o)
{
    $h = '';
    $h .= bijf_ui_card('মূল সুইচ', bijf_ui_fields_html(['trk_on', 'sst_on', 'sst_all', 'eng_on', 'trk_adm'], $F, $o), ['intro' => 'টেস্টের সময় "অ্যাডমিনের ভিজিট বাদ" বন্ধ রাখুন, নইলে আপনার নিজের ভিজিট ট্র্যাক হবে না।']);

    $h .= bijf_ui_card('⚡ গতি (মোবাইল স্পিড)', bijf_ui_fields_html(['late_js', 'late_s', 'jq_defer'], $F, $o), ['intro' => 'Pixel/GTM/GA4 স্ক্রিপ্ট প্রথম স্ক্রল/টাচ/ক্লিকে নামে; কেউ কিছু না করলে নির্ধারিত সেকেন্ড পরে। সার্ভার-সাইড (Conversion API) ইভেন্ট সাথে সাথেই যায়, তাই সময় বাড়ালে ইভেন্ট হারায় না — তবে ব্রাউজার Pixel ওই সময় পর্যন্ত নামে না।']);

    $fbState = $o['fb_px'] !== '' && $o['fb_tok'] !== '' ? ['ok', '✅ সংযুক্ত'] : ($o['fb_px'] !== '' ? ['warn', '⚠️ শুধু Pixel (সার্ভার ইভেন্ট বন্ধ)'] : ['off', 'সেট করা নেই']);
    $fb = bijf_ui_fields_html(['fb_px', 'fb_tok', 'fb_test'], $F, $o);
    $fb .= '<div class="bj-test"><button type="button" class="button" data-test="fb">🔌 কানেকশন টেস্ট</button> <button type="button" class="button" data-test="fbsend">📨 টেস্ট ইভেন্ট পাঠান</button><span class="bj-testmsg" aria-live="polite"></span></div>';
    $fb .= '<details class="bj-guide"><summary>কীভাবে সেট করবেন? (৩ ধাপ)</summary><ol><li>Facebook Events Manager খুলে আপনার <b>Pixel</b> বাছুন → উপরে Pixel ID কপি করুন।</li><li><b>Settings</b> → <b>Conversions API</b> → <b>Generate access token</b> চাপুন, টোকেন এখানে বসান।</li><li>টেস্টের জন্য <b>Test Events</b> ট্যাব খুলে "Test code" (যেমন TEST12345) বসান → "টেস্ট ইভেন্ট পাঠান" চাপুন। লাইভে যাওয়ার আগে কোডটি মুছে দিন।</li></ol></details>';
    $h .= bijf_ui_card('Facebook / Meta', $fb, ['id' => 'card-fb', 'wiz' => '3', 'badge' => bijf_ui_badge($fbState[0], $fbState[1], 'bj-b-fb')]);

    $ttState = $o['tt_px'] !== '' ? ['ok', '✅ চালু'] : ['off', 'সেট করা নেই'];
    $h .= bijf_ui_card('TikTok', bijf_ui_fields_html(['tt_px'], $F, $o), ['badge' => bijf_ui_badge($ttState[0], $ttState[1], 'bj-b-tt')]);

    $gaState = $o['ga4'] !== '' && $o['ga_sec'] !== '' ? ['ok', '✅ সংযুক্ত'] : ($o['ga4'] !== '' ? ['warn', '⚠️ শুধু ব্রাউজার ট্র্যাকিং'] : ['off', 'সেট করা নেই']);
    $ga = bijf_ui_fields_html(['ga4', 'ga_sec'], $F, $o) . '<div class="bj-test"><button type="button" class="button" data-test="ga">🔌 কানেকশন টেস্ট</button><span class="bj-testmsg" aria-live="polite"></span></div>';
    $h .= bijf_ui_card('Google Analytics 4', $ga, ['badge' => bijf_ui_badge($gaState[0], $gaState[1], 'bj-b-ga')]);

    $h .= bijf_ui_card('GTM ও ওয়েবহুক (ঐচ্ছিক)', bijf_ui_fields_html(['gtm_id', 'hook_url'], $F, $o));
    $h .= bijf_ui_card('ক্যানসেল / রিটার্ন সিগন্যাল', bijf_ui_fields_html(['ret_on', 'ret_st'], $F, $o), ['intro' => 'অর্ডার ক্যানসেল, রিটার্ন বা ডেলিভারি হলে Facebook-কে জানানো হয় — এতে বিজ্ঞাপন আরও ভালো গ্রাহক খুঁজে পায়।']);
    $h .= '<p class="bj-h">📜 কোন ইভেন্ট গেল/গেল না: <a href="' . esc_url(admin_url('admin.php?page=bijf-log')) . '">ট্র্যাকিং লগ দেখুন</a></p>';
    return $h;
}

/* ---- ড্যাশবোর্ড ---- */
function bijf_ui_dashboard($chk, $ord_url, $pid)
{
    global $wpdb;
    $today = bijf_date('Y-m-d');
    $e = [];
    foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT ev,n FROM {$wpdb->prefix}bijf_ev WHERE d = %s", $today)) as $x) {
        $e[$x->ev] = (int) $x->n;
    }
    $visit = $e['visit'] ?? 0;
    $orders = $e['order'] ?? 0;
    $rev = ($e['rev'] ?? 0) + ($e['up_rev'] ?? 0) + ($e['dn_rev'] ?? 0);
    $leads = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}bijf_leads WHERE status = 'open'");
    $since = time() - DAY_IN_SECONDS;
    $lg = ['SENT' => 0, 'WARN' => 0, 'FAILED' => 0];
    foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT res, COUNT(*) AS n FROM {$wpdb->prefix}bijf_log WHERE t >= %d AND ch = 'Facebook CAPI' GROUP BY res", $since)) as $x) {
        if (isset($lg[$x->res])) {
            $lg[$x->res] = (int) $x->n;
        }
    }
    $nn = function ($v) {
        return bijf_bn(number_format((float) $v));
    };
    $h = '<div class="bj-cards">';
    $h .= '<div><b>' . esc_html($nn($visit)) . '</b><span>আজকের ভিজিটর</span></div>';
    $h .= '<div><b>' . esc_html($nn($orders)) . '</b><span>আজকের অর্ডার</span></div>';
    $h .= '<div><b>৳ ' . esc_html($nn($rev)) . '</b><span>আজকের বিক্রি</span></div>';
    $h .= '<div><b>' . esc_html($visit > 0 ? bijf_bn(round($orders * 100 / $visit, 1)) . '%' : '—') . '</b><span>কনভার্শন</span></div>';
    $h .= '<div><b>' . esc_html($nn($leads)) . '</b><span>অসম্পূর্ণ অর্ডার (কল করুন)</span></div></div>';
    $h .= '<div class="bj-card"><div class="bj-ch"><h3>📈 Facebook ইভেন্ট — শেষ ২৪ ঘণ্টা</h3></div><p class="bj-dstat"><span class="ok">✅ সফল ' . esc_html($nn($lg['SENT'])) . '</span><span class="warn">⚠️ সতর্কতা ' . esc_html($nn($lg['WARN'])) . '</span><span class="no">❌ ব্যর্থ ' . esc_html($nn($lg['FAILED'])) . '</span></p>';
    $h .= '<p class="bj-h">🕒 এখন (BDT): ' . esc_html(bijf_date('d/m/Y, h:i A')) . ' — <a href="' . esc_url(admin_url('admin.php?page=bijf-log')) . '">লগ দেখুন</a></p></div>';
    $h .= '<div class="bj-card"><div class="bj-ch"><h3>✔️ সব ঠিক আছে কিনা</h3></div><div class="bj-st">';
    foreach ($chk as $c) {
        $h .= '<span class="' . ($c[0] ? 'ok' : 'no') . '">' . ($c[0] ? '✓ ' . esc_html($c[1]) : '✗ ' . esc_html($c[2])) . '</span>';
    }
    $h .= '</div></div>';
    $h .= '<div class="bj-quick"><a class="button button-primary" href="' . esc_url($ord_url) . '">🧾 অর্ডার দেখুন</a><a class="button" href="' . esc_url(admin_url('admin.php?page=bijf-leads')) . '">📞 অসম্পূর্ণ অর্ডার</a><a class="button" href="' . esc_url(admin_url('admin.php?page=bijf-stats')) . '">📊 অ্যানালিটিক্স</a><a class="button" href="' . esc_url(admin_url('admin.php?page=bijf-health')) . '">✅ সব ঠিক আছে?</a>' . ($pid ? '<a class="button" href="' . esc_url(get_edit_post_link($pid)) . '">💰 প্রোডাক্ট ও দাম</a>' : '') . '</div>';
    return $h;
}

/* ====================== মূল প্রোডাক্ট বাছাই (ল্যান্ডিং পেজের প্রোডাক্ট) ====================== */
function bijf_ui_main_product_card()
{
    if (!function_exists('wc_get_products')) {
        return '';
    }
    $cur = (int) get_option('bijf_pid');
    $ps = wc_get_products(['limit' => 500, 'status' => 'publish', 'type' => 'simple', 'orderby' => 'title', 'order' => 'ASC']);
    $list = [];
    $found = false;
    foreach ($ps as $p) {
        $pr = $p->get_price() !== '' ? ' — ৳' . bijf_bn(number_format((float) $p->get_price())) : '';
        $list[] = [$p->get_id(), $p->get_name() . $pr . ' (#' . $p->get_id() . ')'];
        if ($p->get_id() === $cur) {
            $found = true;
        }
    }
    if ($cur && !$found) {
        $cp = wc_get_product($cur);
        array_unshift($list, [$cur, ($cp ? $cp->get_name() : 'প্রোডাক্ট') . ' (#' . $cur . ') — এখন বাছা আছে']);
    }
    $h = '<input type="search" id="bj-mp-q" placeholder="🔍 প্রোডাক্টের নাম বা ID লিখে খুঁজুন" style="display:block;width:100%;margin:0 0 8px" autocomplete="off">';
    $h .= '<select name="bijf_main_pid" id="bj-mp" class="bj-in" style="width:100%"></select>';
    $h .= '<p class="bj-h" style="margin-top:8px">দাম, নাম ও স্টক এই প্রোডাক্ট থেকেই আসবে এবং অর্ডার এই প্রোডাক্টেই তৈরি হবে। শুধু সিম্পল প্রোডাক্ট দেখাচ্ছে। নতুন প্রোডাক্ট লাগলে আগে WooCommerce → Products-এ বানান, তারপর এখানে বাছুন। সেভ করলে কার্যকর হবে।</p>';
    $h .= '<script>(function(){var A=' . wp_json_encode($list, JSON_UNESCAPED_UNICODE) . ',C=' . $cur . ',s=document.getElementById("bj-mp"),q=document.getElementById("bj-mp-q");if(!s||!q)return;var M={"০":"0","১":"1","২":"2","৩":"3","৪":"4","৫":"5","৬":"6","৭":"7","৮":"8","৯":"9"},N=function(t){return String(t).replace(/[০-৯]/g,function(c){return M[c]}).toLowerCase().trim()};function f(v){var k=s.value||String(C),n=0;v=N(v);s.innerHTML="";A.forEach(function(a){var on=String(a[0])===k;if(!on&&v&&N(a[1]).indexOf(v)<0)return;if(!on&&++n>150)return;var o=document.createElement("option");o.value=a[0];o.textContent=a[1];o.selected=on;s.appendChild(o)})}q.addEventListener("input",function(e){e.stopPropagation();f(q.value)});q.addEventListener("keydown",function(e){if(e.key==="Enter")e.preventDefault()});f("")})();</script>';
    return bijf_ui_card('🛒 কোন প্রোডাক্টের ল্যান্ডিং পেজ?', $h, ['wiz' => '2', 'intro' => 'ল্যান্ডিং পেজে যে প্রোডাক্টটি বিক্রি হবে সেটি এখানে সার্চ করে বাছুন।']);
}

/* ====================== মূল পেজ ====================== */

function bijf_ui_render()
{
    $o = bijf_opt();
    $F = bijf_fields();
    $S = bijf_ui_sections();
    $pid = (int) get_option('bijf_pid');
    $pg = get_option('bijf_pg', []);
    $ord = class_exists('Automattic\WooCommerce\Utilities\OrderUtil') && Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ? 'admin.php?page=wc-orders' : 'edit.php?post_type=shop_order';
    $pub = function ($k) use ($pg) {
        return !empty($pg[$k]) && get_post_status($pg[$k]) === 'publish';
    };
    $chk = [[class_exists('WooCommerce'), 'WooCommerce চালু', 'WooCommerce ইনস্টল ও Activate করুন'], [$pid && get_post($pid), 'কম্বো প্রোডাক্ট আছে', 'প্রোডাক্ট পাওয়া যায়নি'], [$pub('land'), 'ফানেল পেজ চালু', 'ফানেল পেজ নেই'], [$pub('thx'), 'ধন্যবাদ পেজ চালু', 'ধন্যবাদ পেজ নেই'], [empty($o['mail']) || function_exists('mail'), empty($o['mail']) ? 'ইমেইল নোটিফিকেশন বন্ধ (অর্ডার WooCommerce-এ দেখুন)' : 'ইমেইল চালু', 'ইমেইল চালু আছে কিন্তু হোস্টে mail() বন্ধ — SMTP প্লাগইন দিন অথবা ইমেইল বন্ধ করুন']];
    $first = !get_option('bijf_wiz') && (isset($_GET['wiz']) || $o['phone'] === '01XXXXXXXXX' || $o['shop'] === 'আপনার দোকানের নাম');
    if (isset($_GET['wiz'])) {
        $first = true;
    }

    /* ---- ট্যাবের কনটেন্ট ---- */
    $tabs = [];
    $tabs['dash'] = ['📊 ড্যাশবোর্ড', bijf_ui_dashboard($chk, admin_url($ord), $pid)];

    $g = bijf_ui_card('দোকানের তথ্য', bijf_ui_fields_html(['shop', 'phone', 'wa'], $F, $o), ['wiz' => '1', 'reset' => 0, 'intro' => 'এগুলো ল্যান্ডিং পেজ, ফুটার ও WhatsApp বাটনে দেখাবে।']);
    $g .= bijf_ui_card('ডেলিভারি চার্জ', bijf_ui_fields_html(['d_in', 'd_out'], $F, $o), ['wiz' => '1', 'intro' => 'দাম বদলাতে চাইলে WooCommerce প্রোডাক্ট এডিট করুন।']);
    $g .= bijf_ui_card('হোম পেজ ও ইমেইল', bijf_ui_fields_html(['home_on', 'mail'], $F, $o));
    $g .= bijf_ui_card('অসম্পূর্ণ অর্ডার', bijf_ui_fields_html($S['hl']['keys'], $F, $o));
    $tabs['general'] = ['⚙️ সাধারণ', $g];

    $c = bijf_ui_main_product_card();
    $c .= bijf_ui_card('হিরো (পেজের উপরের অংশ)', bijf_ui_fields_html(['nbd_on', 'title', 'lead', 'cta', 'pill', 'offer_on', 'offer'], $F, $o), ['wiz' => '2', 'reset' => 1]);
    $c .= bijf_ui_card('🎬 ভিডিও — YouTube লিংক বসান', bijf_ui_fields_html(['vid_url', 'vid_title'], $F, $o), ['intro' => 'প্যাকেজে কী কী আছে তার ভিডিওর YouTube লিংক এখানে বসান। পেজ লোড হওয়ার পরে ভিডিও লোড হবে।']);
    $c .= bijf_ui_repeater('products', $F['products'], $o, '2');
    $c .= bijf_ui_repeater('combo_list', $F['combo_list'], $o);
    $c .= bijf_ui_repeater('strip', $F['strip'], $o);
    $c .= bijf_ui_repeater('ben', $F['ben'], $o);
    $c .= bijf_ui_repeater('faq', $F['faq'], $o);
    $c .= bijf_ui_card('সেকশনের শিরোনাম ও অন্যান্য লেখা', bijf_ui_fields_html(['sec1', 'sec1s', 'sec2', 'sec3', 'osub', 'sbtn', 'foot'], $F, $o), ['reset' => 1]);
    $tabs['content'] = ['📝 পণ্য ও লেখা', $c];

    $tabs['design'] = ['🎨 ডিজাইন', bijf_ui_design($S, $F, $o)];

    $k = bijf_ui_card('চেকআউট ও ধন্যবাদ পেজ', bijf_ui_fields_html($S['h5']['keys'], $F, $o), ['reset' => 1]);
    $k .= bijf_ui_repeater('thxs', $F['thxs'], $o);
    $k .= bijf_ui_repeater('packs', $F['packs'], $o);
    $k .= bijf_ui_repeater('xprods', $F['xprods'], $o);
    $k .= bijf_ui_card('এক্সট্রা প্রোডাক্ট সেকশনের শিরোনাম', bijf_ui_fields_html(['xtitle'], $F, $o));
    $k .= bijf_ui_card('একাধিক প্রোডাক্ট মোড (চেকবক্স, ছাড় ও ডেলিভারি)', bijf_ui_fields_html($S['hm']['keys'], $F, $o), ['intro' => 'চালু করলে চেকআউটে প্যাক/প্রধান প্রোডাক্ট ও এক্সট্রা প্রোডাক্ট — সবই চেকবক্সসহ একটি তালিকায় আসবে। প্রোডাক্ট যোগ করতে ওপরের "প্যাক অপশন" ও "এক্সট্রা প্রোডাক্ট" তালিকা ব্যবহার করুন (প্যাক না থাকলে প্রধান প্রোডাক্টটি ১টি আইটেম হয়ে আসবে)।']);
    $k .= bijf_ui_card('ডেলিভারি চার্জের নিয়ম', bijf_ui_fields_html(array_merge($S['hs']['keys'], $S['hg']['keys']), $F, $o));
    $k .= bijf_ui_card('অর্ডার বাম্প (টিক দিলেই এক্সট্রা অফার)', bijf_ui_fields_html($S['hb']['keys'], $F, $o));
    $k .= bijf_ui_card('আপসেল (অর্ডারের পর ১ম অফার)', bijf_ui_fields_html($S['hu']['keys'], $F, $o));
    $k .= bijf_ui_card('ডাউনসেল (আপসেলে "না" বললে ২য় অফার)', bijf_ui_fields_html($S['hd']['keys'], $F, $o));
    $k .= bijf_ui_card('কুপন', bijf_ui_fields_html($S['hc']['keys'], $F, $o));
    $tabs['checkout'] = ['🛒 চেকআউট ও অফার', $k];

    $tabs['tracking'] = ['📈 ট্র্যাকিং', bijf_ui_tracking($F, $o)];

    $a = bijf_ui_card('Telegram অ্যালার্ট', bijf_ui_fields_html(['tg_on', 'tg_token', 'tg_chat'], $F, $o), ['intro' => 'নতুন অর্ডার এলেই আপনার Telegram-এ মেসেজ যাবে।']);
    $a .= bijf_ui_card('WhatsApp অ্যালার্ট (CallMeBot)', bijf_ui_fields_html(['wa_on', 'wa_phone', 'wa_key'], $F, $o));
    $a .= bijf_ui_card('আপসেল / ডাউনসেল অ্যালার্ট', bijf_ui_fields_html(['al_up'], $F, $o));
    $a .= '<p class="bj-h">💡 সেভ করার পর <a href="' . esc_url(admin_url('admin.php?page=bijf-health')) . '">"সব ঠিক আছে?"</a> পেজ থেকে টেস্ট মেসেজ পাঠাতে পারবেন।</p>';
    $tabs['alerts'] = ['🔔 অ্যালার্ট', $a];

    $tabs['adv'] = ['🧪 A/B টেস্ট', bijf_ui_card('A/B স্প্লিট টেস্ট (ল্যান্ডিং পেজ)', bijf_ui_fields_html($S['hx']['keys'], $F, $o), ['intro' => 'অর্ধেক ভিজিটরকে B ভার্সনের লেখা দেখানো হবে। ফলাফল অ্যানালিটিক্সে দেখুন। যে ফিল্ড ফাঁকা, সেটা A-এর মতোই থাকবে।'])];

    /* ---- আউটপুট ---- */
    $err = get_option('bijf_err');
    $saved = isset($_GET['settings-updated']);
    echo '<div class="wrap bja' . ($first ? ' bj-wiz' : '') . '" id="bja" data-wiz="' . ($first ? '1' : '0') . '">';
    echo '<div class="bj-hero"><div><h1>🌱 বীজ ফানেল <small>v' . esc_html(BIJF_VERSION) . '</small></h1><p>ডিজাইন, লেখা, ছবি ও অর্ডার — সব এক জায়গা থেকে</p></div><div class="bj-links">';
    echo '<a class="p" href="' . esc_url(admin_url($ord)) . '">অর্ডার দেখুন</a>';
    echo '<a target="_blank" href="' . esc_url(bijf_pg('land')) . '">পেজ দেখুন ↗</a>';
    echo '<a href="' . esc_url(add_query_arg('wiz', 1, admin_url('admin.php?page=bijf'))) . '">🧭 সেটআপ গাইড</a></div></div>';
    if ($err) {
        echo '<div class="notice notice-warning inline"><p><b>সর্বশেষ সতর্কতা:</b> ' . esc_html($err) . '</p></div>';
    }
    if ($saved) {
        echo '<div class="bj-toast" role="status">✅ সেটিংস সেভ হয়েছে</div>';
    }

    /* উইজার্ড বার */
    echo '<div class="bj-wizbar" id="bj-wizbar"><div class="bj-steps"><span data-s="1"><i>১</i>দোকান</span><span data-s="2"><i>২</i>পণ্য</span><span data-s="3"><i>৩</i>ট্র্যাকিং</span><span data-s="4"><i>৪</i>টেস্ট ও লাইভ</span></div>';
    echo '<p class="bj-wizmsg" id="bj-wizmsg"></p><div class="bj-wizbtn"><button type="button" class="button" id="bj-wprev">← আগে</button> <button type="button" class="button button-primary" id="bj-wnext">পরের ধাপ →</button> <a href="#" id="bj-wskip" class="bj-skip">সব সেটিংস একসাথে দেখুন</a></div></div>';

    echo '<form method="post" action="options.php" id="bj-form">';
    settings_fields('bijf_g');
    echo '<input type="hidden" name="bijf_wiz_done" id="bj-wizdone" value="0">';
    echo '<nav class="bj-tabs" role="tablist">';
    foreach ($tabs as $key => $t) {
        echo '<button type="button" role="tab" data-tab="' . esc_attr($key) . '">' . esc_html($t[0]) . '</button>';
    }
    echo '</nav>';
    foreach ($tabs as $key => $t) {
        echo '<div class="bj-pane" role="tabpanel" data-pane="' . esc_attr($key) . '">' . $t[1] . '</div>';
    }
    /* উইজার্ডের শেষ ধাপ */
    echo '<div class="bj-card bj-final" id="bj-final"><div class="bj-ch"><h3>🚀 টেস্ট করে লাইভ করুন</h3></div><ol class="bj-fin"><li><b>সেভ করুন</b> — নিচের "সেভ করে শেষ করুন" বাটনে চাপুন।</li><li><a target="_blank" href="' . esc_url(bijf_pg('land')) . '">ফানেল পেজটি</a> খুলে মোবাইলে দেখুন, একটা টেস্ট অর্ডার দিন।</li><li><a target="_blank" href="' . esc_url(admin_url('admin.php?page=bijf-log')) . '">ট্র্যাকিং লগ</a> খুলে দেখুন Purchase "✅ সফল" এসেছে কিনা।</li><li>Events Manager-এর Test Events-এও দেখুন (Test code দিয়ে থাকলে)।</li><li><b>লাইভে যাওয়ার আগে</b> Test Event Code ফাঁকা করে সেভ করুন।</li></ol></div>';
    echo '<div class="bj-save"><span class="bj-dirty" id="bj-dirty">সব সেভ করা আছে</span>';
    submit_button('সেভ করুন', 'primary large', 'submit', false, ['id' => 'bj-submit']);
    echo '</div></form></div>';
}

/* ====================== AJAX: কানেকশন টেস্ট ====================== */

add_action('wp_ajax_bijf_ui_test', function () {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['msg' => 'অনুমতি নেই']);
    }
    check_ajax_referer('bijf_ui', 'nonce');
    $what = sanitize_key($_POST['what'] ?? '');
    $px = preg_replace('/\D/', '', bijf_en(wp_unslash($_POST['px'] ?? '')));
    $tok = trim(sanitize_text_field(wp_unslash($_POST['tok'] ?? '')));
    $test = preg_replace('/[^A-Za-z0-9]/', '', (string) wp_unslash($_POST['test'] ?? ''));

    if ($what === 'fb' || $what === 'fbsend') {
        if ($px === '' || $tok === '') {
            wp_send_json_error(['msg' => 'আগে Pixel ID ও Access Token দিন।']);
        }
        $r = wp_remote_get('https://graph.facebook.com/' . BIJF_FBV . '/' . $px . '?fields=name', ['timeout' => 10, 'headers' => ['Authorization' => 'Bearer ' . $tok]]);
        if (is_wp_error($r)) {
            wp_send_json_error(['msg' => 'Facebook-এ পৌঁছানো যায়নি: ' . $r->get_error_message()]);
        }
        $code = wp_remote_retrieve_response_code($r);
        $body = wp_remote_retrieve_body($r);
        $j = json_decode($body, true);
        if ($code !== 200 || empty($j['id'])) {
            $hint = bijf_fb_hint($code, $body);
            wp_send_json_error(['msg' => '❌ ' . ($hint !== '' ? $hint : 'Pixel ID বা টোকেন ঠিক নয়।')]);
        }
        $name = (string) ($j['name'] ?? $px);
        if ($what === 'fb') {
            wp_send_json_success(['msg' => '✅ সংযুক্ত — Pixel/Dataset: ' . $name]);
        }
        if ($test === '') {
            wp_send_json_error(['msg' => 'টেস্ট ইভেন্ট পাঠাতে আগে Test Event Code দিন (Events Manager → Test Events)। কোড ছাড়া পাঠালে ইভেন্ট লাইভ ডেটায় ঢুকে যাবে।']);
        }
        $ev = ['event_name' => 'PageView', 'event_time' => time(), 'event_id' => 'bijf_test_' . time(), 'event_source_url' => home_url('/'), 'action_source' => 'website', 'user_data' => ['client_user_agent' => 'BijFunnel-Test', 'client_ip_address' => bijf_cip()]];
        $t = ['fb' => $px, 'tok' => $tok, 'test' => $test, 'on' => true];
        $ok = bijf_cpost($t, $ev, 3);
        $last = $GLOBALS['wpdb']->get_row("SELECT res FROM {$GLOBALS['wpdb']->prefix}bijf_log ORDER BY id DESC LIMIT 1");
        if ($ok && $last && $last->res === 'WARN') {
            wp_send_json_success(['msg' => '⚠️ Facebook ইভেন্ট নিয়েছে, কিন্তু Test code "' . $test . '" Test Events ট্যাবের বর্তমান কোডের সাথে মেলেনি। ট্যাব থেকে নতুন কোড কপি করুন।']);
        }
        wp_send_json_success(['msg' => $ok ? '✅ টেস্ট ইভেন্ট (PageView) গেছে — এখন Events Manager → Test Events ট্যাবে দেখুন।' : '❌ ইভেন্ট যায়নি — ট্র্যাকিং লগে কারণ দেখুন।']);
    }
    if ($what === 'ga') {
        $ga = preg_replace('/[^A-Za-z0-9-]/', '', (string) wp_unslash($_POST['ga'] ?? ''));
        $sec = trim(sanitize_text_field(wp_unslash($_POST['gsec'] ?? '')));
        if ($ga === '' || $sec === '') {
            wp_send_json_error(['msg' => 'Measurement ID ও API Secret দুটোই দিন।']);
        }
        $r = wp_remote_post('https://www.google-analytics.com/debug/mp/collect?measurement_id=' . rawurlencode($ga) . '&api_secret=' . rawurlencode($sec), ['timeout' => 10, 'headers' => ['Content-Type' => 'application/json'], 'body' => wp_json_encode(['client_id' => '555.555', 'events' => [['name' => 'bijf_test', 'params' => ['v' => 1]]]])]);
        if (is_wp_error($r)) {
            wp_send_json_error(['msg' => 'Google-এ পৌঁছানো যায়নি: ' . $r->get_error_message()]);
        }
        $j = json_decode(wp_remote_retrieve_body($r), true);
        $vm = is_array($j) ? ($j['validationMessages'] ?? []) : [];
        if ($vm) {
            wp_send_json_error(['msg' => '❌ ' . (string) ($vm[0]['description'] ?? 'যাচাই ব্যর্থ')]);
        }
        wp_send_json_success(['msg' => '✅ ঠিক আছে — GA4 ফরম্যাট গ্রহণ করেছে। (API Secret ভুল হলেও GA4 কখনো কখনো ধরে না; Realtime রিপোর্টে দেখে নিন।)']);
    }
    wp_send_json_error(['msg' => 'অজানা টেস্ট']);
});

/* উইজার্ড "স্কিপ" */
add_action('wp_ajax_bijf_ui_wiz', function () {
    if (!current_user_can('manage_options')) {
        wp_send_json_error();
    }
    check_ajax_referer('bijf_ui', 'nonce');
    update_option('bijf_wiz', 1, false);
    wp_send_json_success();
});
