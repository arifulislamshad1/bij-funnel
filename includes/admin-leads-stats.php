<?php
/**
 * বীজ ফানেল — অসম্পূর্ণ অর্ডার ও অ্যানালিটিক্স পেজ
 */
if (!defined('ABSPATH')) {
    exit;
}

/* ---------- অ্যাডমিন মেনু: অসম্পূর্ণ অর্ডার + অ্যানালিটিক্স ---------- */
add_action('admin_menu', function () {
    add_submenu_page('bijf', 'বীজ ফানেল — সেটিংস', 'সেটিংস', 'manage_options', 'bijf', 'bijf_set');
    add_submenu_page('bijf', 'অসম্পূর্ণ অর্ডার', 'অসম্পূর্ণ অর্ডার', 'manage_options', 'bijf-leads', 'bijf_leads_pg');
    add_submenu_page('bijf', 'ফানেল অ্যানালিটিক্স', 'অ্যানালিটিক্স', 'manage_options', 'bijf-stats', 'bijf_stats_pg');
}, 20);
function bijf_admin_css()
{
    return '<style>.bjx{max-width:1100px;margin:20px 20px 40px 0}.bjx h1{font-size:26px;margin-bottom:14px}.bjx .tb{display:flex;gap:6px;flex-wrap:wrap;margin:0 0 14px}.bjx .tb a{background:#fff;border:1px solid #dcdcde;border-radius:999px;padding:6px 16px;text-decoration:none;color:#1d2327;font-weight:600;font-size:13px}.bjx .tb a.on{background:#0e3b25;border-color:#0e3b25;color:#fff}.bjx .cd{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;margin-bottom:16px}.bjx .cd div{background:#fff;border:1px solid #dcdcde;border-radius:12px;padding:14px 16px}.bjx .cd b{display:block;font-size:24px;color:#0e3b25}.bjx .cd span{font-size:12.5px;color:#50575e}.bjx .bx{background:#fff;border:1px solid #dcdcde;border-radius:12px;padding:16px 20px;margin-bottom:16px}.bjx .bx h3{margin:0 0 12px}.bjx table{width:100%;border-collapse:collapse}.bjx th,.bjx td{padding:9px 10px;border-bottom:1px solid #eee;text-align:left;font-size:13.5px;vertical-align:top}.bjx th{background:#f6f7f7}.bjx .fb{display:flex;align-items:center;gap:10px;margin:8px 0}.bjx .fb i{display:block;height:26px;background:#176b40;border-radius:6px;min-width:3px}.bjx .fb em{font-style:normal;font-size:13px;color:#50575e}.bjx .bt{display:inline-block;padding:3px 10px;border-radius:6px;border:1px solid #c3c4c7;text-decoration:none;font-size:12px;margin:0 4px 4px 0;background:#f6f7f7;color:#1d2327}.bjx .bt.g{background:#25d366;border-color:#25d366;color:#fff}.bjx .st{padding:2px 8px;border-radius:999px;font-size:12px;background:#fff3cd}.bjx .st.converted{background:#d1f0dc}.bjx .st.called{background:#dbeafe}.bjx .st.dismissed{background:#eee}</style>';
}
add_action('admin_post_bijf_lead_act', function () {
    if (!current_user_can('manage_options')) {
        wp_die('অনুমতি নেই');
    }
    $id = (int) ($_GET['id'] ?? 0);
    check_admin_referer('bijf_lead_' . $id);
    $do = sanitize_key($_GET['do'] ?? '');
    global $wpdb;
    $t = $wpdb->prefix . 'bijf_leads';
    if ($do === 'delete') {
        $wpdb->delete($t, ['id' => $id]);
    } elseif (in_array($do, ['called', 'open', 'dismissed'], true)) {
        $wpdb->update($t, ['status' => $do], ['id' => $id]);
    } elseif ($do === 'approve') {
        list($ok, $msg) = bijf_lead_approve($id, true);
        bijf_lead_flash($ok, $msg);
    } elseif ($do === 'purchase') {
        list($ok, $msg) = bijf_lead_purchase($id);
        bijf_lead_flash($ok, $msg);
    }
    wp_safe_redirect(wp_get_referer() ?: admin_url('admin.php?page=bijf-leads'));
    exit;
});
function bijf_leads_pg()
{
    if (!current_user_can('manage_options')) {
        return;
    }
    global $wpdb;
    $t = $wpdb->prefix . 'bijf_leads';
    $o = bijf_opt();
    $f = sanitize_key($_GET['s'] ?? 'open');
    if (!in_array($f, ['open', 'called', 'converted', 'dismissed', 'all'], true)) {
        $f = 'open';
    }
    $rows = $wpdb->get_results($f === 'all' ? "SELECT * FROM {$t} ORDER BY updated DESC LIMIT 300" : $wpdb->prepare("SELECT * FROM {$t} WHERE status=%s ORDER BY updated DESC LIMIT 300", $f));
    $cn = [];
    foreach ((array) $wpdb->get_results("SELECT status,COUNT(*) c FROM {$t} GROUP BY status") as $x) {
        $cn[$x->status] = (int) $x->c;
    }
    $cn['all'] = array_sum($cn);
    $L = ['open' => 'ফলো-আপ বাকি', 'called' => 'কল করা হয়েছে', 'converted' => 'অর্ডার হয়েছে', 'dismissed' => 'বাদ', 'all' => 'সব'];
    $sl = ['open' => 'ফলো-আপ বাকি', 'called' => 'কল করা হয়েছে', 'converted' => 'অর্ডার হয়েছে', 'dismissed' => 'বাদ'];
    if (!empty($_GET['edit'])) {
        bijf_lead_edit_view((int) $_GET['edit']);
        return;
    }
    echo bijf_admin_css();
    ?>
<div class="wrap bjx"><h1>📞 অসম্পূর্ণ অর্ডার</h1>
<?php 
    echo bijf_lead_flash_html();
    ?>
<p>যারা ফর্মে ফোন নম্বর লিখেছেন কিন্তু অর্ডার সাবমিট করেননি — কল বা WhatsApp করে অর্ডার কনফার্ম করুন। অর্ডার করলে লিড নিজে থেকে "অর্ডার হয়েছে" হয়ে যায়।</p>
<div class="tb"><?php 
    foreach ($L as $k => $v) {
        echo '<a class="' . ($f === $k ? 'on' : '') . '" href="' . esc_url(add_query_arg('s', $k, admin_url('admin.php?page=bijf-leads'))) . '">' . esc_html($v) . ' (' . esc_html(bijf_bn($cn[$k] ?? 0)) . ')</a>';
    }
    ?></div>
<div class="bx"><?php 
    if (!$rows) {
        echo '<p>কোনো রেকর্ড নেই।</p>';
    } else {
        ?><table><tr><th>সময়</th><th>নাম</th><th>ফোন</th><th>ঠিকানা</th><th>প্যাক / মোট</th><th>অবস্থা</th><th>অ্যাকশন</th></tr>
<?php 
        foreach ($rows as $r) {
            $act = function ($do, $lb) use ($r) {
                return '<a class="bt" href="' . esc_url(wp_nonce_url(admin_url('admin-post.php?action=bijf_lead_act&id=' . (int) $r->id . '&do=' . $do), 'bijf_lead_' . (int) $r->id)) . '"' . ($do === 'delete' ? ' onclick="return confirm(\'ডিলিট করবেন?\')"' : ($do === 'approve' ? ' onclick="return confirm(\'WooCommerce-এ অর্ডার তৈরি হবে ও Purchase যাবে। অ্যাপ্রুভ করবেন?\')"' : ($do === 'purchase' ? ' onclick="return confirm(\'অর্ডার তৈরি ছাড়াই Facebook-এ Purchase ইভেন্ট যাবে। পাঠাবেন?\')"' : ''))) . '>' . esc_html($lb) . '</a>';
            };
            $msg = 'আসসালামু আলাইকুম' . ($r->name ? ' ' . $r->name : '') . ', ' . $o['shop'] . ' থেকে বলছি। আপনি আমাদের বীজের কম্বো প্যাক অর্ডার করতে শুরু করেছিলেন — কোনো সাহায্য লাগলে জানাবেন, অর্ডার কনফার্ম করে দিই?';
            ?>
<tr><td><?php 
            echo esc_html(bijf_bn(bijf_date('d/m, h:i A', bijf_wall_ts($r->updated))));
            ?></td><td><?php 
            echo esc_html($r->name ?: '—');
            ?></td><td><a href="tel:<?php 
            echo esc_attr($r->phone);
            ?>"><b><?php 
            echo esc_html(bijf_bn($r->phone));
            ?></b></a></td><td><?php 
            echo esc_html(($r->address ?: '—') . ($r->city ? ', ' . $r->city : ''));
            ?></td><td><?php 
            echo esc_html(bijf_bn($r->qty));
            ?>টি · <?php 
            echo $r->zone === 'out' ? 'ঢাকার বাইরে' : 'ঢাকার ভেতর';
            $cc = bijf_lead_calc($r);
            echo '<br><b>৳ ' . esc_html(bijf_bn(round($cc['total']))) . '</b>';
            ?></td><td><span class="st <?php 
            echo esc_attr($r->status);
            ?>"><?php 
            echo esc_html($sl[$r->status] ?? $r->status);
            ?></span><?php 
            if ($r->order_id) {
                echo ' <a href="' . esc_url(admin_url('post.php?post=' . (int) $r->order_id . '&action=edit')) . '">#' . esc_html(bijf_bn($r->order_id)) . '</a>';
            }
            if ((int) $r->psent > 0 && $r->status !== 'converted') {
                echo '<br><small>📤 Purchase পাঠানো হয়েছে</small>';
            }
            ?></td>
<td><a class="bt" href="tel:<?php 
            echo esc_attr($r->phone);
            ?>">📞 কল</a><a class="bt g" target="_blank" rel="noopener" href="https://wa.me/88<?php 
            echo esc_attr($r->phone);
            ?>?text=<?php 
            echo esc_attr(rawurlencode($msg));
            ?>">WhatsApp</a><?php 
            if ($r->status !== 'converted') {
                echo '<a class="bt" href="' . esc_url(add_query_arg('edit', (int) $r->id, admin_url('admin.php?page=bijf-leads'))) . '">✏️ এডিট</a>';
                echo str_replace('<a class="bt"', '<a class="bt g"', $act('approve', '✅ অ্যাপ্রুভ'));
                if ((int) $r->psent === 0) {
                    echo $act('purchase', '📤 Purchase');
                }
            }
            if ($r->status !== 'called' && $r->status !== 'converted') {
                echo $act('called', '✔ কল করেছি');
            }
            if ($r->status !== 'dismissed' && $r->status !== 'converted') {
                echo $act('dismissed', 'বাদ');
            }
            if ($r->status === 'called' || $r->status === 'dismissed') {
                echo $act('open', 'আবার খুলুন');
            }
            echo $act('delete', 'ডিলিট');
            ?></td></tr>
<?php 
        }
        ?></table><?php 
    }
    ?></div></div>
<?php 
}
/* ---------- ফানেল অ্যানালিটিক্স ---------- */
function bijf_stats_pg()
{
    if (!current_user_can('manage_options')) {
        return;
    }
    global $wpdb;
    $r = (int) ($_GET['r'] ?? 7);
    if (!in_array($r, [1, 7, 30, 90], true)) {
        $r = 7;
    }
    $to = bijf_date('Y-m-d');
    $from = gmdate('Y-m-d', strtotime($to . ' -' . ($r - 1) . ' days'));
    $T = [];
    $D = [];
    foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT d,ev,n FROM {$wpdb->prefix}bijf_ev WHERE d BETWEEN %s AND %s", $from, $to)) as $x) {
        $T[$x->ev] = ($T[$x->ev] ?? 0) + (int) $x->n;
        $D[$x->d][$x->ev] = (int) $x->n;
    }
    $g = function ($k) use ($T) {
        return (int) ($T[$k] ?? 0);
    };
    $pc = function ($a, $b) {
        return $b > 0 ? bijf_bn(round($a * 100 / $b, 1)) . '%' : '—';
    };
    $nn = function ($v) {
        return bijf_bn(number_format((float) $v));
    };
    $visit = $g('visit');
    $start = $g('start');
    $ord = $g('order');
    $rev = $g('rev') + $g('up_rev') + $g('dn_rev');
    $lost = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bijf_leads WHERE status IN ('open','called') AND updated>=%s", $from . ' 00:00:00'));
    $rg = ['1' => 'আজ', '7' => '৭ দিন', '30' => '৩০ দিন', '90' => '৯০ দিন'];
    $mx = max($visit, $start, $ord, 1);
    echo bijf_admin_css();
    ?>
