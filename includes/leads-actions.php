<?php
/**
 * বীজ ফানেল — অসম্পূর্ণ অর্ডারে অ্যাডমিন অ্যাকশন
 *   ✏️ এডিট      — নাম/ফোন/ঠিকানা/প্যাক/পরিমাণ/এলাকা বদলানো
 *   📤 Purchase  — অর্ডার তৈরি না করেই Facebook-এ Purchase ইভেন্ট পাঠানো
 *   ✅ অ্যাপ্রুভ   — WooCommerce-এ আসল অর্ডার তৈরি (ও Purchase পাঠানো)
 */
if (!defined('ABSPATH')) {
    exit;
}

/* লিডের প্যাক/পরিমাণ/এলাকা থেকে দাম ও ডেলিভারি হিসাব (ফানেলের অর্ডারের নিয়মেই) */
function bijf_lead_calc($r)
{
    $pks = bijf_packs();
    $qty = max(1, min(5, (int) $r->qty));
    $pk = null;
    $pi = -1;
    if ($pks) {
        $pi = (int) $r->pack;
        if (!isset($pks[$pi])) {
            $pi = 0;
        }
        $pk = $pks[$pi];
        $p = $pk['p'];
        $unit = (float) $pk['price'];
    } else {
        $p = bijf_prod();
        $unit = $p ? (float) $p->get_price() : 0.0;
    }
    $sub = $unit * $qty;
    $ship = bijf_ship($r->zone === 'out', $sub, $pk, false);
    return ['p' => $p, 'pk' => $pk, 'pi' => $pi, 'unit' => $unit, 'qty' => $qty, 'sub' => $sub, 'ship' => (float) $ship, 'total' => $sub + $ship];
}
function bijf_lead_get($id)
{
    global $wpdb;
    return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bijf_leads WHERE id=%d", (int) $id));
}
function bijf_lead_flash($ok, $msg)
{
    set_transient('bijf_lf_' . get_current_user_id(), [(bool) $ok, (string) $msg], 120);
}

