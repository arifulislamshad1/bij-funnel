<?php
/**
 * বীজ ফানেল — ট্র্যাকিং লগ পেজ
 */
if (!defined('ABSPATH')) {
    exit;
}

/* ---------- ভার্সন ৫.১: ট্র্যাকিং লগ (কোন ইভেন্ট গেল / ব্যর্থ / স্কিপ — পুরো বিবরণসহ) ---------- */
add_action('admin_menu', function () {
    add_submenu_page('bijf', 'ট্র্যাকিং লগ', '📜 ট্র্যাকিং লগ', 'manage_options', 'bijf-log', 'bijf_log_pg');
}, 22);
add_action('admin_post_bijf_logclear', function () {
    if (!current_user_can('manage_options')) {
        wp_die('অনুমতি নেই');
    }
    check_admin_referer('bijf_logclear');
    global $wpdb;
    $wpdb->query("TRUNCATE TABLE {$wpdb->prefix}bijf_log");
    wp_safe_redirect(admin_url('admin.php?page=bijf-log'));
    exit;
});
add_action('admin_post_bijf_resend', function () {
    if (!current_user_can('manage_options')) {
        wp_die('অনুমতি নেই');
    }
    check_admin_referer('bijf_resend');
    $oid = (int) ($_POST['oid'] ?? 0);
    $ev = in_array($_POST['ev'] ?? '', ['OrderReturned', 'OrderDelivered'], true) ? $_POST['ev'] : 'OrderCancelled';
    $ord = function_exists('wc_get_order') ? wc_get_order($oid) : false;
    $t = bijf_tk();
    if (!$ord) {
        bijf_log('ম্যানুয়াল টেস্ট', $ev, '', $oid, 'FAILED', '', '', null, 'অর্ডার #' . $oid . ' পাওয়া যায়নি');
    } else {
        bijf_log('ডায়াগনসিস', $ev, '', $oid, 'INFO', '', '', null, 'স্ট্যাটাস: ' . $ord->get_status() . ' | _bijf_dlv_sent: ' . ($ord->get_meta('_bijf_dlv_sent') ?: 'নেই') . ' | _bijf_funnel: ' . ($ord->get_meta('_bijf_funnel') ? 'আছে' : 'নেই') . ' | _bijf_tracked: ' . ($ord->get_meta('_bijf_tracked') ? 'আছে' : 'নেই') . ' | _bijf_srv: ' . ($ord->get_meta('_bijf_srv') ? 'আছে' : 'নেই') . ' | _bijf_ret_sent: ' . ($ord->get_meta('_bijf_ret_sent') ?: 'নেই') . ' | মাস্টার সুইচ: ' . ($t['on'] ? 'চালু' : 'বন্ধ') . ' | SST: ' . ($t['sst'] ? 'চালু' : 'বন্ধ') . ' | Test code: ' . ($t['test'] ?: 'নেই'));
        if (!$t['on']) {
            bijf_log('ম্যানুয়াল টেস্ট', $ev, '', $oid, 'SKIPPED', '', '', null, 'ট্র্যাকিং মাস্টার সুইচ বন্ধ');
        } else {
            $ord->delete_meta_data($ev === 'OrderDelivered' ? '_bijf_dlv_sent' : '_bijf_ret_sent');
            bijf_ret_run($ord, $ev, $ord->get_status(), $t);
        }
    }
    wp_safe_redirect(admin_url('admin.php?page=bijf-log'));
    exit;
});
/* ---------- লগ পেজ: ফিল্টার (স্ট্যাটাস / চ্যানেল / ইভেন্ট / তারিখ), সার্চ, পেজিনেশন ---------- */
function bijf_log_pg()
{
    if (!current_user_can('manage_options')) {
        return;
    }
    global $wpdb;
    $tb = $wpdb->prefix . 'bijf_log';
    $per = 50;

    /* ---- ফিল্টারের মান (সব GET থেকে, পরিষ্কার করে) ---- */
    $f = strtoupper(sanitize_key($_GET['f'] ?? 'all'));
    $f = in_array($f, ['SENT', 'WARN', 'FAILED', 'SKIPPED', 'INFO'], true) ? $f : 'all';
    $ch = sanitize_text_field(wp_unslash($_GET['ch'] ?? ''));
    $ev = sanitize_text_field(wp_unslash($_GET['ev'] ?? ''));
    $q = ltrim(trim(sanitize_text_field(wp_unslash($_GET['q'] ?? ''))), '#');
    $r = sanitize_key($_GET['r'] ?? 'all');
    $r = in_array($r, ['today', 'yesterday', '7d'], true) ? $r : 'all';
    $pg = max(1, (int) ($_GET['paged'] ?? 1));

    /* ---- WHERE ---- */
    $w = [];
    $a = [];
    if ($f !== 'all') {
        $w[] = 'res = %s';
        $a[] = $f;
    }
    if ($ch !== '') {
        $w[] = 'ch = %s';
        $a[] = $ch;
    }
    if ($ev !== '') {
        $w[] = 'ev = %s';
        $a[] = $ev;
    }
    if ($q !== '' && ctype_digit(bijf_en($q))) {
        /* শুধু সংখ্যা = অর্ডার নম্বর। event_id/নোটের মধ্যে ঘটনাক্রমে মিলে যাওয়া সংখ্যা ধরা হয় না */
        $w[] = 'oid = %s';
        $a[] = bijf_en($q);
    } elseif ($q !== '') {
        $like = '%' . $wpdb->esc_like($q) . '%';
        $w[] = '(eid LIKE %s OR ev LIKE %s OR note LIKE %s)';
        array_push($a, $like, $like, $like);
    }
    if ($r !== 'all') {
        $d0 = bijf_wall_ts(bijf_date('Y-m-d') . ' 00:00:00'); /* আজ রাত ১২টা (BD) */
        if ($r === 'today') {
            $w[] = 't >= %d';
            $a[] = $d0;
        } elseif ($r === 'yesterday') {
            $w[] = 't >= %d AND t < %d';
            array_push($a, $d0 - DAY_IN_SECONDS, $d0);
        } else {
            $w[] = 't >= %d';
            $a[] = $d0 - 6 * DAY_IN_SECONDS;
        }
    }
    $where = $w ? 'WHERE ' . implode(' AND ', $w) : '';
    $cnt = (int) ($a ? $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$tb} {$where}", $a)) : $wpdb->get_var("SELECT COUNT(*) FROM {$tb}"));
    $pages = max(1, (int) ceil($cnt / $per));
    $pg = min($pg, $pages);
    $qa = array_merge($a, [$per, ($pg - 1) * $per]);
    $l = (array) $wpdb->get_results($wpdb->prepare("SELECT * FROM {$tb} {$where} ORDER BY id DESC LIMIT %d OFFSET %d", $qa), ARRAY_A);

    /* ---- গোটা লগের সারাংশ ---- */
    $c = ['SENT' => 0, 'WARN' => 0, 'FAILED' => 0, 'SKIPPED' => 0, 'INFO' => 0];
    $total = 0;
    foreach ((array) $wpdb->get_results("SELECT res, COUNT(*) AS n FROM {$tb} GROUP BY res", ARRAY_A) as $row) {
        $total += (int) $row['n'];
        if (isset($c[$row['res']])) {
            $c[$row['res']] = (int) $row['n'];
        }
    }
    $chs = (array) $wpdb->get_col("SELECT DISTINCT ch FROM {$tb} WHERE ch <> '' ORDER BY ch");
    $evs = (array) $wpdb->get_col("SELECT DISTINCT ev FROM {$tb} WHERE ev <> '' ORDER BY ev");
    $lb = ['SENT' => ['✅ সফল', '#188038', '#e6f4ea'], 'WARN' => ['⚠️ সতর্কতা', '#b06000', '#fef7e0'], 'FAILED' => ['❌ ব্যর্থ', '#d93025', '#fce8e6'], 'SKIPPED' => ['⏭ স্কিপ', '#b06000', '#fef7e0'], 'INFO' => ['ℹ️ তথ্য', '#1a73e8', '#e8f0fe']];
    $base = admin_url('admin.php?page=bijf-log');
    $keep = array_filter(['f' => $f !== 'all' ? $f : '', 'ch' => $ch, 'ev' => $ev, 'q' => $q, 'r' => $r !== 'all' ? $r : ''], 'strlen');
    $t = bijf_tk();

    echo '<div class="wrap"><style>.bjl-c{display:flex;gap:10px;flex-wrap:wrap;margin:12px 0}.bjl-c a{background:#fff;border:1px solid #ccd0d4;border-radius:8px;padding:10px 16px;text-decoration:none;color:#1d2327;min-width:110px}.bjl-c a b{display:block;font-size:22px;line-height:1.2}.bjl-c a.on{border-color:#2271b1;box-shadow:0 0 0 1px #2271b1}.bjl-fl{background:#fff;border:1px solid #ccd0d4;border-radius:8px;padding:10px 12px;margin:10px 0;display:flex;gap:8px;flex-wrap:wrap;align-items:center}.bjl-p{display:inline-block;border-radius:999px;padding:2px 10px;font-weight:600;font-size:12px;white-space:nowrap}.bjl-n{font-size:12px;line-height:1.55;word-break:break-all;margin-bottom:4px}</style>';
    echo '<h1>📜 ট্র্যাকিং লগ</h1>';
    echo '<p style="font-weight:600">🕒 সব সময় বাংলাদেশ সময় (BDT, UTC+6) — এখন: ' . esc_html(bijf_date('d/m/Y, h:i:s A')) . '</p>';
    echo '<p>Facebook CAPI / GA4 / Webhook-এ প্রতিটি ইভেন্ট পাঠানোর ফলাফল (সর্বশেষ ~৫০০টি রাখা হয়)। Facebook-এর আসল রেসপন্স ও পুরো পেলোড "বিস্তারিত"-এ আছে। Access Token লগে রাখা হয় না।</p>';
    echo '<p><b>Test Event Code:</b> ' . ($t['test'] !== '' ? '<code>' . esc_html($t['test']) . '</code> <span style="color:#b06000">(লাইভে যাওয়ার আগে মুছে দিন)</span>' : '<span style="color:#188038">নেই — ইভেন্ট লাইভ ডেটায় যাচ্ছে</span>') . ' &nbsp;|&nbsp; <b>Pixel/Dataset ID:</b> <code>' . esc_html($t['fb'] ?: 'নেই') . '</code> &nbsp;|&nbsp; <b>CAPI Token:</b> ' . ($t['tok'] !== '' ? 'আছে' : '<span style="color:#d93025">নেই</span>') . '</p>';

    /* স্ট্যাটাস কার্ড (ক্লিক করলে ফিল্টার) */
    echo '<div class="bjl-c">';
    $cards = ['all' => ['সব', $total, '#1d2327'], 'SENT' => ['সফল', $c['SENT'], '#188038'], 'WARN' => ['সতর্কতা', $c['WARN'], '#b06000'], 'FAILED' => ['ব্যর্থ', $c['FAILED'], '#d93025'], 'SKIPPED' => ['স্কিপ', $c['SKIPPED'], '#b06000']];
    foreach ($cards as $k => $cd) {
        $u = add_query_arg(array_merge($keep, ['f' => $k === 'all' ? '' : $k]), $base);
        echo '<a class="' . ($f === $k ? 'on' : '') . '" href="' . esc_url($u) . '"><b style="color:' . esc_attr($cd[2]) . '">' . esc_html(bijf_bn($cd[1])) . '</b>' . esc_html($cd[0]) . '</a>';
    }
    echo '</div>';

    /* ফিল্টার ফর্ম */
    echo '<form method="get" class="bjl-fl"><input type="hidden" name="page" value="bijf-log">';
    if ($f !== 'all') {
        echo '<input type="hidden" name="f" value="' . esc_attr($f) . '">';
    }
    echo '<input type="search" name="q" value="' . esc_attr($q) . '" placeholder="অর্ডার নম্বর বা ইভেন্ট আইডি…" style="min-width:210px">';
    echo '<select name="ch"><option value="">সব চ্যানেল</option>';
    foreach ($chs as $x) {
        echo '<option value="' . esc_attr($x) . '"' . selected($ch, $x, false) . '>' . esc_html($x) . '</option>';
    }
    echo '</select><select name="ev"><option value="">সব ইভেন্ট</option>';
    foreach ($evs as $x) {
        echo '<option value="' . esc_attr($x) . '"' . selected($ev, $x, false) . '>' . esc_html($x) . '</option>';
    }
    echo '</select><select name="r">';
    foreach (['all' => 'সব সময়', 'today' => 'আজ', 'yesterday' => 'গতকাল', '7d' => 'শেষ ৭ দিন'] as $k => $n) {
        echo '<option value="' . esc_attr($k) . '"' . selected($r, $k, false) . '>' . esc_html($n) . '</option>';
    }
    echo '</select><button class="button button-primary">🔍 খুঁজুন</button>';
    if ($keep) {
        echo '<a class="button" href="' . esc_url($base) . '">✕ ফিল্টার মুছুন</a>';
    }
    echo '<span style="margin-left:auto"><a class="button" href="' . esc_url(wp_nonce_url(admin_url('admin-post.php?action=bijf_logclear'), 'bijf_logclear')) . '" onclick="return confirm(\'পুরো লগ মুছবেন?\')">🗑 লগ মুছুন</a></span></form>';

    echo '<details style="background:#fff;border:1px solid #ccd0d4;border-radius:8px;padding:10px 12px;margin:10px 0"><summary><b>🔧 জোর করে পাঠান / টেস্ট</b> (ক্যানসেল, রিটার্ন বা ডেলিভারি সিগন্যাল)</summary><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="margin-top:10px"><input type="hidden" name="action" value="bijf_resend">' . wp_nonce_field('bijf_resend', '_wpnonce', true, false) . 'অর্ডার # <input type="number" name="oid" required style="width:110px"> <select name="ev"><option value="OrderCancelled">OrderCancelled</option><option value="OrderReturned">OrderReturned</option><option value="OrderDelivered">OrderDelivered</option></select> <button class="button button-primary">এখনই পাঠান</button> <span class="description">অর্ডারের আগের "পাঠানো হয়েছে" মার্কার মুছে সাথে সাথে পাঠায়; রেজাল্ট নিচের লগে আসবে।</span></form></details>';

    echo '<p class="description">' . esc_html(bijf_bn($cnt)) . 'টি ফলাফল' . ($pages > 1 ? ' — পেজ ' . esc_html(bijf_bn($pg)) . '/' . esc_html(bijf_bn($pages)) : '') . '</p>';
    echo '<table class="widefat striped"><thead><tr><th style="width:118px">সময় (BDT)</th><th>চ্যানেল</th><th>ইভেন্ট</th><th>অর্ডার</th><th>ফলাফল</th><th>HTTP</th><th>বিস্তারিত</th></tr></thead><tbody>';
    $n = 0;
    foreach ($l as $x) {
        $n++;
        $b = $lb[$x['res']] ?? [$x['res'], '#555', '#f1f1f1'];
        echo '<tr><td>' . esc_html(bijf_date('d/m, h:i:s A', (int) $x['t'])) . '</td><td>' . esc_html($x['ch']) . '</td><td><b>' . esc_html($x['ev']) . '</b><br><small>' . esc_html($x['eid']) . '</small></td><td>';
        if ($x['oid'] !== '') {
            echo '<a href="' . esc_url(add_query_arg(['q' => $x['oid']], $base)) . '">#' . esc_html($x['oid']) . '</a>';
        } else {
            echo '—';
        }
        echo '</td><td><span class="bjl-p" style="color:' . esc_attr($b[1]) . ';background:' . esc_attr($b[2]) . '">' . esc_html($b[0]) . '</span></td><td>' . esc_html($x['http'] !== '' ? $x['http'] : '—') . '</td><td>';
        if ($x['note'] !== '') {
            echo '<div class="bjl-n">' . nl2br(esc_html($x['note'])) . '</div>';
        }
        /* ব্যর্থ ক্যানসেল/রিটার্ন/ডেলিভারি সিগন্যাল এক ক্লিকে আবার পাঠানো */
        if ($x['res'] === 'FAILED' && $x['oid'] !== '' && in_array($x['ev'], ['OrderCancelled', 'OrderReturned', 'OrderDelivered'], true)) {
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="margin:4px 0"><input type="hidden" name="action" value="bijf_resend"><input type="hidden" name="oid" value="' . esc_attr($x['oid']) . '"><input type="hidden" name="ev" value="' . esc_attr($x['ev']) . '">' . wp_nonce_field('bijf_resend', '_wpnonce', true, false) . '<button class="button button-small">🔁 আবার পাঠান</button></form>';
        }
        if ($x['resp'] !== '' || $x['pl'] !== '') {
            echo '<details><summary>রেসপন্স ও পেলোড দেখুন</summary>';
            if ($x['resp'] !== '') {
                echo '<b>রেসপন্স:</b><pre style="white-space:pre-wrap;word-break:break-all;max-width:640px;background:#f6f7f7;padding:6px">' . esc_html($x['resp']) . '</pre>';
            }
            if ($x['pl'] !== '') {
                echo '<b>পাঠানো পেলোড:</b><pre style="white-space:pre-wrap;word-break:break-all;max-width:640px;background:#f6f7f7;padding:6px">' . esc_html($x['pl']) . '</pre>';
            }
            echo '</details>';
        }
        echo '</td></tr>';
    }
    if (!$n) {
        echo '<tr><td colspan="7">' . ($keep ? 'এই ফিল্টারে কিছু মেলেনি। ফিল্টার মুছে আবার দেখুন।' : 'এখনো কোনো লগ নেই। একটা অর্ডার দিন, অথবা উপরের "জোর করে পাঠান" ব্যবহার করুন।') . '</td></tr>';
    }
    echo '</tbody></table>';
    if ($pages > 1) {
        echo '<p style="margin-top:12px">';
        for ($i = 1; $i <= $pages; $i++) {
            echo '<a class="button' . ($i === $pg ? ' button-primary' : '') . '" style="margin-right:4px" href="' . esc_url(add_query_arg(array_merge($keep, ['paged' => $i]), $base)) . '">' . esc_html(bijf_bn($i)) . '</a>';
        }
        echo '</p>';
    }
    echo '</div>';
}