<div class="wrap bjx"><h1>📊 ফানেল অ্যানালিটিক্স</h1>
<div class="tb"><?php 
    foreach ($rg as $k => $v) {
        echo '<a class="' . ($r == $k ? 'on' : '') . '" href="' . esc_url(add_query_arg('r', $k, admin_url('admin.php?page=bijf-stats'))) . '">' . esc_html($v) . '</a>';
    }
    ?></div>
<div class="cd"><div><b><?php 
    echo esc_html($nn($visit));
    ?></b><span>ভিজিটর (প্রতি ব্রাউজার দিনে ১ বার)</span></div><div><b><?php 
    echo esc_html($nn($ord));
    ?></b><span>অর্ডার</span></div><div><b><?php 
    echo esc_html($pc($ord, $visit));
    ?></b><span>কনভার্শন (অর্ডার ÷ ভিজিটর)</span></div><div><b>৳ <?php 
    echo esc_html($nn($rev));
    ?></b><span>মোট বিক্রি (আপসেলসহ)</span></div><div><b>৳ <?php 
    echo esc_html($ord > 0 ? $nn($rev / $ord) : '০');
    ?></b><span>গড় অর্ডার ভ্যালু</span></div><div><b><?php 
    echo esc_html($nn($lost));
    ?></b><span>অসম্পূর্ণ লিড (ফলো-আপ বাকি)</span></div></div>