/* ---------- ✅ অ্যাপ্রুভ → WooCommerce অর্ডার ---------- */
function bijf_lead_approve($id, $send = true)
{
    global $wpdb;
    $r = bijf_lead_get($id);
    if (!$r) {
        return [false, 'রেকর্ড পাওয়া যায়নি।'];
    }
    if (!class_exists('WooCommerce')) {
        return [false, 'WooCommerce চালু নেই।'];
    }
    if ($r->status === 'converted' && (int) $r->order_id > 0) {
        return [false, 'এটা আগেই অর্ডার হয়েছে (#' . bijf_bn($r->order_id) . ')।'];
    }
    if (trim((string) $r->name) === '' || trim((string) $r->address) === '') {
        return [false, 'নাম ও ঠিকানা ফাঁকা — আগে ✏️ এডিট করে পূরণ করুন।'];
    }
    $c = bijf_lead_calc($r);
    if (!$c['p'] || !$c['p']->is_purchasable()) {
        return [false, 'প্রোডাক্ট পাওয়া যায়নি বা কেনার যোগ্য নয় — সেটিংসে প্রোডাক্ট/প্যাক দেখুন।'];
    }
    if (!bijf_lock('la' . (int) $r->id)) {
        return [false, 'একই সময়ে আরেকটি অ্যাপ্রুভ চলছে — একটু পরে দেখুন।'];
    }
    register_shutdown_function('bijf_unlock', 'la' . (int) $r->id);
    $o = bijf_opt();
    try {
        $ord = wc_create_order(['status' => 'pending']);
        if (is_wp_error($ord)) {
            throw new Exception($ord->get_error_message());
        }
        if ($c['pk']) {
            $ord->add_product($c['p'], $c['qty'], ['subtotal' => $c['unit'] * $c['qty'], 'total' => $c['unit'] * $c['qty']]);
        } else {
            $ord->add_product($c['p'], $c['qty']);
        }
        $ord->calculate_totals();
        $out = $r->zone === 'out';
        $sh = new WC_Order_Item_Shipping();
        $sh->set_method_title('ডেলিভারি — ' . ($c['ship'] > 0 ? ($out ? 'ঢাকার বাইরে' : 'ঢাকার ভেতর') : 'ফ্রি'));
        $sh->set_total((string) $c['ship']);
        $ord->add_item($sh);
        $city = $r->city !== '' ? $r->city : ($out ? '' : 'ঢাকা');
        $a = ['first_name' => $r->name, 'phone' => $r->phone, 'address_1' => $r->address, 'city' => $city, 'country' => 'BD'];
        $ord->set_address($a, 'billing');
        $ord->set_address($a, 'shipping');
        $ord->set_payment_method('cod');
        $ord->set_payment_method_title('ক্যাশ অন ডেলিভারি');
        if ($r->ip !== '') {
            $ord->set_customer_ip_address($r->ip);
        }
        $ord->update_meta_data('_bijf_funnel', 1);
        $ord->update_meta_data('_bijf_lead', (int) $r->id);
        $ord->update_meta_data('_bijf_ua', (string) $r->ua);
        $ord->update_meta_data('_bijf_fbp', (string) $r->fbp);
        $ord->update_meta_data('_bijf_fbc', (string) $r->fbc);
        $ord->update_meta_data('_bijf_xid', (string) $r->xid);
        $ord->update_meta_data('_bijf_url', $r->url !== '' ? $r->url : bijf_pg('land'));
        $ord->update_meta_data('_bijf_src', 'অসম্পূর্ণ অর্ডার (অ্যাডমিন অ্যাপ্রুভ)');
        $ord->add_order_note('অসম্পূর্ণ অর্ডার #' . $r->id . ' থেকে অ্যাডমিন অ্যাপ্রুভ করে তৈরি।');
        $ord->calculate_totals();
        $ord->save();
        if (empty($o['mail'])) {
            add_filter('pre_wp_mail', '__return_false', 99999);
        }
        try {
            $ord->update_status('processing', 'অসম্পূর্ণ অর্ডার অ্যাপ্রুভ');
        } catch (Throwable $e2) {
            $ord->set_status('processing');
            $ord->save();
        }
        remove_filter('pre_wp_mail', '__return_false', 99999);
    } catch (Throwable $e) {
        update_option('bijf_err', bijf_stamp() . ' — লিড অ্যাপ্রুভ ব্যর্থ: ' . $e->getMessage(), false);
        return [false, 'অর্ডার তৈরি হয়নি: ' . $e->getMessage()];
    }
    $oid = $ord->get_id();
    $now = bijf_date('Y-m-d H:i:s');
    $wpdb->update($wpdb->prefix . 'bijf_leads', ['status' => 'converted', 'order_id' => $oid, 'updated' => $now], ['id' => $r->id]);
    bijf_ev('order');
    bijf_ev('rev', (int) round((float) $ord->get_total()));
    $msg = 'অ্যাপ্রুভ হয়েছে — WooCommerce অর্ডার #' . bijf_bn($oid) . ' তৈরি।';
    $psent = (int) $r->psent;
    if ($psent > 0) {
        /* Purchase আগেই গেছে — এখন আবার পাঠালে বিজ্ঞাপনে দ্বিগুণ বিক্রি দেখাত */
        $ord->update_meta_data('_bijf_srv', 1);
        $ord->update_meta_data('_bijf_tracked', time());
        $ord->update_meta_data('_bijf_lead_eid', 'bijf_lp_' . (int) $r->id);
        $ord->save();
        $msg .= ' Purchase আগেই পাঠানো ছিল, তাই আবার পাঠানো হয়নি।';
    } elseif ($send) {
        $t = bijf_tk();
        if ($t['on'] && $t['sst'] && (($t['fb'] && $t['tok']) || ($t['ga'] && $t['gsec']))) {
            bijf_force(true);
            $ord->update_meta_data('_bijf_tracked', time());
            bijf_track_submit($ord, $r->url !== '' ? $r->url : bijf_pg('land'));
            $wpdb->update($wpdb->prefix . 'bijf_leads', ['psent' => time()], ['id' => $r->id]);
            $msg .= ' Purchase ইভেন্ট পাঠানো হচ্ছে (ট্র্যাকিং লগে দেখুন)।';
        } else {
            $msg .= ' (সার্ভার-সাইড ট্র্যাকিং বন্ধ বা টোকেন/সিক্রেট নেই, তাই Purchase যায়নি।)';
        }
    }
    return [true, $msg];
}

