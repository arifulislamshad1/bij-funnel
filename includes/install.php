<?php
/**
 * বীজ ফানেল — ডেটাবেস টেবিল ও ভার্সন মাইগ্রেশন
 */
if (!defined('ABSPATH')) {
    exit;
}

/* ---------- মাইগ্রেশন: একটাই পেজ ---------- */
add_action('admin_init', function () {
    if ((int) get_option('bijf_v') >= 3 || !get_option('bijf_ready')) {
        return;
    }
    $pg = get_option('bijf_pg', []);
    if (!empty($pg['land'])) {
        wp_update_post(['ID' => $pg['land'], 'post_content' => '[bijf_page]']);
    }
    foreach (['chk', 'thx'] as $k) {
        if (!empty($pg[$k])) {
            wp_trash_post($pg[$k]);
        }
    }
    update_option('bijf_v', 3);
}, 20);
/* ---------- ট্র্যাকিং: Facebook / TikTok / GA4 + Conversion API ---------- */
if (!defined('BIJF_FBV')) {
    define('BIJF_FBV', 'v23.0');
}
/* ---------- ভার্সন ৪: থ্যাংক-ইউ পেজ চালু ---------- */
add_action('admin_init', function () {
    if ((int) get_option('bijf_v') < 3 || (int) get_option('bijf_v') >= 4) {
        return;
    }
    $pg = get_option('bijf_pg', []);
    $t = (int) ($pg['thx'] ?? 0);
    if ($t && get_post_status($t) === 'trash') {
        wp_untrash_post($t);
    }
    if ($t && get_post_status($t)) {
        wp_update_post(['ID' => $t, 'post_status' => 'publish', 'post_content' => '[bijf_thanks]']);
    } else {
        $pg['thx'] = wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'ধন্যবাদ', 'post_content' => '[bijf_thanks]']);
    }
    update_option('bijf_pg', $pg);
    update_option('bijf_v', 4);
}, 30);
/* ---------- ভার্সন ৫: পুরোনো সতর্কতা মুছুন ---------- */
add_action('admin_init', function () {
    if ((int) get_option('bijf_v') !== 4) {
        return;
    }
    delete_option('bijf_err');
    update_option('bijf_v', 5);
}, 40);
/* ---------- ভার্সন ৪.৬: ডাটাবেস (অ্যানালিটিক্স + অসম্পূর্ণ অর্ডার) ---------- */
function bijf_db()
{
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $p = $wpdb->prefix;
    $c = $wpdb->get_charset_collate();
    dbDelta(["CREATE TABLE {$p}bijf_ev (\nd date NOT NULL,\nev varchar(20) NOT NULL,\nn bigint(20) unsigned NOT NULL DEFAULT 0,\nPRIMARY KEY  (d,ev)\n) {$c};", "CREATE TABLE {$p}bijf_leads (\nid bigint(20) unsigned NOT NULL AUTO_INCREMENT,\nphone varchar(15) NOT NULL,\nname varchar(100) NOT NULL DEFAULT '',\naddress text,\ncity varchar(80) NOT NULL DEFAULT '',\nqty tinyint(3) unsigned NOT NULL DEFAULT 1,\nzone varchar(3) NOT NULL DEFAULT 'in',\nstatus varchar(12) NOT NULL DEFAULT 'open',\norder_id bigint(20) unsigned NOT NULL DEFAULT 0,\npack smallint(6) NOT NULL DEFAULT -1,\nfbp varchar(80) NOT NULL DEFAULT '',\nfbc varchar(150) NOT NULL DEFAULT '',\nxid varchar(40) NOT NULL DEFAULT '',\nua varchar(300) NOT NULL DEFAULT '',\nip varchar(45) NOT NULL DEFAULT '',\nurl varchar(255) NOT NULL DEFAULT '',\npsent int(10) unsigned NOT NULL DEFAULT 0,\ncreated datetime NOT NULL,\nupdated datetime NOT NULL,\nPRIMARY KEY  (id),\nUNIQUE KEY phone (phone),\nKEY status (status)\n) {$c};", "CREATE TABLE {$p}bijf_log (\nid bigint(20) unsigned NOT NULL AUTO_INCREMENT,\nt int(10) unsigned NOT NULL,\nch varchar(40) NOT NULL DEFAULT '',\nev varchar(40) NOT NULL DEFAULT '',\neid varchar(80) NOT NULL DEFAULT '',\noid varchar(20) NOT NULL DEFAULT '',\nres varchar(10) NOT NULL DEFAULT '',\nhttp varchar(10) NOT NULL DEFAULT '',\nresp text,\npl text,\nnote text,\nPRIMARY KEY  (id),\nKEY res (res)\n) {$c};"]);
    update_option('bijf_dbv', BIJF_DBV);
}
register_activation_hook(BIJF_FILE, 'bijf_db');
add_action('init', function () {
    if (get_option('bijf_dbv') !== BIJF_DBV) {
        bijf_db();
    }
    bijf_migrate_v6();
    bijf_migrate_v65();
    bijf_migrate_v66();
    bijf_migrate_v64();
}, 1);
/* ---------- ভার্সন ৬: একবারের মাইগ্রেশন (BD সময় + লগ টেবিল) ---------- */
function bijf_migrate_v6()
{
    global $wpdb;
    if (get_option('bijf_v6_done')) {
        return;
    }
    update_option('bijf_v6_done', 1, false);
    /* ১) অসম্পূর্ণ অর্ডারের পুরোনো সময় ছিল সাইটের টাইমজোনে (প্রায়ই UTC) → BD সময়ে সরানো */
    $old = (int) wp_timezone()->getOffset(new DateTime('now'));
    $shift = bijf_tz()->getOffset(new DateTime('now')) - $old;
    if ($shift !== 0) {
        $wpdb->query($wpdb->prepare("UPDATE {$wpdb->prefix}bijf_leads SET created = DATE_ADD(created, INTERVAL %d SECOND), updated = DATE_ADD(updated, INTERVAL %d SECOND)", $shift, $shift));
    }
    /* ২) পুরোনো অপশন-লগ → নতুন টেবিলে */
    $l = get_option('bijf_log', []);
    if (is_array($l) && $l) {
        foreach (array_reverse($l) as $x) {
            $wpdb->insert($wpdb->prefix . 'bijf_log', ['t' => (int) ($x['t'] ?? time()), 'ch' => (string) ($x['ch'] ?? ''), 'ev' => (string) ($x['ev'] ?? ''), 'eid' => (string) ($x['eid'] ?? ''), 'oid' => (string) ($x['oid'] ?? ''), 'res' => (string) ($x['res'] ?? ''), 'http' => (string) ($x['http'] ?? ''), 'resp' => (string) ($x['resp'] ?? ''), 'pl' => (string) ($x['pl'] ?? ''), 'note' => (string) ($x['note'] ?? '')]);
        }
    }
    delete_option('bijf_log');
}
/* ---------- ভার্সন ৬.৬: ভাঙা (404) ছবির লিংক ঠিক করা ----------
 * সেভ করা সেটিংসের ছবির লিংক মিডিয়া লাইব্রেরি থেকে মুছে/বদলে গেলে:
 *  ১) একই নামের .webp/.jpg/.png থাকলে সেটাতে বদলায়  ২) না থাকলে ডিফল্ট ছবি (হিরো/বীজ) বা ফাঁকা (লোগো)
 * তালিকার (বীজ/কম্বো) ভাঙা ছবির লিংক ফাঁকা হয় (ফাঁকা = ক্রম অনুযায়ী বীজের ছবি)। কাজ শেষে একবার অ্যাডমিন নোটিশ দেখায়। */