<div class="bx"><h3>ফানেল — কোথায় কাস্টমার হারাচ্ছে</h3>
<?php 
    $prev = null;
    foreach ([['ভিজিটর', $visit], ['ফর্মে ক্লিক করেছে', $start], ['অর্ডার করেছে', $ord]] as $s) {
        echo '<div class="fb"><strong style="width:140px">' . esc_html($s[0]) . '</strong><i style="width:' . esc_attr(round(min(100, $s[1] * 100 / $mx) * 0.6, 1)) . '%"></i><em>' . esc_html($nn($s[1])) . ($prev !== null ? ' · আগের ধাপের ' . esc_html($pc($s[1], $prev)) : '') . '</em></div>';
        $prev = $s[1];
    }
    ?>
<p style="color:#50575e;font-size:12.5px;margin:10px 0 0">ভিজিটর থেকে ফর্মে ক্লিক কম হলে পেজ/অফার/ছবি ঠিক করুন। ফর্মে ক্লিক হলেও অর্ডার কম হলে ফর্ম সহজ করুন বা "অসম্পূর্ণ অর্ডার" তালিকায় কল করুন।</p></div>
<div class="bx"><h3>এক্সট্রা অফার</h3><table><tr><th>অফার</th><th>দেখেছে</th><th>নিয়েছে</th><th>নেওয়ার হার</th><th>বাড়তি আয়</th></tr>
<tr><td>অর্ডার বাম্প (চেকআউটে)</td><td>—</td><td><?php 
    echo esc_html($nn($g('bump')));
    ?></td><td><?php 
    echo esc_html($pc($g('bump'), $ord));
    ?> (অর্ডারের)</td><td>—</td></tr>
