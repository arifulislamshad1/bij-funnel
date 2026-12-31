<?php
/**
 * বীজ ফানেল — আপসেল / ডাউনসেল অফার
 */
if (!defined('ABSPATH')) {
    exit;
}

/* ---------- আপসেল / ডাউনসেল ---------- */
function bijf_off($s)
{
    $o = bijf_opt();
    if (empty($o[$s . '_on']) || !function_exists('wc_get_product')) {
        return false;
    }
    $p = wc_get_product((int) $o[$s . '_pid']);
    if (!$p || $p->get_status() !== 'publish' || !$p->is_purchasable() || $p->get_id() === (int) get_option('bijf_pid')) {
        return false;
    }
    $pr = (int) $o[$s . '_price'] > 0 ? (float) $o[$s . '_price'] : (float) $p->get_price();
    return ['p' => $p, 'price' => $pr, 'reg' => (float) $p->get_regular_price(), 't' => $o[$s . '_t'], 'd' => $o[$s . '_d'], 'y' => $o[$s . '_yes'], 'n' => $o[$s . '_no']];
}
function bijf_first_step()
{
    return bijf_off('up') ? 'up' : (bijf_off('dn') ? 'dn' : '');
}
function bijf_offer_view($ord, $o)
{
    $st = sanitize_key($_GET['st'] ?? '');
    if ($st !== 'up' && $st !== 'dn') {
        return '';
    }
    $cr = $ord->get_date_created();
    if (!$cr || time() - $cr->getTimestamp() > 3600 || $ord->get_meta('_bijf_' . $st) || $st === 'dn' && $ord->get_meta('_bijf_up') === 'yes') {
        return '';
    }
    $of = bijf_off($st);
    if (!$of) {
        return '';
    }
    if (!$ord->get_meta('_bijf_v_' . $st)) {
        $ord->update_meta_data('_bijf_v_' . $st, 1);
        $ord->save();
        bijf_ev($st . '_view');
    }
    $img = wp_get_attachment_image_url($of['p']->get_image_id(), 'medium');
    ob_start();
    echo bijf_css();
    ?>
<div class="bf"><?php 
    echo bijf_nav($o);
    ?><section style="min-height:70vh"><div class="w" style="max-width:640px"><div class="box done">
<p class="tr" style="margin:0 0 8px">✅ অর্ডার #<?php 
    echo esc_html(bijf_bn($ord->get_id()));
    ?> জমা হয়েছে</p>
<h2 style="color:var(--m);margin:6px 0 10px;font-size:clamp(22px,4vw,28px)"><?php 
    echo esc_html($of['t']);
    ?></h2>
<?php 
    if ($img) {
        ?><img src="<?php 
        echo esc_url($img);
        ?>" alt="" style="max-width:260px;width:100%;height:auto;border-radius:12px;margin:6px auto 10px;display:block"><?php 
    }
    ?>
<h3 style="margin:0 0 6px;font-size:20px"><?php 
    echo esc_html($of['p']->get_name());
    ?></h3>
<p style="margin:0 0 8px"><?php 
    if ($of['reg'] > $of['price']) {
        ?><s style="opacity:.55;margin-right:8px">৳ <?php 
        echo esc_html(bijf_n($of['reg']));
        ?></s><?php 
    }
    ?><b style="font-size:28px;color:var(--cc,#c8321f)">৳ <?php 
    echo esc_html(bijf_n($of['price']));
    ?></b></p>
<p style="margin:0 0 16px"><?php 
    echo esc_html($of['d']);
    ?></p>
<form method="post" action="<?php 
    echo esc_url(admin_url('admin-post.php'));
    ?>" style="box-shadow:none;padding:0;background:none">
<input type="hidden" name="action" value="bijf_offer"><input type="hidden" name="oid" value="<?php 
    echo (int) $ord->get_id();
    ?>"><input type="hidden" name="k" value="<?php 
    echo esc_attr($ord->get_order_key());
    ?>"><input type="hidden" name="st" value="<?php 
    echo esc_attr($st);
    ?>"><?php 
    wp_nonce_field('bijf_offer_' . $ord->get_id(), '_n');
    ?>
<button class="btn" type="submit" name="d" value="yes" style="width:100%"><?php 
    echo esc_html($of['y']);
    ?></button>
<button type="submit" name="d" value="no" style="background:none;border:0;color:#666;text-decoration:underline;cursor:pointer;margin-top:14px;font-size:15px;width:100%;box-shadow:none"><?php 
    echo esc_html($of['n']);
    ?></button>
</form></div></div></section><footer><?php 
    echo esc_html($o['foot']);
    ?></footer></div>
<?php 
    echo bijf_purchase($ord);
    return ob_get_clean();
}
add_action('admin_post_nopriv_bijf_offer', 'bijf_offer_submit');
add_action('admin_post_bijf_offer', 'bijf_offer_submit');
function bijf_offer_submit()
{
    $oid = (int) ($_POST['oid'] ?? 0);
    $k = (string) wp_unslash($_POST['k'] ?? '');
    $st = ($_POST['st'] ?? '') === 'dn' ? 'dn' : 'up';
    $yes = ($_POST['d'] ?? '') === 'yes';
    $pg = get_option('bijf_pg', []);
    $tp = !empty($pg['thx']) && get_post_status($pg['thx']) === 'publish' ? get_permalink($pg['thx']) : home_url('/');
    $ord = function_exists('wc_get_order') ? wc_get_order($oid) : false;
    if (!$ord instanceof WC_Order || !hash_equals($ord->get_order_key(), $k) || !wp_verify_nonce(wp_unslash($_POST['_n'] ?? ''), 'bijf_offer_' . $oid)) {
        wp_safe_redirect(home_url('/'));
        exit;
    }
    $base = add_query_arg(['oid' => $oid, 'k' => $k], $tp);
    $next = $base;
    $cr = $ord->get_date_created();
    if (!$ord->get_meta('_bijf_' . $st) && $cr && time() - $cr->getTimestamp() <= 3600) {
        $of = bijf_off($st);
        $ok = false;
        if ($yes && $of) {
            try {
                $ord->add_product($of['p'], 1, ['subtotal' => $of['price'], 'total' => $of['price']]);
                $ord->calculate_totals();
                $ord->add_order_note(($st === 'up' ? 'আপসেল' : 'ডাউনসেল') . ' গৃহীত: ' . $of['p']->get_name() . ' — ৳' . $of['price']);
                $ord->update_meta_data('_bijf_' . $st . '_pid', $of['p']->get_id());
                $ord->update_meta_data('_bijf_' . $st . '_val', $of['price']);
                $ok = true;
            } catch (Throwable $e) {
                update_option('bijf_err', bijf_stamp() . ' — অফার যোগ হয়নি: ' . $e->getMessage(), false);
            }
        }
        $ord->update_meta_data('_bijf_' . $st, $ok ? 'yes' : 'no');
        $ord->save();
        if ($ok) {
            if (function_exists('wc_reduce_stock_levels')) {
                try {
                    wc_reduce_stock_levels($ord->get_id());
                } catch (Throwable $e) {
                }
            }
            bijf_ev($st . '_yes');
            bijf_ev($st . '_rev', (int) round($of['price']));
            bijf_notify($ord, $st);
            if (bijf_srv_send($ord, [(string) $of['p']->get_id()], 1, 'bijf_' . $ord->get_id() . '_' . $st, (float) $of['price'], '')) {
                $ord->update_meta_data('_bijf_srv_' . $st, 1);
            }
            $ord->save();
        }
    }
    if ($st === 'up' && $ord->get_meta('_bijf_up') !== 'yes' && !$ord->get_meta('_bijf_dn') && bijf_off('dn')) {
        $next = add_query_arg('st', 'dn', $base);
    }
    wp_safe_redirect($next);
    exit;
}
function bijf_purchase_x($ord)
{
    $h = '';
    foreach (['up', 'dn'] as $s) {
        if ($ord->get_meta('_bijf_' . $s) === 'yes' && !$ord->get_meta('_bijf_tr_' . $s)) {
            $t = bijf_tk();
            if (!bijf_trk_active($t)) {
                return '';
            }
            $ord->update_meta_data('_bijf_tr_' . $s, 1);
            $ord->save();
            $h .= bijf_fire($ord, [(string) $ord->get_meta('_bijf_' . $s . '_pid')], 1, 'bijf_' . $ord->get_id() . '_' . $s, (float) $ord->get_meta('_bijf_' . $s . '_val'), '_bijf_srv_' . $s);
        }
    }
    return $h;
}
function bijf_fire($ord, $ids, $q, $eid, $v, $sk = '_bijf_srv')
{
    $t = bijf_tk();
    if (!bijf_trk_active($t)) {
        return '';
    }
    if ($t['sst'] && !$ord->get_meta($sk)) {
        if ($t['fb'] && $t['tok']) {
            bijf_capi($t, $ord, $ids, $q, $eid, $v);
        }
        if ($t['ga'] && $t['gsec']) {
            bijf_gamp($t, $ids, $q, $eid, $v);
        }
    }
    return '<script>window.bijfT&&bijfT("Purchase",' . wp_json_encode(['v' => $v, 'ids' => $ids, 'q' => $q]) . ',' . wp_json_encode($eid) . ');</script>';
}