/* ---------- 📤 অর্ডার ছাড়াই শুধু Purchase ইভেন্ট (Facebook CAPI) ---------- */
function bijf_lead_purchase($id)
{
    global $wpdb;
    $r = bijf_lead_get($id);
    if (!$r) {
        return [false, 'রেকর্ড পাওয়া যায়নি।'];
    }
    if ($r->status === 'converted') {
        return [false, 'এটা আগেই অর্ডার হয়েছে — অর্ডারের Purchase ইতিমধ্যে গেছে।'];
    }
    if ((int) $r->psent > 0) {
        return [false, 'Purchase আগেই পাঠানো হয়েছে (' . bijf_bn(bijf_date('d/m h:i A', (int) $r->psent)) . ')। দ্বিগুণ গণনা এড়াতে আবার পাঠানো হয়নি।'];
    }
    $t = bijf_tk();
    if (!$t['on'] || $t['fb'] === '' || $t['tok'] === '') {
        return [false, 'Facebook Pixel ID বা Access Token সেট করা নেই (সেটিংস → ট্র্যাকিং)।'];
    }
    $c = bijf_lead_calc($r);
    if ($c['total'] <= 0) {
        return [false, 'মোট দাম ০ — প্রোডাক্ট/প্যাক দেখুন।'];
    }
    $h = function ($s) {
        return hash('sha256', mb_strtolower(trim((string) $s)));
    };
    $p88 = bijf_phone88($r->phone);
    $ud = ['client_user_agent' => $r->ua !== '' ? $r->ua : 'Mozilla/5.0 (compatible; BijFunnel-Admin)', 'country' => [$h('bd')], 'ph' => [$h($p88)], 'external_id' => [$h($p88)]];
    if ($r->ip !== '') {
        $ud['client_ip_address'] = $r->ip;
    }
    if ($r->xid !== '') {
        $ud['external_id'][] = $h($r->xid);
    }
    foreach (['fbp', 'fbc'] as $k) {
        if ($r->$k !== '') {
            $ud[$k] = $r->$k;
        }
    }
    $nm = preg_split('/\s+/u', trim((string) $r->name), 2);
    if (!empty($nm[0])) {
        $ud['fn'] = [$h($nm[0])];
    }
    if (!empty($nm[1])) {
        $ud['ln'] = [$h($nm[1])];
    }
    $ct = bijf_city_norm($r->city !== '' ? $r->city : ($r->zone === 'out' ? '' : 'ঢাকা'));
    if ($ct !== '') {
        $ud['ct'] = [$h($ct)];
    }
    $pid = (string) $c['p']->get_id();
    $eid = 'bijf_lp_' . (int) $r->id;
    $e = ['event_name' => 'Purchase', 'event_time' => time(), 'event_id' => $eid, 'event_source_url' => bijf_abs_url($r->url), 'action_source' => 'website', 'user_data' => $ud, 'custom_data' => ['currency' => 'BDT', 'value' => $c['total'], 'content_ids' => [$pid], 'content_type' => 'product', 'num_items' => $c['qty'], 'order_id' => 'L' . (int) $r->id, 'contents' => [['id' => $pid, 'quantity' => $c['qty'], 'item_price' => round($c['unit'], 2)]]]];
    $ok = bijf_cpost($t, $e);
    if ($ok) {
        $wpdb->update($wpdb->prefix . 'bijf_leads', ['psent' => time(), 'updated' => bijf_date('Y-m-d H:i:s')], ['id' => $r->id]);
        $w = ($r->fbp === '' && $r->fbc === '') ? ' ⚠️ এই লিডে fbp/fbc/IP সেভ নেই (v6.3-এর আগের লিড) — Facebook শুধু ফোন/নাম/শহর দিয়ে মেলাবে, বিজ্ঞাপনের সাথে যুক্ত নাও হতে পারে।' : '';
        return [true, 'Purchase ইভেন্ট Facebook-এ পাঠানো হয়েছে (৳' . bijf_bn(round($c['total'])) . ', event_id ' . $eid . ')।' . $w];
    }
    return [false, 'Facebook ইভেন্ট নেয়নি — ট্র্যাকিং লগে কারণ দেখুন।'];
}