<tr><td>আপসেল</td><td><?php 
    echo esc_html($nn($g('up_view')));
    ?></td><td><?php 
    echo esc_html($nn($g('up_yes')));
    ?></td><td><?php 
    echo esc_html($pc($g('up_yes'), $g('up_view')));
    ?></td><td>৳ <?php 
    echo esc_html($nn($g('up_rev')));
    ?></td></tr>
<tr><td>ডাউনসেল</td><td><?php 
    echo esc_html($nn($g('dn_view')));
    ?></td><td><?php 
    echo esc_html($nn($g('dn_yes')));
    ?></td><td><?php 
    echo esc_html($pc($g('dn_yes'), $g('dn_view')));
    ?></td><td>৳ <?php 
    echo esc_html($nn($g('dn_rev')));
    ?></td></tr>
<tr><td>কুপন</td><td>—</td><td><?php 
    echo esc_html($nn($g('coupon')));
    ?></td><td><?php 
    echo esc_html($pc($g('coupon'), $ord));
    ?> (অর্ডারের)</td><td>ছাড় ৳ <?php 
    echo esc_html($nn($g('cp_amt')));
    ?></td></tr>
<tr><td>ফ্রি ডেলিভারি অর্ডার</td><td>—</td><td><?php 
    echo esc_html($nn($g('fs')));
    ?></td><td><?php 
    echo esc_html($pc($g('fs'), $ord));
    ?> (অর্ডারের)</td><td>—</td></tr>
