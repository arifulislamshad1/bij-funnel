<?php
/**
 * বীজ ফানেল — অ্যাডমিন সেটিংস পেজ
 */
if (!defined('ABSPATH')) {
    exit;
}

/* ---------- প্রথমবার সেটআপ: প্রোডাক্ট + ৩টি পেজ ---------- */
add_action('admin_init', function () {
    if (get_option('bijf_ready') || !class_exists('WC_Product_Simple')) {
        return;
    }
    $p = new WC_Product_Simple();
    $p->set_name('৬ সবজির বীজ কম্বো প্যাক');
    $p->set_regular_price('450');
    $p->set_sale_price('299');
    $p->set_status('publish');
    $p->set_short_description('টমেটো, হাইব্রিড/কালো/সবুজ মরিচ, শসা ও বেগুনের বীজ — মোট ৮৮টি।');
    $pid = $p->save();
    update_option('bijf_pid', $pid);
    $pg = [];
    foreach (['land' => ['বীজ কম্বো', '[bijf_landing]'], 'chk' => ['অর্ডার করুন', '[bijf_checkout]'], 'thx' => ['ধন্যবাদ', '[bijf_thanks]']] as $k => $v) {
        $pg[$k] = wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_title' => $v[0], 'post_content' => $v[1], 'page_template' => '']);
    }
    update_option('bijf_pg', $pg);
    update_option('bijf_ready', 1);
});
add_action('admin_notices', function () {
    if (!class_exists('WooCommerce') && current_user_can('manage_options')) {
        echo '<div class="notice notice-error"><p><b>বীজ ফানেল:</b> WooCommerce ইনস্টল ও Activate করুন।</p></div>';
    }
});
/* ---------- অ্যাডমিন সেটিংস ---------- */
add_action('admin_menu', function () {
    add_menu_page('বীজ ফানেল', 'বীজ ফানেল', 'manage_options', 'bijf', 'bijf_set', 'dashicons-carrot', 26);
});
add_action('admin_init', function () {
    register_setting('bijf_g', 'bijf_o', ['sanitize_callback' => 'bijf_san']);
});
add_action('admin_enqueue_scripts', function ($h) {
    if ($h != 'toplevel_page_bijf') {
        return;
    }
    wp_enqueue_style('wp-color-picker');
    wp_enqueue_media();
    wp_enqueue_style('bijf-admin', BIJF_URL . 'assets/admin.css', [], filemtime(BIJF_DIR . 'assets/admin.css'));
    wp_enqueue_script('bijf-admin', BIJF_URL . 'assets/admin.js', ['jquery', 'wp-color-picker', 'jquery-ui-sortable'], filemtime(BIJF_DIR . 'assets/admin.js'), true);
    $prods = [];
    foreach (bijf_ui_products() as $p) {
        $prods[] = [(int) $p['id'], $p['label']];
    }
    wp_localize_script('bijf-admin', 'BIJF', ['ajax' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce('bijf_ui'), 'themes' => bijf_ui_themes(), 'spacing' => bijf_ui_spacing(), 'products' => $prods]);
});
/* সেভ করার সময় ইনপুট পরিষ্কার করা। কোনো ফিল্ড ফর্মে না এলে আগের সেভ করা মানই থাকে (ডিফল্টে রিসেট হয় না) */
function bijf_san($in)
{
    delete_option('bijf_err');
    /* ল্যান্ডিং পেজের মূল প্রোডাক্ট (সেটিংস → পণ্য ও লেখা → "কোন প্রোডাক্টের ল্যান্ডিং পেজ?") */
    if (isset($_POST['bijf_main_pid']) && current_user_can('manage_options') && function_exists('wc_get_product')) {
        $np = (int) $_POST['bijf_main_pid'];
        $pp = $np > 0 ? wc_get_product($np) : false;
        if ($pp && $pp->get_status() === 'publish' && $pp->is_type('simple') && $np !== (int) get_option('bijf_pid')) {
            update_option('bijf_pid', $np);
        }
    }
    $cur = get_option('bijf_o', []);
    $o = [];
    foreach (bijf_fields() as $k => $f) {
        if (!is_array($f)) {
            continue;
        }
        $v = $in[$k] ?? ($cur[$k] ?? $f[2]);
        switch ($f[1]) {
            case 'n':
                $o[$k] = max(0, (int) bijf_en($v));
                break;
            case 'a':
                $o[$k] = sanitize_textarea_field($v);
                break;
            case 'b':
                $o[$k] = empty($v) ? 0 : 1;
                break;
            case 'i':
                $o[$k] = esc_url_raw($v);
                break;
            case 'c':
                $o[$k] = sanitize_hex_color($v) ?: $f[2];
                break;
            default:
                $x = sanitize_text_field($v);
                if (in_array($k, ['wa', 'wa_phone', 'phone'], true)) {
                    $d = preg_replace('/\D/', '', bijf_en($x));
                    $x = $d !== '' ? $d : $x; /* বাংলা সংখ্যা/স্পেস/ড্যাশ সরিয়ে শুধু ইংরেজি সংখ্যা */
                } elseif (in_array($k, ['fb_px', 'tt_px'], true)) {
                    $x = preg_replace('/[^A-Za-z0-9]/', '', bijf_en($x));
                } elseif (in_array($k, ['fb_tok', 'ga_sec', 'tg_token', 'wa_key', 'fb_test', 'ga4', 'gtm_id'], true)) {
                    $x = preg_replace('/\s+/', '', $x);
                }
                $o[$k] = $x;
        }
    }
    if (!empty($_POST['bijf_wiz_done'])) {
        update_option('bijf_wiz', 1, false);
    }
    return $o;
}
/* মূল পেজ: নতুন UI (includes/admin-ui.php) */
function bijf_set()
{
    if (!current_user_can('manage_options')) {
        return;
    }
    bijf_ui_render();
}

/* ---------- হোম পেজ: সাইটের মূল ঠিকানা খুললেই ফানেল পেজ (v5.4) ---------- */
function bijf_home_sync()
{
    $o = bijf_opt();
    $pg = get_option('bijf_pg', []);
    $id = (int) ($pg['land'] ?? 0);
    if (!$id || get_post_status($id) !== 'publish') {
        return;
    }
    if (!empty($o['home_on'])) {
        if (get_option('show_on_front') !== 'page' || (int) get_option('page_on_front') !== $id) {
            /* আগের হোম পেজ সেটিং একবারই সেভ রাখা হয়, যাতে বন্ধ করলে ফিরিয়ে দেওয়া যায় */
            if (get_option('bijf_home_prev') === false) {
                update_option('bijf_home_prev', ['s' => (string) get_option('show_on_front'), 'p' => (int) get_option('page_on_front')], false);
            }
            update_option('show_on_front', 'page');
            update_option('page_on_front', $id);
        }
    } else {
        $pv = get_option('bijf_home_prev');
        if (is_array($pv) && (int) get_option('page_on_front') === $id) {
            update_option('show_on_front', $pv['s'] ?: 'posts');
            update_option('page_on_front', (int) $pv['p']);
        }
        delete_option('bijf_home_prev');
    }
}
add_action('admin_init', function () {
    if (get_option('bijf_hv') !== '1' && get_option('bijf_ready')) {
        bijf_home_sync();
        update_option('bijf_hv', '1');
    }
}, 50);
add_action('update_option_bijf_o', 'bijf_home_sync');
add_action('add_option_bijf_o', 'bijf_home_sync');