function bijf_migrate_v66()
{
    if (get_option('bijf_v66_done') || !function_exists('bijf_img_resolve')) {
        return;
    }
    $cur = get_option('bijf_o', []);
    if (is_array($cur) && $cur) {
        $fix = [];
        foreach (bijf_fields() as $k => $f) {
            if (!is_array($f) || ($f[1] ?? '') !== 'i' || trim((string) ($cur[$k] ?? '')) === '') {
                continue;
            }
            $v = trim((string) $cur[$k]);
            $r = bijf_img_resolve($v);
            $new = $r ? $r['url'] : (string) $f[2];
            if ($new !== $v) {
                $cur[$k] = $new;
                $fix[] = [(string) $f[0], $v, $new];
            }
        }
        foreach (['products' => 'বীজের তালিকা', 'combo_list' => 'কম্বো তালিকা'] as $k => $lb) {
            if (empty($cur[$k]) || !is_string($cur[$k])) {
                continue;
            }
            $cur[$k] = preg_replace_callback('~https?://[^\s|]+?\.(?:jpe?g|png|webp|gif|avif)(?:\?[^\s|]*)?~i', function ($m) use (&$fix, $lb) {
                $r = bijf_img_resolve($m[0]);
                $new = $r ? $r['url'] : '';
                if ($new !== $m[0]) {
                    $fix[] = [$lb, $m[0], $new];
                }
                return $new;
            }, $cur[$k]);
        }
        if ($fix) {
            update_option('bijf_o', $cur);
            update_option('bijf_img_fix', array_slice($fix, 0, 20), false);
        }
    }
    update_option('bijf_v66_done', 1, false); /* কাজ শেষ হওয়ার পরেই ফ্ল্যাগ */
}
add_action('admin_notices', function () {
    $fx = get_option('bijf_img_fix');
    if (!$fx || !is_array($fx) || !current_user_can('manage_options')) {
        return;
    }
    delete_option('bijf_img_fix');
    echo '<div class="notice notice-warning is-dismissible"><p><b>বীজ ফানেল:</b> সেটিংসের কিছু ছবির ফাইল সার্ভারে পাওয়া যায়নি (404), তাই নিজে থেকে ঠিক করা হয়েছে। দরকার হলে সেটিংসে ছবি আবার বেছে নিন।</p><ul style="list-style:disc;margin-left:20px">';
    foreach ($fx as $x) {
        echo '<li>' . esc_html($x[0]) . ': <code>' . esc_html(basename((string) $x[1])) . '</code> → ' . ($x[2] !== '' ? '<code>' . esc_html(basename((string) $x[2])) . '</code>' : 'বাদ (ফাঁকা)') . '</li>';
    }
    echo '</ul></div>';
});
/* সেভ করা সেটিংসে কোন কোন ছবির ফাইল নেই — হেলথ চেকে ব্যবহার হয় */
function bijf_img_issues($o)
{
    $bad = [];
    foreach (bijf_fields() as $k => $f) {
        if (is_array($f) && ($f[1] ?? '') === 'i' && trim((string) ($o[$k] ?? '')) !== '') {
            $v = trim((string) $o[$k]);
            $r = bijf_img_resolve($v);
            if (!$r || $r['url'] !== $v) {
                $bad[] = [(string) $f[0], $v];
            }
        }
    }
    foreach (['products' => 'বীজের তালিকা', 'combo_list' => 'কম্বো তালিকা'] as $k => $lb) {
        if (!empty($o[$k]) && is_string($o[$k]) && preg_match_all('~https?://[^\s|]+?\.(?:jpe?g|png|webp|gif|avif)(?:\?[^\s|]*)?~i', $o[$k], $m)) {
            foreach ($m[0] as $u) {
                $r = bijf_img_resolve($u);
                if (!$r || $r['url'] !== $u) {
                    $bad[] = [$lb, $u];
                }
            }
        }
    }
    return $bad;
}
/* ---------- ভার্সন ৬.৫: ডিফল্ট ছবি .jpg → .webp ----------
 * সেভ করা সেটিংসে পুরোনো ডিফল্ট .jpg লিংক থাকলে সেগুলো নতুন ছোট .webp-তে বদলায়। নিজে আপলোড করা ছবি ছোঁয়া হয় না। */