<tr><td>এক্সট্রা প্রোডাক্টসহ অর্ডার</td><td>—</td><td><?php 
    echo esc_html($nn($g('xp')));
    ?></td><td><?php 
    echo esc_html($pc($g('xp'), $ord));
    ?> (অর্ডারের)</td><td>—</td></tr>
<tr><td>ডুপ্লিকেট অর্ডার আটকানো</td><td>—</td><td><?php 
    echo esc_html($nn($g('dup')));
    ?></td><td>—</td><td>—</td></tr></table></div>
<?php 
    if ($pks = bijf_packs()) {
        ?><div class="bx"><h3>প্যাক অনুযায়ী অর্ডার</h3><table><tr><th>প্যাক</th><th>অর্ডার</th><th>শেয়ার</th></tr><?php 
        foreach ($pks as $i => $k) {
            echo '<tr><td>' . esc_html($k['label']) . '</td><td>' . esc_html($nn($g('pk' . $i))) . '</td><td>' . esc_html($pc($g('pk' . $i), $ord)) . '</td></tr>';
        }
        ?></table></div><?php 
    }
    $av = $g('a_visit');
    $bv = $g('b_visit');
    $ao = $g('a_order');
    $bo = $g('b_order');
    $abo = bijf_opt();
    if ($av + $bv + $ao + $bo > 0 || !empty($abo['ab_on'])) {
        $z = 0;
        if ($av > 0 && $bv > 0) {
            $pp = ($ao + $bo) / ($av + $bv);
            $se = sqrt($pp * (1 - $pp) * (1 / $av + 1 / $bv));
            $z = $se > 0 ? ($bo / $bv - $ao / $av) / $se : 0;
        }
        $cf = bijf_ncdf(abs($z)) * 2 - 1;
        if (min($av, $bv) < 100) {
            $vd = 'আরও ভিজিটর দরকার — প্রতি ভার্সনে কমপক্ষে ১০০ জন।';
        } elseif ($cf >= 0.95) {
            $vd = '✅ ' . ($z > 0 ? 'B' : 'A') . ' ভার্সন স্পষ্টভাবে এগিয়ে (' . bijf_bn(round($cf * 100, 1)) . '% নিশ্চিত)। বিজয়ীটি স্থায়ী করুন।';
        } else {
            $vd = 'এখনো স্পষ্ট বিজয়ী নেই (' . bijf_bn(round($cf * 100, 1)) . '% নিশ্চিত) — টেস্ট চালু রাখুন।';
        }
        ?>
<div class="bx"><h3>A/B টেস্ট ফলাফল<?php 
        echo empty($abo['ab_on']) ? ' (টেস্ট এখন বন্ধ)' : '';
        ?></h3><table><tr><th>ভার্সন</th><th>ভিজিটর</th><th>ফর্ম ক্লিক</th><th>অর্ডার</th><th>কনভার্শন</th><th>বিক্রি</th><th>প্রতি ভিজিটরে আয়</th></tr>
<?php 
        foreach (['a' => 'A (মূল)', 'b' => 'B'] as $k => $lb) {
            $vv = $g($k . '_visit');
            echo '<tr><td><b>' . esc_html($lb) . '</b></td><td>' . esc_html($nn($vv)) . '</td><td>' . esc_html($nn($g($k . '_start'))) . '</td><td>' . esc_html($nn($g($k . '_order'))) . '</td><td>' . esc_html($pc($g($k . '_order'), $vv)) . '</td><td>৳ ' . esc_html($nn($g($k . '_rev'))) . '</td><td>৳ ' . esc_html($vv > 0 ? bijf_bn(round($g($k . '_rev') / $vv, 1)) : '—') . '</td></tr>';
        }
        ?></table>
<p style="margin:10px 0 0"><b><?php 
        echo esc_html($vd);
        ?></b></p></div><?php 
    }
    ?>