/* ---------- ✏️ এডিট ফর্ম সেভ (এবং সেভের পর অ্যাপ্রুভ/Purchase) ---------- */
add_action('admin_post_bijf_lead_save', function () {
    if (!current_user_can('manage_options')) {
        wp_die('অনুমতি নেই');
    }
    $id = (int) ($_POST['id'] ?? 0);
    check_admin_referer('bijf_lead_edit_' . $id);
    global $wpdb;
    $t = $wpdb->prefix . 'bijf_leads';
    $back = admin_url('admin.php?page=bijf-leads');
    $r = bijf_lead_get($id);
    if (!$r) {
        bijf_lead_flash(false, 'রেকর্ড পাওয়া যায়নি।');
        wp_safe_redirect($back);
        exit;
    }
    $edit = add_query_arg('edit', $id, $back);
    if ($r->status !== 'converted') {
        $ph = bijf_ph(wp_unslash($_POST['phone'] ?? ''));
        if (!preg_match('/^01[3-9][0-9]{8}$/', $ph)) {
            bijf_lead_flash(false, 'ফোন নম্বর ঠিক নয় (০১XXXXXXXXX)।');
            wp_safe_redirect($edit);
            exit;
        }
        if ((int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$t} WHERE phone=%s AND id<>%d", $ph, $id)) > 0) {
            bijf_lead_flash(false, 'এই ফোন নম্বরে আরেকটি রেকর্ড আছে।');
            wp_safe_redirect($edit);
            exit;
        }
        $pks = bijf_packs();
        $pack = $pks ? max(0, min(count($pks) - 1, (int) ($_POST['pack'] ?? 0))) : -1;
        $wpdb->update($t, ['name' => mb_substr(sanitize_text_field(wp_unslash($_POST['name'] ?? '')), 0, 100), 'phone' => $ph, 'address' => mb_substr(sanitize_textarea_field(wp_unslash($_POST['address'] ?? '')), 0, 300), 'city' => mb_substr(sanitize_text_field(wp_unslash($_POST['city'] ?? '')), 0, 80), 'qty' => max(1, min(5, (int) ($_POST['qty'] ?? 1))), 'zone' => ($_POST['zone'] ?? '') === 'out' ? 'out' : 'in', 'pack' => $pack, 'updated' => bijf_date('Y-m-d H:i:s')], ['id' => $id]);
    }
    $go = sanitize_key($_POST['go'] ?? 'save');
    if ($go === 'approve') {
        list($ok, $msg) = bijf_lead_approve($id, !empty($_POST['send_purchase']));
        bijf_lead_flash($ok, $msg);
        wp_safe_redirect($ok ? $back . '&s=converted' : $edit);
        exit;
    }
    if ($go === 'purchase') {
        list($ok, $msg) = bijf_lead_purchase($id);
        bijf_lead_flash($ok, $msg);
        wp_safe_redirect($edit);
        exit;
    }
    bijf_lead_flash(true, 'সেভ হয়েছে।');
    wp_safe_redirect($edit);
    exit;
});