function bijf_migrate_v65()
{
    if (get_option('bijf_v65_done')) {
        return;
    }
    update_option('bijf_v65_done', 1, false);
    $cur = get_option('bijf_o', []);
    if (!is_array($cur) || !$cur) {
        return;
    }
    $from = [];
    $to = [];
    foreach (['tomato', 'brinjal', 'chili-green', 'chili-hybrid', 'chili-black', 'cucumber'] as $n) {
        $from[] = BIJF_URL . 'assets/' . $n . '.jpg';
        $to[] = BIJF_URL . 'assets/' . $n . '.webp';
    }
    $ch = false;
    foreach ($cur as $k => $v) {
        if (is_string($v) && strpos($v, 'assets/') !== false) {
            $new = str_replace($from, $to, $v);
            if ($new !== $v) {
                $cur[$k] = $new;
                $ch = true;
            }
        }
    }
    if ($ch) {
        update_option('bijf_o', $cur);
    }
}
/* ---------- ভার্সন ৬.৪: একবারের মাইগ্রেশন ----------
 * সেভ করা সেটিংস ডিফল্টকে ঢেকে রাখে, তাই নতুন ডিফল্ট নিজে থেকে লাইভে আসে না। এখানে:
 *  ১) ট্রাস্ট লাইন থেকে "কল করে কনফার্মেশন" সারি বাদ
 *  ২) ওই কল-কনফার্ম লেখা অর্ডার সেকশনের উপশিরোনাম ও চেকআউট নোটে থাকলে (এবং অপরিবর্তিত পুরোনো ডিফল্ট হলে) বদল
 *  ৩) বীজের তালিকা অপরিবর্তিত পুরোনো ডিফল্ট হলে নতুন সংখ্যায় (মোট ১০০) — নিজে এডিট করে থাকলে ছোঁয়া হয় না */