<div class="bx"><h3>দিন অনুযায়ী</h3><table><tr><th>তারিখ</th><th>ভিজিটর</th><th>ফর্ম ক্লিক</th><th>অর্ডার</th><th>কনভার্শন</th><th>বিক্রি</th></tr>
<?php 
    for ($i = 0; $i < $r; $i++) {
        $d = gmdate('Y-m-d', strtotime($to . ' -' . $i . ' days'));
        $e = $D[$d] ?? [];
        $v = (int) ($e['visit'] ?? 0);
        $od = (int) ($e['order'] ?? 0);
        ?>
<tr><td><?php 
        echo esc_html(bijf_bn(gmdate('d/m/Y', strtotime($d))));
        ?></td><td><?php 
        echo esc_html($nn($v));
        ?></td><td><?php 
        echo esc_html($nn($e['start'] ?? 0));
        ?></td><td><?php 
        echo esc_html($nn($od));
        ?></td><td><?php 
        echo esc_html($pc($od, $v));
        ?></td><td>৳ <?php 
        echo esc_html($nn(($e['rev'] ?? 0) + ($e['up_rev'] ?? 0) + ($e['dn_rev'] ?? 0)));
        ?></td></tr><?php 
    }
    ?></table></div>
<p style="color:#50575e;font-size:12.5px">নোট: অ্যাডমিন লগইন অবস্থায় ও বট ভিজিট গণনা হয় না। বিক্রি = অর্ডার জমা দেওয়ার সময়ের মোট + আপসেল/ডাউনসেল; পরে বাতিল হওয়া অর্ডার বাদ যায় না।</p></div>
<?php 
}

function bijf_lead_flash_html()
{
    $k = 'bijf_lf_' . get_current_user_id();
    $f = get_transient($k);
    if (!$f) {
        return '';
    }
    delete_transient($k);
    return '<div class="notice ' . ($f[0] ? 'notice-success' : 'notice-error') . '" style="padding:10px 14px;margin:10px 0"><b>' . ($f[0] ? '✅ ' : '❌ ') . esc_html($f[1]) . '</b></div>';
}
function bijf_lead_edit_view($id)
{
    $r = bijf_lead_get($id);
    echo bijf_admin_css();
    $back = admin_url('admin.php?page=bijf-leads');
    if (!$r) {
        echo '<div class="wrap bjx"><h1>✏️ এডিট</h1><p>রেকর্ড পাওয়া যায়নি। <a href="' . esc_url($back) . '">← ফিরে যান</a></p></div>';
        return;
    }
    $conv = $r->status === 'converted';
    $dis = $conv ? ' disabled' : '';
    $c = bijf_lead_calc($r);
    $pks = bijf_packs();
    $tk = bijf_tk();
    ?>
<div class="wrap bjx"><h1>✏️ অসম্পূর্ণ অর্ডার এডিট</h1>
<p><a href="<?php echo esc_url($back); ?>">← তালিকায় ফিরুন</a></p>
<?php echo bijf_lead_flash_html(); ?>
<?php if ($conv) { ?><div class="notice notice-info" style="padding:10px 14px"><b>এটা আগেই অর্ডার হয়েছে<?php echo $r->order_id ? ' (#' . esc_html(bijf_bn($r->order_id)) . ')' : ''; ?> — এডিট করা যাবে না।</b></div><?php } ?>
<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="bx" style="max-width:720px">
<input type="hidden" name="action" value="bijf_lead_save"><input type="hidden" name="id" value="<?php echo (int) $r->id; ?>">
<?php wp_nonce_field('bijf_lead_edit_' . (int) $r->id); ?>
<style>.bjx .ef label{display:block;font-weight:600;margin:12px 0 4px}.bjx .ef input[type=text],.bjx .ef select,.bjx .ef textarea{width:100%;max-width:100%}.bjx .ef .two{display:grid;grid-template-columns:1fr 1fr;gap:12px}.bjx .ef .go{display:flex;gap:10px;flex-wrap:wrap;margin-top:18px}.bjx .ef .sm{background:#f6f7f7;border:1px solid #dcdcde;border-radius:10px;padding:12px 14px;margin-top:14px;line-height:1.7}</style>
<div class="ef">
<div class="two"><div><label>নাম</label><input type="text" name="name" value="<?php echo esc_attr($r->name); ?>" maxlength="100"<?php echo $dis; ?>></div>
<div><label>মোবাইল (০১XXXXXXXXX)</label><input type="text" name="phone" value="<?php echo esc_attr($r->phone); ?>" maxlength="14"<?php echo $dis; ?>></div></div>
<label>পুরো ঠিকানা</label><textarea name="address" rows="3" maxlength="300"<?php echo $dis; ?>><?php echo esc_textarea($r->address); ?></textarea>
<div class="two"><div><label>শহর / জেলা (ঐচ্ছিক)</label><input type="text" name="city" value="<?php echo esc_attr($r->city); ?>" maxlength="80" placeholder="ফাঁকা = ঢাকা (ভেতর হলে)"<?php echo $dis; ?>></div>
<div><label>ডেলিভারি এলাকা</label><select name="zone"<?php echo $dis; ?>><option value="in"<?php selected($r->zone, 'in'); ?>>ঢাকার ভেতর</option><option value="out"<?php selected($r->zone, 'out'); ?>>ঢাকার বাইরে</option></select></div></div>
<div class="two"><div><label>কয়টি কম্বো প্যাক?</label><select name="qty"<?php echo $dis; ?>><?php for ($i = 1; $i <= 5; $i++) { echo '<option value="' . $i . '"' . selected((int) $r->qty, $i, false) . '>' . esc_html(bijf_bn($i)) . 'টি</option>'; } ?></select></div>
<?php if ($pks) { ?><div><label>প্যাক</label><select name="pack"<?php echo $dis; ?>><?php foreach ($pks as $i => $k) { echo '<option value="' . (int) $i . '"' . selected($c['pi'], $i, false) . '>' . esc_html($k['label'] . ' — ৳' . bijf_bn(round($k['price']))) . '</option>'; } ?></select></div><?php } ?></div>
<div class="sm"><b>হিসাব (সেভ করলে নতুন করে বসবে):</b><br>
প্রোডাক্ট: <?php echo esc_html($c['p'] ? $c['p']->get_name() : '—'); ?> × <?php echo esc_html(bijf_bn($c['qty'])); ?> = ৳ <?php echo esc_html(bijf_bn(round($c['sub']))); ?><br>
ডেলিভারি: <?php echo $c['ship'] > 0 ? '৳ ' . esc_html(bijf_bn(round($c['ship']))) : 'ফ্রি'; ?> · <b>সর্বমোট ৳ <?php echo esc_html(bijf_bn(round($c['total']))); ?></b> (ক্যাশ অন ডেলিভারি)<br>
ট্র্যাকিং তথ্য: fbp <?php echo $r->fbp !== '' ? '✅' : '❌'; ?> · fbc <?php echo $r->fbc !== '' ? '✅' : '❌'; ?> · IP <?php echo $r->ip !== '' ? '✅' : '❌'; ?> · ব্রাউজার <?php echo $r->ua !== '' ? '✅' : '❌'; ?>
<?php if ((int) $r->psent > 0) { echo '<br>📤 Purchase পাঠানো হয়েছে: ' . esc_html(bijf_bn(bijf_date('d/m/Y h:i A', (int) $r->psent))); } ?></div>
<?php if (!$conv) { ?>
<label style="margin-top:14px;font-weight:400"><input type="checkbox" name="send_purchase" value="1" checked> অ্যাপ্রুভের সময় Purchase ইভেন্টও পাঠান<?php echo (int) $r->psent > 0 ? ' (এটা আগেই গেছে — আবার যাবে না)' : ''; ?></label>
<div class="go">
<button class="button" name="go" value="save">💾 শুধু সেভ</button>
<button class="button button-primary" name="go" value="approve" onclick="return confirm('WooCommerce-এ অর্ডার তৈরি হবে। অ্যাপ্রুভ করবেন?')">✅ সেভ করে অ্যাপ্রুভ (WooCommerce অর্ডার)</button>
<?php if ((int) $r->psent === 0) { ?><button class="button" name="go" value="purchase" onclick="return confirm('অর্ডার তৈরি ছাড়াই Facebook-এ Purchase ইভেন্ট যাবে। পাঠাবেন?')">📤 সেভ করে শুধু Purchase পাঠান</button><?php } ?>
</div>
<?php if (!$tk['on'] || $tk['fb'] === '' || $tk['tok'] === '') { ?><p style="color:#b32d2e">⚠️ Facebook Pixel ID / Access Token সেট নেই — Purchase যাবে না।</p><?php } ?>
<?php } ?>
</div></form></div>
<?php
}