function bijf_migrate_v64()
{
    if (get_option('bijf_v64_done')) {
        return;
    }
    update_option('bijf_v64_done', 1, false);
    $cur = get_option('bijf_o', []);
    if (!is_array($cur) || !$cur) {
        return; /* কখনও সেভ হয়নি — সরাসরি নতুন ডিফল্ট চলবে */
    }
    $F = bijf_fields();
    $ch = false;
    if (isset($cur['strip']) && is_string($cur['strip'])) {
        $keep = [];
        foreach (preg_split('/\r?\n/', $cur['strip']) as $l) {
            if (mb_strpos($l, 'কল করে কনফার্ম') === false) {
                $keep[] = $l;
            }
        }
        $n = implode("\n", $keep);
        if ($n !== $cur['strip']) {
            $cur['strip'] = $n;
            $ch = true;
        }
    }
    $oldDef = ['osub' => 'ফর্ম পূরণ করুন, আমরা কল করে কনফার্ম করব', 'trust' => 'ক্যাশ অন ডেলিভারি · পণ্য হাতে পেয়ে টাকা দিন · আমরা কল করে কনফার্ম করব'];
    foreach ($oldDef as $k => $old) {
        if (isset($cur[$k]) && trim((string) $cur[$k]) === $old) {
            $cur[$k] = $F[$k][2];
            $ch = true;
        }
    }
    if (isset($cur['products'])) {
        $new = $F['products'][2];
        $old = str_replace(['|25|গাঢ়', '|25|মোটা', '|10|মাচা'], ['|20|গাঢ়', '|20|মোটা', '|8|মাচা'], $new);
        if (trim((string) $cur['products']) === trim($old)) {
            $cur['products'] = $new;
            $ch = true;
        }
    }
    if ($ch) {
        update_option('bijf_o', $cur);
    }
}
