<?php
/**
 * বীজ ফানেল — ফানেল টেমপ্লেট, CSS, শর্টকোড, অর্ডার সাবমিট, থ্যাংক-ইউ
 */
if (!defined('ABSPATH')) {
    exit;
}

/* ---------- থিম ছাড়া ফুল-উইডথ টেমপ্লেট ---------- */
function bijf_is_funnel()
{
    if (!is_singular('page')) {
        return false;
    }
    $c = get_post_field('post_content', get_queried_object_id());
    foreach (['bijf_page', 'bijf_landing', 'bijf_checkout', 'bijf_thanks'] as $x) {
        if (has_shortcode($c, $x)) {
            return true;
        }
    }
    return false;
}
add_filter('template_include', function ($t) {
    if (!bijf_is_funnel()) {
        return $t;
    }
    if (!defined('DONOTCACHEPAGE')) {
        define('DONOTCACHEPAGE', true);
    }
    do_action('litespeed_control_set_nocache', 'bijf-funnel');
    /* ইমোজি ডিটেকশন স্ক্রিপ্ট/স্টাইল লাগে না — আধুনিক ব্রাউজারে ইমোজি নিজেই দেখায় */
    remove_action('wp_head', 'print_emoji_detection_script', 7);
    remove_action('wp_print_styles', 'print_emoji_styles');
    remove_action('wp_enqueue_scripts', 'wp_enqueue_emoji_styles');
    nocache_headers();
    return BIJF_DIR . 'templates/funnel.php';
}, 99);
add_action('wp_enqueue_scripts', function () {
    if (!bijf_is_funnel()) {
        return;
    }
    global $wp_styles;
    $d = [get_template_directory_uri(), get_stylesheet_directory_uri()];
    if ($wp_styles) {
        foreach ($wp_styles->registered as $h => $st) {
            foreach ($d as $x) {
                if (!empty($st->src) && is_string($st->src) && strpos($st->src, $x) === 0) {
                    wp_dequeue_style($h);
                }
            }
        }
    }
    foreach (apply_filters('bijf_dequeue_styles', ['global-styles', 'wp-block-library', 'wp-block-library-theme', 'classic-theme-styles', 'wc-blocks-style', 'wc-blocks-vendors-style', 'woocommerce-layout', 'woocommerce-smallscreen', 'woocommerce-general', 'woocommerce-blocktheme', 'brands-styles']) as $h) {
        wp_dequeue_style($h);
    }
}, 9999);
/* পেজের ভাষা বাংলা — <html lang> ঠিক থাকলে স্ক্রিন রিডার ও ব্রাউজার সঠিক উচ্চারণ/অনুবাদ দেয় (বদলাতে: bijf_html_lang ফিল্টার) */
add_filter('language_attributes', function ($out) {
    if (!bijf_is_funnel()) {
        return $out;
    }
    $l = esc_attr((string) apply_filters('bijf_html_lang', 'bn-BD'));
    if ($l === '') {
        return $out;
    }
    return preg_match('/lang="[^"]*"/', $out) ? preg_replace('/lang="[^"]*"/', 'lang="' . $l . '"', $out, 1) : trim($out . ' lang="' . $l . '"');
});
/* WooCommerce ব্লক CSS পেজের শেষে (ফুটারে) লোড হয় — ফানেলে ব্লক নেই, তাই বাদ */
add_action('wp_footer', function () {
    if (!bijf_is_funnel()) {
        return;
    }
    foreach (apply_filters('bijf_dequeue_footer_styles', ['wc-blocks-style', 'wc-blocks-vendors-style']) as $h) {
        wp_dequeue_style($h);
    }
}, 5);
/* ---------- পরীক্ষামূলক: jQuery দেরিতে লোড (সেটিংস → ট্র্যাকিং → গতি; ডিফল্ট বন্ধ) ----------
 * শুধু ফানেল পেজে jQuery এবং যেসব স্ক্রিপ্ট jQuery-র উপর নির্ভর করে তাতে `defer` বসে (ক্রম ঠিক থাকে)।
 * নিরাপত্তা: jQuery-নির্ভর কোনো স্ক্রিপ্টের সাথে "after" ইনলাইন কোড জোড়া থাকলে (jquery-core-এর noConflict বাদে) কিছুই ডিফার করা হয় না। */
function bijf_jq_family()
{
    static $f = null;
    if ($f !== null) {
        return $f;
    }
    $f = [];
    $w = wp_scripts();
    $uses = function ($h, $seen = []) use (&$uses, $w) {
        if (in_array($h, ['jquery', 'jquery-core', 'jquery-migrate'], true)) {
            return true;
        }
        if (isset($seen[$h]) || empty($w->registered[$h])) {
            return false;
        }
        $seen[$h] = 1;
        foreach ((array) $w->registered[$h]->deps as $d) {
            if ($uses($d, $seen)) {
                return true;
            }
        }
        return false;
    };
    foreach (array_keys($w->registered) as $h) {
        if ($uses($h)) {
            $f[$h] = 1;
        }
    }
    foreach (array_keys($f) as $h) {
        $after = $w->get_data($h, 'after');
        if ($h !== 'jquery-core' && !empty($after) && array_filter((array) $after)) {
            return $f = [];
        }
    }
    return $f;
}
add_filter('script_loader_tag', function ($tag, $h) {
    static $on = null;
    if ($on === null) {
        $on = !is_admin() && !empty(bijf_opt()['jq_defer']) && bijf_is_funnel();
    }
    if (!$on || !is_string($tag) || preg_match('/\s(defer|async)[\s=>]/', $tag)) {
        return $tag;
    }
    $f = bijf_jq_family();
    return isset($f[$h]) ? preg_replace('/<script\s/', '<script defer ', $tag, 1) : $tag;
}, 20, 2);
add_action('phpmailer_init', function ($m) {
    if ($m->Mailer === 'mail' && !function_exists('mail')) {
        $m->isSMTP();
        $m->Host = '127.0.0.1';
        $m->Port = 25;
        $m->SMTPAuth = false;
        $m->SMTPAutoTLS = false;
        $m->SMTPSecure = '';
        $m->Timeout = 3;
    }
}, 9999);
/* ---------- ডিজাইন ---------- */
/* ফন্ট লিংক: <head>-এ আগে বসে (ব্রাউজার আগেই ডাউনলোড শুরু করে); শুধু যে ওজনগুলো ব্যবহার হয় সেগুলো (Hind ৪০০/৬০০/৭০০, Noto Serif ৮০০) */
function bijf_font_links()
{
    static $done = false;
    if ($done) {
        return '';
    }
    $done = true;
    $u = 'https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;600;700&family=Noto+Serif+Bengali:wght@800&display=swap';
    return '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>'
        . '<link rel="preload" as="style" href="' . esc_url($u) . '" onload="this.onload=null;this.rel=\'stylesheet\'">'
        . '<noscript><link rel="stylesheet" href="' . esc_url($u) . '"></noscript>' . "\n";
}
add_action('wp_head', function () {
    if (bijf_is_funnel()) {
        echo bijf_font_links();
    }
}, 1);

function bijf_css()
{
    static $d = 0;
    if ($d++) {
        return '';
    }
    $o = bijf_opt();
    ob_start();
    ?>
<?php echo bijf_font_links(); ?>
<style>
html{scroll-behavior:smooth}
.bf{--m:<?php 
    echo esc_attr($o['cm']);
    ?>;--a:<?php 
    echo esc_attr($o['ca']);
    ?>;--c:<?php 
    echo esc_attr($o['cc']);
    ?>;--b:<?php 
    echo esc_attr($o['cb']);
    ?>;--t:<?php 
    echo esc_attr($o['ct']);
    ?>;--pad:<?php 
    echo (int) $o['pad'];
    ?>px;--hp:<?php 
    echo (int) $o['hpad'];
    ?>px;--gap:<?php 
    echo (int) $o['gap'];
    ?>px;--w:<?php 
    echo (int) $o['w'];
    ?>px;--r:<?php 
    echo (int) $o['r'];
    ?>px;
font:<?php 
    echo (int) $o['fs'];
    ?>px/1.7 'Hind Siliguri',system-ui,sans-serif;color:var(--t);background:var(--b);overflow-x:hidden;-webkit-text-size-adjust:100%;width:100%}
.bf,.bf *{box-sizing:border-box}.bf h1,.bf h2,.bf h3{font-family:'Noto Serif Bengali','Hind Siliguri',serif;line-height:1.3;margin:0;font-weight:800}.bf p{margin:0}.bf img{max-width:100%;display:block}.bf a{color:inherit}
.bf .w{width:100%;max-width:var(--w);margin:0 auto;padding:0 clamp(16px,4vw,28px)}.bf section{padding:var(--pad) 0}
.bf .btn{display:inline-flex;align-items:center;justify-content:center;min-height:54px;padding:0 34px;border-radius:999px;border:0;background:var(--a);color:#1a1405;font:700 18px 'Hind Siliguri',sans-serif;text-decoration:none;cursor:pointer;box-shadow:0 8px 20px #0003;transition:transform .15s}
.bf .btn:hover{transform:translateY(-2px)}.bf :focus-visible{outline:3px solid var(--c);outline-offset:2px}
.bf .nav{position:sticky;top:0;z-index:50;background:#fffffff0;backdrop-filter:blur(8px);border-bottom:1px solid #0001}.bf .nav .w{display:flex;justify-content:space-between;align-items:center;height:62px}
.bf .nav b{font:800 20px 'Noto Serif Bengali',serif;color:var(--m)}.bf .nav a.c{background:var(--m);color:#fff;text-decoration:none;padding:8px 18px;border-radius:999px;font-weight:600;font-size:15px}
.bf .hero{background:radial-gradient(1200px 500px at 85% 0,#ffffff1c,transparent),linear-gradient(155deg,var(--m),#000 230%);color:#fff;padding:var(--hp) 0;position:relative}
.bf .hero .w{display:grid;grid-template-columns:1.05fr .95fr;gap:40px;align-items:center}
.bf .pill{display:flex;flex-wrap:wrap;gap:8px 10px;margin-bottom:18px}.bf .pill span{display:inline-flex;align-items:baseline;gap:3px;background:var(--a);color:#1a1405;padding:6px 16px 8px;border-radius:12px;font:700 clamp(17px,4.8vw,21px)/1.25 'Hind Siliguri',sans-serif;box-shadow:0 6px 16px #0004}.bf .pill span:nth-child(even){background:#fff;color:var(--m)}.bf .pill b{font:800 1.55em/1 'Noto Serif Bengali','Hind Siliguri',serif;margin:0 0 0 3px}
.bf .hero h1{font-size:clamp(29px,5vw,52px)}.bf .hero .lead{margin:16px 0 26px;font-size:clamp(16px,2.2vw,19px);opacity:.88;max-width:34em}
.bf .acts{display:flex;gap:16px;align-items:center;flex-wrap:wrap}.bf .acts .pr{font-size:15px;line-height:1.3}.bf .acts .pr b{display:block;font:800 30px 'Noto Serif Bengali',serif;color:var(--a)}.bf .acts .pr s{opacity:.6}
.bf .col{position:relative;height:clamp(290px,40vw,430px)}.bf .col figure{position:absolute;margin:0;width:46%;background:#fff;padding:8px;border-radius:18px;box-shadow:0 22px 40px #0006}.bf .col img{border-radius:12px;width:100%;height:auto}
.bf .col .c1{left:0;top:12%;transform:rotate(-7deg)}.bf .col .c2{left:27%;top:0;transform:rotate(3deg);z-index:2}.bf .col .c3{right:0;top:24%;transform:rotate(8deg)}
.bf .sale{position:absolute;left:4%;bottom:0;z-index:3;width:104px;height:104px;border-radius:50%;background:var(--a);color:#1a1405;display:flex;flex-direction:column;align-items:center;justify-content:center;font-weight:700;font-size:13px;line-height:1.2;text-align:center;box-shadow:0 10px 24px #0005;transform:rotate(-10deg)}.bf .sale b{font:800 22px 'Noto Serif Bengali',serif}
.bf .ts{background:#fff;border-bottom:1px solid #0001;padding:18px 0}.bf .ts .w{display:grid;grid-template-columns:repeat(4,1fr);gap:12px}.bf .ts div{display:flex;gap:10px;align-items:center;font-weight:600;font-size:15px;line-height:1.3}.bf .ts i{font-style:normal;font-size:26px}
.bf .ttl{text-align:center;font-size:clamp(25px,4vw,36px);color:var(--m)}.bf .sub{text-align:center;opacity:.7;margin:8px 0 38px}
.bf .grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,270px),1fr));gap:var(--gap)}
.bf .card{background:#fff;border-radius:var(--r);overflow:hidden;box-shadow:0 10px 30px #0e3b2516;border:1px solid #0000000d;transition:transform .2s}.bf .card:hover{transform:translateY(-4px)}
.bf .ph{position:relative;aspect-ratio:1/1;background:linear-gradient(#fff,#f1efe2);padding:14px;display:flex;align-items:center;justify-content:center;font-size:56px}.bf .ph img{width:100%;height:100%;object-fit:contain;border-radius:10px}
.bf .cnt{position:absolute;right:12px;top:12px;background:var(--m);color:var(--a)!important;font:700 13px/1.4 'Hind Siliguri',sans-serif!important;padding:3px 13px;border-radius:999px}
.bf .card .t{padding:6px 20px 22px}.bf .card h3{font-size:18px;color:var(--m)}.bf .card p{font-size:14.5px;opacity:.75;margin-top:4px}
.bf .tot{text-align:center;margin-top:32px;font-weight:700;font-size:19px;color:var(--m)}
.bf .ben{background:#fff}.bf .ben ul{list-style:none;margin:0 auto;padding:0;max-width:900px;display:grid;grid-template-columns:1fr 1fr;gap:20px 44px}
.bf .ben li{padding-left:42px;position:relative;font-size:15.5px}.bf .ben li:before{content:"✓";position:absolute;left:0;top:2px;width:28px;height:28px;border-radius:50%;background:var(--m);color:var(--a);text-align:center;line-height:28px;font-size:14px}.bf .ben b{display:block;font-size:17px;color:var(--m)}
.bf .ord{background:linear-gradient(160deg,var(--m),#000 250%);color:#fff}.bf .ord .ttl{color:#fff}.bf .two{display:grid;grid-template-columns:1.15fr .85fr;gap:28px;align-items:start}
.bf form,.bf .box{background:#fff;color:var(--t);padding:clamp(20px,3vw,32px);border-radius:var(--r);box-shadow:0 20px 50px #0005}.bf .sum{position:sticky;top:86px}
.bf label{display:block;font-weight:600;font-size:15px;margin:14px 0 5px}.bf .f2{display:grid;grid-template-columns:1fr 1fr;gap:0 14px}
.bf input,.bf textarea,.bf select{width:100%;min-height:50px;padding:12px 14px;border:2px solid #0002;border-radius:12px;font:16px 'Hind Siliguri',sans-serif;background:#fffef9;color:var(--t)}.bf input:focus,.bf textarea:focus,.bf select:focus{border-color:var(--m);outline:0}
.bf form .btn{width:100%;margin-top:20px;background:var(--c);color:#fff;font-size:19px}.bf form .btn[disabled]{opacity:.6}
.bf .row{display:flex;justify-content:space-between;gap:12px;padding:10px 0;border-bottom:1px dashed #0002}.bf .row.g{font-weight:800;font-size:20px;color:var(--m);border:0}
.bf .tr{text-align:center;font-size:13.5px;opacity:.7;margin-top:14px}.bf .hp{position:absolute;left:-9999px;height:0;overflow:hidden}.bf .msg{padding:12px 16px;border-radius:10px;margin-bottom:6px;font-weight:600;background:#fde7e4;color:#9a2418}
.bf .done{text-align:center}.bf .done .e{font-size:58px}
.bf details{background:#fff;border:1px solid #0001;border-radius:14px;padding:16px 22px;margin:0 auto 12px;max-width:800px;box-shadow:0 4px 14px #0e3b250d}.bf summary{font-weight:600;cursor:pointer}.bf details p{margin-top:10px;opacity:.75}
.bf footer{background:#000;color:#fff;text-align:center;padding:26px 16px;font-size:14.5px;opacity:.92}
.bf .mb{position:fixed;left:0;right:0;bottom:0;z-index:60;display:none;gap:12px;align-items:center;justify-content:space-between;padding:10px 16px calc(10px + env(safe-area-inset-bottom));background:#fff;box-shadow:0 -8px 24px #0003}.bf .mb b{font:800 22px 'Noto Serif Bengali',serif;color:var(--m)}.bf .mb .btn{min-height:46px;padding:0 24px;font-size:16px;background:var(--c);color:#fff}
@media(max-width:980px){.bf .pill{justify-content:center}.bf .svt.h{margin-left:auto;margin-right:auto}.bf .hero .w,.bf .two{grid-template-columns:1fr}.bf .sum{position:static;order:-1}.bf .hero{text-align:center}.bf .acts,.bf .hero .lead{justify-content:center;margin-left:auto;margin-right:auto}.bf .col{max-width:480px;margin:6px auto 0;width:100%}.bf .ts .w{grid-template-columns:1fr 1fr}}
@media(max-width:760px){.bf{padding-bottom:78px}.bf section{padding:calc(var(--pad)*.7) 0}.bf .ben ul,.bf .f2{grid-template-columns:1fr}.bf .mb:not(.hide){display:flex}.bf .nav a.c{padding:7px 14px}.bf .sale{width:88px;height:88px;font-size:11px}.bf .sale b{font-size:18px}.bf .grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}.bf .ph{padding:8px}.bf .cnt{right:7px;top:7px;font-size:11.5px!important;padding:1px 9px}.bf .card .t{padding:2px 12px 14px}.bf .card h3{font-size:15px;line-height:1.35}.bf .card p{font-size:12.5px;line-height:1.5}.bf .tot{font-size:16px}}
.bf .ol{list-style:none;counter-reset:s;margin:12px 0 0;padding:0;text-align:left}.bf .ol li{counter-increment:s;padding:8px 0 8px 44px;position:relative}.bf .ol li:before{content:counter(s);position:absolute;left:0;top:7px;width:30px;height:30px;border-radius:50%;background:var(--m);color:var(--a);text-align:center;line-height:30px;font-weight:700}
@media(prefers-reduced-motion:reduce){.bf *{transition:none!important}html{scroll-behavior:auto}}
.bf{-webkit-text-size-adjust:100%;text-size-adjust:100%;overflow-x:clip}.bf a,.bf button,.bf input,.bf select,.bf label,.bf summary{touch-action:manipulation;-webkit-tap-highlight-color:transparent}.bf .btn{max-width:100%;text-align:center}.bf h1,.bf h2,.bf h3,.bf p,.bf li{overflow-wrap:anywhere}
@media(max-width:380px){.bf .btn{padding:0 20px;font-size:16px}.bf .nav b{font-size:17px}.bf .nav a.c{padding:6px 11px;font-size:13px}.bf .hero h1{font-size:26px}.bf .mb{padding-left:10px;padding-right:10px;gap:8px}.bf .mb b{font-size:19px}}
.bf .bump{display:block;margin:18px 0 4px;padding:14px 16px;border:2px dashed var(--a);background:#fff8e6;border-radius:calc(var(--r)*.7);cursor:pointer;font-weight:400}.bf .bump input{width:auto;margin:0 8px 0 0;transform:scale(1.25);accent-color:var(--cc,#c8321f)}.bf .bump b{font-size:16px;color:var(--cc,#c8321f)}.bf .bump .bd{display:flex;gap:12px;align-items:center;margin-top:8px}.bf .bump img{width:64px;height:64px;object-fit:cover;border-radius:8px;flex:none}.bf .bump p{margin:0;font-size:14.5px}.bf .bump s{opacity:.55;margin-right:6px}.bf .pk{border:0;padding:0;margin:14px 0 4px}.bf .pk legend{font-weight:700;margin-bottom:8px;padding:0}.bf .pko{display:flex;align-items:center;gap:10px;padding:12px 14px;border:2px solid #ddd;border-radius:12px;margin:0 0 8px;cursor:pointer;background:#fff;font-weight:400}.bf .pko:has(input:checked){border-color:var(--cc,#176b40);background:#f0faf4}.bf .pko input{width:auto;margin:0;transform:scale(1.2)}.bf .pkl{flex:1;display:flex;flex-direction:column}.bf .pkl em{font-style:normal;font-size:12px;color:#fff;background:var(--cc,#c8321f);border-radius:999px;padding:1px 8px;align-self:flex-start;margin-top:3px}.bf .pkl small{font-size:12px;color:#176b40;margin-top:2px}.bf .pkp{font-weight:700;white-space:nowrap}.bf .pkp s{opacity:.5;font-weight:400;margin-right:6px}.bf .cpn{margin:14px 0 4px}.bf .cpn a{color:var(--cc,#176b40);font-weight:600;text-decoration:underline}.bf #cpb{display:flex;gap:8px;margin-top:8px}.bf #cpb input{flex:1;margin:0}.bf #cpb button{padding:0 18px;border:0;border-radius:10px;background:#176b40;color:#fff;cursor:pointer;font-weight:700}
.bf .fd{display:inline-block;margin-top:8px;background:#fff;color:#076a34;font:700 14px 'Hind Siliguri',sans-serif;padding:3px 14px;border-radius:999px;box-shadow:0 4px 12px #0003}.bf .acts .pr .fd{display:block;width:max-content}
.bf .mbp{line-height:1.15}.bf .mb small{display:block;font:700 12.5px 'Hind Siliguri',sans-serif;color:#0a7a3d}.bf .sale small{font-size:10px;font-weight:600;line-height:1.1}
.bf .xp{border:0;padding:0;margin:16px 0 4px}.bf .xp legend{font-weight:700;margin-bottom:8px;padding:0}.bf .xpo{margin:0 0 8px}.bf .xpo .pko{margin:0}.bf .xpo img{width:48px;height:48px;object-fit:cover;border-radius:8px;flex:none}.bf .xpo .xq{width:auto;min-height:40px;padding:4px 10px;margin:6px 0 0 36px}

.bf #sfh{opacity:1;color:#0f5c33!important}.bf .cmb{max-width:900px;margin:0 auto 34px;background:#fff;border:2px solid var(--a);border-radius:calc(var(--r) + 2px);padding:clamp(14px,3vw,24px);box-shadow:0 12px 30px #0e3b2518}.bf .cl{list-style:none;margin:0;padding:0;display:grid;grid-template-columns:1fr 1fr;gap:6px 36px}
.bf .cl li{display:flex;align-items:center;gap:10px;padding:8px 0;min-width:0}.bf .cl img{width:48px;height:48px;flex:none;object-fit:cover;border-radius:50%;border:2px solid var(--a);background:#f1efe2}.bf .cl .cn{font:700 clamp(16.5px,4.3vw,19px)/1.3 'Hind Siliguri',sans-serif;color:var(--t)}.bf .cl .cd{flex:1;min-width:10px;border-bottom:2px dotted #00000040;align-self:flex-end;margin-bottom:9px}
.bf .cl .cq{flex:none;background:var(--m);color:#fff;border-radius:999px;padding:3px 14px 5px;font:700 15px/1.3 'Hind Siliguri',sans-serif}.bf .cl .cq b{font:800 1.3em/1 'Noto Serif Bengali','Hind Siliguri',serif;color:var(--a);margin-right:1px}
.bf .cmt{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-top:12px;background:var(--m);color:#fff;border-radius:calc(var(--r)*.8);padding:12px 18px;font:700 clamp(17px,4.6vw,20px)/1.3 'Hind Siliguri',sans-serif}.bf .cmt b{font:800 1.6em/1 'Noto Serif Bengali','Hind Siliguri',serif;color:var(--a);margin-right:2px}
.bf .svt{background:#ecf8f0;border:1.5px solid #0a7a3d66;border-radius:14px;color:#0b5a30;overflow:hidden;text-align:left;max-width:460px;margin:0 0 18px}.bf .svt.h{background:#ffffff24;border-color:#ffffff70;color:#fff;-webkit-backdrop-filter:blur(4px);backdrop-filter:blur(4px)}
.bf .svb{display:flex;align-items:center;gap:10px;width:100%;min-height:46px;padding:6px 14px;margin:0;border:0;background:none;color:inherit;font:700 16px/1.25 'Hind Siliguri',sans-serif;cursor:pointer;text-align:left}.bf .svl{flex:1}.bf .svr{font-size:14.5px;white-space:nowrap}.bf .svr b{font:800 19px 'Noto Serif Bengali','Hind Siliguri',serif;color:#0a7a3d}.bf .svt.h .svr b{color:var(--a)}.bf .svc{font-size:15px;transition:transform .2s}.bf .svt.open .svc{transform:rotate(180deg)}
.bf .svp{padding:2px 14px 12px;font-size:15px;border-top:1px dashed #ffffff66}.bf .svt:not(.h) .svp{border-top-color:#0a7a3d55}.bf .svp div{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:6px 0}.bf .svp s{opacity:.7;margin-right:6px}.bf .svp em{font-style:normal;font-weight:700;background:var(--a);color:#1a1405;border-radius:999px;padding:0 10px;font-size:13px}.bf .svp .tt{font-weight:800;font-size:17px;border-top:1px solid #ffffff55;margin-top:2px;padding-top:9px}.bf .svt:not(.h) .svp .tt{border-top-color:#0a7a3d44}
@media(max-width:760px){.bf .cl{grid-template-columns:1fr}.bf .cl img{width:44px;height:44px}}
/* ===== হিরো: গাঢ় সবুজ + সোনালি আভা + হালকা বিন্দুর টেক্সচার ===== */
.bf .hero.ho:before{content:"";position:absolute;inset:0;pointer-events:none;background:radial-gradient(520px 320px at 88% 18%,#e9c46a2e,transparent 70%),radial-gradient(#ffffff12 1px,transparent 1.6px) 0 0/22px 22px}
.bf .hero.ho .w{position:relative}
/* ===== অফার টিকিট ===== */
.bf .offer{width:100%;max-width:540px;margin:0 0 24px;filter:drop-shadow(0 16px 20px #00000040)}
.bf .oc{display:grid;grid-template-columns:1.25fr 1fr;border-radius:22px;overflow:hidden;text-align:left;-webkit-mask:radial-gradient(circle 11px at 55.55% 0,#0000 97%,#000) top/100% 51% no-repeat,radial-gradient(circle 11px at 55.55% 100%,#0000 97%,#000) bottom/100% 51% no-repeat;mask:radial-gradient(circle 11px at 55.55% 0,#0000 97%,#000) top/100% 51% no-repeat,radial-gradient(circle 11px at 55.55% 100%,#0000 97%,#000) bottom/100% 51% no-repeat}
.bf .ofl{background:linear-gradient(#fffdf6,#f7efd9);color:var(--m);padding:clamp(14px,3.6vw,20px) clamp(14px,3.6vw,22px) clamp(14px,3.6vw,20px);display:flex;flex-direction:column;align-items:flex-start;gap:6px;min-width:0}
.bf .oft{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
.bf .ofk{font:700 12.5px/1 'Hind Siliguri',sans-serif;font-style:normal;letter-spacing:.3px;color:#7a5600;background:#e9c46a55;border-radius:999px;padding:5px 11px 6px}
.bf .ofw{font:600 14px/1 'Hind Siliguri',sans-serif;color:#0e3b2599}
.bf .ofm{display:flex;align-items:baseline;gap:5px;white-space:nowrap}
.bf .ofm i{font:600 clamp(14px,3.8vw,17px)/1 'Hind Siliguri',sans-serif;font-style:normal;color:#0e3b25b3}
.bf .ofm b{font:800 clamp(44px,13vw,66px)/1 'Noto Serif Bengali','Hind Siliguri',serif;color:var(--m);letter-spacing:-1.5px}
.bf .ofr{position:relative;background:linear-gradient(160deg,#f0cf75,#d4a43a);color:#0e3b25;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:8px;text-align:center;padding:14px 10px;min-width:0}
.bf .ofr:before{content:"";position:absolute;left:-1px;top:16px;bottom:16px;border-left:2px dashed #0e3b2540}
.bf .oic{flex:none;width:clamp(40px,10.5vw,48px);height:clamp(40px,10.5vw,48px);padding:9px;border-radius:50%;background:var(--m);fill:none;stroke:#f0cf75;stroke-width:1.7;stroke-linejoin:round;stroke-linecap:round;box-shadow:0 6px 12px -4px #0e3b2599}
.bf .oic circle{fill:#f0cf75;stroke:none}
.bf .ot{display:flex;flex-direction:column;line-height:1.1;min-width:0}
.bf .ot small{font:700 clamp(13.5px,3.6vw,16px)/1.25 'Hind Siliguri',sans-serif;color:#0e3b25cc}
.bf .ot strong{font:800 clamp(28px,8vw,38px)/1.1 'Noto Serif Bengali','Hind Siliguri',serif;color:var(--m)}
.bf .offer.solo .oc{grid-template-columns:1fr;-webkit-mask:none;mask:none}
@media(min-width:981px){.bf .offer{margin-left:0}}
@media(max-width:980px){.bf .offer{margin-left:auto;margin-right:auto}}
/* ===== হিরোর বাকি অংশ শান্ত ===== */
.bf .hero.ho .pill{gap:8px}.bf .hero.ho .pill span,.bf .hero.ho .pill span:nth-child(even){background:#ffffff14;color:#fff;border:1px solid #ffffff3d;box-shadow:none;padding:4px 14px 6px;font-size:clamp(14px,3.8vw,16px);font-weight:600;border-radius:999px}.bf .hero.ho .pill b{font-size:1.25em;color:#f0cf75}
.bf .hero.ho .lead{opacity:.82}
.bf .hero.ho .svt.h{background:transparent;border-color:#ffffff40;backdrop-filter:none;-webkit-backdrop-filter:none}.bf .hero.ho .svb{min-height:42px;font-size:15px}
.bf .hero.ho .acts .pr{display:none}
.bf .acts .btn{min-height:60px;padding:0 38px;font-size:19px;background:linear-gradient(#e9c46a,#c9972b);box-shadow:0 12px 24px -8px #000a,0 1px 0 #fff6 inset}
.bf .acts .btn:after{content:"→";margin-left:10px;font-size:1.15em;transition:transform .2s}.bf .acts .btn:hover:after{transform:translateX(4px)}
.bf .cn{display:flex;flex-wrap:wrap;gap:6px 18px;margin-top:14px;font:600 14.5px/1.3 'Hind Siliguri',sans-serif;color:#ffffffcc}
.bf .cn span:before{content:"✓";display:inline-block;margin-right:6px;color:#f0cf75;font-weight:800}
.bf .col:before{content:"";position:absolute;inset:6% 4% 2%;border-radius:50%;background:radial-gradient(closest-side,#e9c46a40,transparent);z-index:0}
.bf .col figure{z-index:1}.bf .col .c2{z-index:2}
.bf .mb{box-shadow:0 -1px 0 #0e3b2514,0 -10px 28px #0002}.bf .mb small{font-size:13px;font-weight:700;color:#0a7a3d}
@media(max-width:980px){.bf .cn{justify-content:center}}
@media(max-width:760px){.bf .hero{padding-top:calc(var(--hp)*.6)}.bf .acts{flex-direction:column;align-items:stretch}.bf .acts .btn{width:100%}}
@media(max-width:350px){.bf .oc{grid-template-columns:1fr;-webkit-mask:none;mask:none}.bf .ofr:before{display:none}.bf .ofr{flex-direction:row;padding:12px}}

.bf .vid{margin:22px auto 6px;max-width:720px}.bf .vid h3{text-align:center;margin:0 0 12px;font-size:clamp(18px,3.4vw,22px)}.bf .vbox{position:relative;aspect-ratio:16/9;background:#000;border-radius:16px;overflow:hidden;cursor:pointer;box-shadow:0 8px 24px rgba(0,0,0,.18)}.bf .vbox img,.bf .vbox iframe{position:absolute;inset:0;width:100%;height:100%;border:0;object-fit:cover}.bf .vpl{position:absolute;left:50%;top:50%;width:68px;height:48px;margin:-24px 0 0 -34px;background:#f00;border-radius:14px}.bf .vpl:after{content:"";position:absolute;left:27px;top:14px;border-left:18px solid #fff;border-top:10px solid transparent;border-bottom:10px solid transparent}

/* ================= v7.7 ডিজাইন লেয়ার — আগের ক্লাস/আইডি একই, শুধু চেহারা নতুন ================= */
.bf{--gold:#e9c46a;--gold2:#c9972b;--leaf:#176b40;--line:#0e3b2520;--sh1:0 1px 2px #0e3b2512,0 10px 28px -10px #0e3b2530;--sh2:0 2px 6px #0e3b2512,0 28px 56px -20px #0e3b2555}
.bf ::selection{background:var(--gold);color:#1a1405}
/* --- নেভ --- */
.bf .nav{background:#fffffff2;border-bottom:1px solid var(--line)}
.bf .nav b{letter-spacing:-.2px}
.bf .nav a.c{display:inline-flex;align-items:center;gap:6px;background:var(--m);box-shadow:0 6px 14px -6px var(--m);transition:transform .15s}
.bf .nav a.c:hover{transform:translateY(-1px)}
/* --- হিরো --- */
.bf .hero{background:radial-gradient(900px 460px at 92% -8%,#e9c46a38,transparent 62%),radial-gradient(620px 420px at -8% 108%,#38b27a30,transparent 62%),linear-gradient(168deg,color-mix(in srgb,var(--m) 86%,#2f9e6a),var(--m) 58%,#000 270%);padding-bottom:calc(var(--hp) + 44px);overflow:hidden}
.bf .hero:after{content:"";position:absolute;right:-90px;bottom:-110px;width:360px;height:360px;border-radius:50%;border:1.5px solid #ffffff1c;box-shadow:0 0 0 38px #ffffff08,0 0 0 78px #ffffff05;pointer-events:none}
.bf .hero h1{font-size:clamp(30px,5.2vw,54px);letter-spacing:-.4px;text-wrap:balance;text-shadow:0 2px 18px #0004}
.bf .hero .lead{opacity:.86}
.bf .hero.ho .pill span{backdrop-filter:blur(6px);-webkit-backdrop-filter:blur(6px)}
.bf .oc{box-shadow:inset 0 0 0 1px #ffffff55}
.bf .ofm b{background:linear-gradient(180deg,var(--m),color-mix(in srgb,var(--m) 70%,#2f9e6a));-webkit-background-clip:text;background-clip:text;color:transparent}
.bf .acts .btn{position:relative;overflow:hidden;isolation:isolate;animation:bfpulse 2.6s ease-in-out infinite}
.bf .acts .btn:before,.bf form .btn:before{content:"";position:absolute;inset:0 auto 0 -60%;width:45%;background:linear-gradient(100deg,transparent,#ffffff66,transparent);transform:skewX(-18deg);animation:bfshine 3.4s ease-in-out infinite;z-index:-1}
.bf .cn span:before{content:"✓";display:inline-grid;place-items:center;width:18px;height:18px;border-radius:50%;background:#f0cf7533;font-size:11px}
.bf .col figure{padding:7px 7px 24px;border-radius:14px;animation:bffloat 6s ease-in-out infinite}
.bf .col .c2{animation-delay:-2s}.bf .col .c3{animation-delay:-4s}
.bf .col img{border-radius:9px}
.bf .sale{background:radial-gradient(circle at 30% 25%,#ffe9a6,var(--gold) 55%,var(--gold2));border:2px dashed #1a140555;outline:3px solid var(--gold);outline-offset:-1px}
/* --- ট্রাস্ট স্ট্রিপ: হিরোর উপর ভাসমান কার্ড --- */
.bf .ts{background:transparent;border:0;padding:0;margin-top:-52px;position:relative;z-index:5}
.bf .ts .w{background:#fff;border-radius:calc(var(--r) + 6px);box-shadow:var(--sh2);padding:18px clamp(14px,3vw,26px);border:1px solid #0e3b2512;grid-template-columns:repeat(auto-fit,minmax(170px,1fr))}
.bf .ts div{gap:12px;font-size:14.5px;color:var(--m)}
.bf .ts i{flex:none;width:44px;height:44px;border-radius:14px;display:grid;place-items:center;font-size:22px;background:linear-gradient(145deg,#fbf2d6,#f2e2ae);box-shadow:inset 0 0 0 1px #c9972b33}
/* --- সেকশন শিরোনাম --- */
.bf section{position:relative}
.bf .ttl{letter-spacing:-.3px;text-wrap:balance}
.bf .ttl:after{content:"";display:block;width:72px;height:5px;border-radius:5px;margin:14px auto 0;background:linear-gradient(90deg,var(--gold2),var(--gold) 60%,#f6e3a1)}
.bf .ord .ttl:after{background:linear-gradient(90deg,var(--gold),#fff6)}
.bf .sub{margin:14px auto 40px;max-width:36em;font-size:16.5px}
/* --- কম্বো তালিকা --- */
.bf .cmb{border:0;background:#fff;box-shadow:var(--sh2);position:relative;border-radius:calc(var(--r) + 8px)}
.bf .cmb:before{content:"";position:absolute;inset:0;border-radius:inherit;padding:2px;background:linear-gradient(140deg,var(--gold),#fff0 38%,#fff0 62%,var(--gold2));-webkit-mask:linear-gradient(#000 0 0) content-box,linear-gradient(#000 0 0);-webkit-mask-composite:xor;mask-composite:exclude;pointer-events:none}
.bf .cl li{border-bottom:1px dashed #0e3b2514;padding:9px 0}.bf .cl li:nth-last-child(-n+2){border-bottom:0}
.bf .cl img{box-shadow:0 4px 10px -4px #0e3b2566}
.bf .cmt{background:linear-gradient(120deg,var(--m),color-mix(in srgb,var(--m) 75%,#2f9e6a));box-shadow:0 10px 22px -10px var(--m)}
/* --- বীজের কার্ড --- */
.bf .card{border:1px solid #0e3b2514;box-shadow:var(--sh1);transition:transform .25s,box-shadow .25s}
.bf .card:hover{transform:translateY(-6px);box-shadow:var(--sh2)}
.bf .ph{background:radial-gradient(circle at 50% 38%,#fff,#f4efdc 78%)}
.bf .ph img{transition:transform .5s}.bf .card:hover .ph img{transform:scale(1.06) rotate(-1.5deg)}
.bf .cnt{background:linear-gradient(135deg,var(--m),color-mix(in srgb,var(--m) 72%,#2f9e6a));box-shadow:0 6px 12px -4px #0e3b2566}
.bf .card h3{font-size:19px}
.bf .tot{display:flex;flex-wrap:wrap;justify-content:center;gap:6px 14px;background:#fff;border:1px dashed var(--gold2);border-radius:999px;width:max-content;max-width:100%;margin:34px auto 0;padding:12px 26px;box-shadow:var(--sh1)}
/* --- সুবিধা --- */
.bf .ben{background:linear-gradient(#fff,#f7f3e3)}
.bf .ben ul{gap:16px}
.bf .ben li{background:#fff;border:1px solid #0e3b2514;border-radius:calc(var(--r) + 2px);padding:18px 18px 18px 70px;box-shadow:var(--sh1);transition:transform .2s}
.bf .ben li:hover{transform:translateY(-3px)}
.bf .ben li:before{left:18px;top:18px;width:36px;height:36px;line-height:36px;font-size:16px;background:linear-gradient(135deg,var(--m),color-mix(in srgb,var(--m) 70%,#2f9e6a));box-shadow:0 6px 12px -4px var(--m)}
/* --- অর্ডার সেকশন --- */
.bf .ord{background:radial-gradient(800px 420px at 100% 0,#e9c46a2e,transparent 62%),radial-gradient(#ffffff10 1px,transparent 1.6px) 0 0/24px 24px,linear-gradient(165deg,color-mix(in srgb,var(--m) 88%,#2f9e6a),var(--m) 60%,#000 280%)}
.bf form,.bf .box{box-shadow:0 30px 60px -24px #000a,0 0 0 1px #ffffff22;border-radius:calc(var(--r) + 8px)}
.bf .stp{display:flex;align-items:center;gap:10px;margin:26px 0 2px;font:700 16.5px/1.3 'Hind Siliguri',sans-serif;color:var(--m)}
.bf .stp.s1{margin-top:0}
.bf .stp i{flex:none;width:30px;height:30px;border-radius:50%;display:grid;place-items:center;font:800 15px/1 'Noto Serif Bengali','Hind Siliguri',serif;font-style:normal;background:var(--m);color:var(--gold);box-shadow:0 0 0 4px #e9c46a44}
.bf .stp:after{content:"";flex:1;height:2px;border-radius:2px;background:repeating-linear-gradient(90deg,#0e3b2533 0 6px,transparent 6px 11px)}
.bf label{font-size:14.5px;color:#2a3a31;margin:12px 0 5px}
.bf input,.bf textarea,.bf select{border:1.5px solid #0e3b2526;border-radius:14px;background:#fffefb;transition:border-color .15s,box-shadow .15s,background .15s}
.bf input:hover,.bf textarea:hover,.bf select:hover{border-color:#0e3b2559}
.bf input:focus,.bf textarea:focus,.bf select:focus{border-color:var(--m);box-shadow:0 0 0 4px #e9c46a66;background:#fff}
.bf select{appearance:none;-webkit-appearance:none;background:#fffefb url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='14' height='9' viewBox='0 0 14 9'%3E%3Cpath d='M1.5 1.5 7 7l5.5-5.5' fill='none' stroke='%230e3b25' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E") no-repeat right 14px center;padding-right:38px}
.bf .pko{border:1.5px solid #0e3b2526;border-radius:14px;padding:13px 14px;transition:border-color .15s,background .15s,box-shadow .15s}
.bf .pko:hover{border-color:#0e3b2566}
.bf .pko input{accent-color:var(--leaf)}
.bf .pko:has(input:checked){border-color:var(--leaf);background:linear-gradient(135deg,#f2fbf5,#e8f6ee);box-shadow:0 0 0 3px #176b4026}
.bf .pkl b{font-size:16px}
.bf .pkl em{background:linear-gradient(135deg,#e0412c,var(--cc,#c8321f));font-weight:700}
.bf .xp legend{font-size:15px;color:var(--m)}.bf .pk legend{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}
.bf .bump{background:linear-gradient(135deg,#fff9e8,#fff2cc);border:2px dashed var(--gold2);transition:box-shadow .2s}
.bf .bump:hover{box-shadow:0 10px 22px -12px #c9972b}
.bf .adc button{border-radius:12px;transition:background .15s}.bf .adc button:hover{background:#e6f4ec}
/* সাবমিট বাটন */
.bf form .btn{position:relative;overflow:hidden;isolation:isolate;min-height:60px;font-size:20px;background:linear-gradient(180deg,color-mix(in srgb,var(--c) 82%,#fff),var(--c) 55%,color-mix(in srgb,var(--c) 82%,#000));box-shadow:0 14px 26px -10px var(--c),0 1px 0 #ffffff55 inset;animation:bfpulse 2.6s ease-in-out infinite}
.bf form .btn:after{content:"→";margin-left:10px;transition:transform .2s}.bf form .btn:hover:after{transform:translateX(4px)}
.bf form .btn[disabled]{animation:none}.bf form .btn[disabled]:after{content:""}
.bf .tr{font-size:13.5px;opacity:.78}
.bf .asr{list-style:none;margin:14px 0 0;padding:0;display:grid;grid-template-columns:repeat(3,1fr);gap:8px}
.bf .asr li{display:flex;flex-direction:column;align-items:center;gap:4px;text-align:center;font:600 12.5px/1.3 'Hind Siliguri',sans-serif;color:#1f4a33;background:#f1f8f3;border:1px solid #176b402b;border-radius:12px;padding:10px 6px}
.bf .asr li span{font-size:20px;line-height:1}
/* সারাংশ — রসিদের মতো */
.bf .sum{border-top:6px solid var(--gold);position:sticky;top:84px;background:#fff linear-gradient(#fff,#fff)}
.bf .sum h3{display:flex;align-items:center;gap:8px}
.bf .sum .row{font-size:15.5px}
.bf .sum .row.g{background:linear-gradient(90deg,#fbf2d6,#fff0);margin:6px -14px 0;padding:12px 14px;border-radius:12px;font-size:22px}
.bf .sum .row.g b{font-family:'Noto Serif Bengali',serif}
.bf #sfh:not(:empty){background:#e9f7ee;border-radius:10px;padding:8px 12px;margin-top:10px}
/* --- FAQ --- */
.bf details{border:1px solid #0e3b2518;border-radius:16px;box-shadow:var(--sh1);transition:border-color .2s,box-shadow .2s}
.bf details[open]{border-color:var(--gold2);box-shadow:var(--sh2)}
.bf summary{list-style:none;display:flex;align-items:center;justify-content:space-between;gap:14px;font-size:16.5px;color:var(--m)}
.bf summary::-webkit-details-marker{display:none}
.bf summary:after{content:"+";flex:none;width:30px;height:30px;border-radius:50%;display:grid;place-items:center;font:700 20px/1 'Hind Siliguri',sans-serif;background:#f3ecd3;color:var(--m);transition:transform .25s,background .2s}
.bf details[open] summary:after{transform:rotate(45deg);background:var(--gold)}
.bf details p{opacity:.8;border-top:1px dashed #0e3b2522;padding-top:12px}
/* --- শেষ CTA ব্যান্ড --- */
.bf .fin{padding:0 0 var(--pad)}
.bf .fin .w{position:relative;overflow:hidden;text-align:center;color:#fff;border-radius:calc(var(--r) + 14px);padding:clamp(30px,6vw,54px) clamp(20px,5vw,48px);background:radial-gradient(500px 260px at 90% 0,#e9c46a40,transparent 65%),linear-gradient(150deg,color-mix(in srgb,var(--m) 86%,#2f9e6a),var(--m) 60%,#000 280%);box-shadow:var(--sh2);max-width:min(var(--w),calc(100% - 32px))}
.bf .fin h2{font-size:clamp(24px,4.4vw,38px);text-wrap:balance}
.bf .fin p{margin:10px auto 22px;opacity:.86;max-width:32em}
.bf .fin .btn{background:linear-gradient(#f0cf75,#c9972b);min-height:58px;font-size:19px;animation:bfpulse 2.6s ease-in-out infinite}
.bf .fin .btn:after{content:"→";margin-left:10px}
/* --- ফুটার ও মোবাইল বার --- */
.bf footer{background:linear-gradient(#0b2a1a,#000);padding:30px 16px 34px}
.bf footer a{color:var(--gold);font-weight:700;text-decoration:none}
.bf .mb{background:#fffffff5;-webkit-backdrop-filter:blur(10px);backdrop-filter:blur(10px);border-radius:20px 20px 0 0;border-top:1px solid #0e3b2514}
.bf .mb .btn{background:linear-gradient(180deg,color-mix(in srgb,var(--c) 82%,#fff),var(--c));box-shadow:0 8px 16px -8px var(--c)}
/* --- ভিডিও --- */
.bf .vbox{box-shadow:var(--sh2);border:3px solid #fff;outline:1px solid var(--line)}
.bf .vpl{transition:transform .2s}.bf .vbox:hover .vpl{transform:scale(1.08)}
/* --- ধন্যবাদ পেজ --- */
.bf .done .e{display:inline-grid;place-items:center;width:96px;height:96px;border-radius:50%;background:linear-gradient(145deg,#fbf2d6,#f2e2ae);font-size:48px;box-shadow:0 0 0 8px #e9c46a40}
/* --- স্ক্রল রিভিল (JS চালু হলেই; না চললে সবই দেখা যায়) --- */
.bf .rv{opacity:0;transform:translateY(18px);transition:opacity .6s ease,transform .6s cubic-bezier(.2,.7,.2,1);transition-delay:var(--d,0s)}
.bf .rv.in{opacity:1;transform:none}
.bf .card.rv.in:hover{transform:translateY(-6px)}
@keyframes bfpulse{0%,100%{filter:brightness(1)}50%{filter:brightness(1.07) saturate(1.08)}}
@keyframes bfshine{0%,55%{left:-60%}100%{left:130%}}
@keyframes bffloat{0%,100%{translate:0 0}50%{translate:0 -9px}}
@media(max-width:980px){.bf .hero:after{display:none}.bf .sum{position:static}}
@media(max-width:760px){.bf .ts{margin-top:-40px}.bf .ts .w{grid-template-columns:1fr 1fr;gap:12px 8px;padding:14px 12px}.bf .ts div{font-size:13px;gap:8px}.bf .ts i{width:38px;height:38px;font-size:19px;border-radius:12px}.bf .ben li{padding:16px 14px 16px 64px}.bf .ben li:before{left:14px;top:16px}.bf .tot{border-radius:18px;padding:12px 16px;font-size:15px}.bf .asr li{font-size:11.5px}.bf .sub{margin-bottom:28px}.bf .fin .w{border-radius:calc(var(--r) + 8px)}.bf .fin .btn{width:100%}.bf .cl li:nth-last-child(2){border-bottom:1px dashed #0e3b2514}}
@media(prefers-reduced-motion:reduce){.bf .acts .btn,.bf form .btn,.bf .fin .btn,.bf .col figure{animation:none}.bf .acts .btn:before,.bf form .btn:before{display:none}.bf .rv{opacity:1;transform:none;transition:none}}
/* ===== নেচারাল-বিডি স্টাইল (সেটিংস → হিরো → "সরল ডিজাইন" চালু করলে, বা লিংকে ?bijf_style=nbd) ===== */
.bf.nbd{background:#f3f8f3}
.bf.nbd .hero,.bf.nbd .hero.ho{background:#fff;color:var(--t);padding:26px 0 30px;overflow:visible;border-bottom:1px solid #0e3b251a}
.bf.nbd .hero:after,.bf.nbd .hero.ho:before,.bf.nbd .offer,.bf.nbd .svt,.bf.nbd .sale{display:none}
.bf.nbd .hero .w{grid-template-columns:1fr;gap:18px;text-align:center;max-width:720px}
.bf.nbd .hero h1{color:var(--m);font-size:clamp(26px,6vw,40px);text-shadow:none}
.bf.nbd .hero .lead{color:var(--t);opacity:.8;margin:12px auto 16px}
.bf.nbd .pill{justify-content:center}
.bf.nbd .hero.ho .pill span,.bf.nbd .hero.ho .pill span:nth-child(even){background:#e8f5ea;color:var(--m);border:0;backdrop-filter:none}
.bf.nbd .hero.ho .pill b{color:var(--m)}
.bf.nbd .acts{flex-direction:column;align-items:center;gap:12px}
.bf.nbd .hero.ho .acts .pr,.bf.nbd .acts .pr{display:block;order:-1;color:var(--t);font-size:17px;text-align:center}
.bf.nbd .acts .pr s{font-size:22px;margin-right:8px;opacity:.55}
.bf.nbd .acts .pr b{display:inline-block;font-size:clamp(40px,11vw,56px);color:#d62828;line-height:1.1}
.bf.nbd .acts .pr .fd{display:block;margin:6px auto 0;background:#e8f5ea;color:#0a7a3d;box-shadow:none}
.bf.nbd .acts .btn{width:100%;max-width:440px;border-radius:14px;background:var(--c);color:#fff;animation:none;box-shadow:0 8px 18px -8px var(--c)}
.bf.nbd .acts .btn:before,.bf.nbd .acts .btn:after{display:none}
.bf.nbd .cn{justify-content:center;color:var(--t)}.bf.nbd .cn span:before{background:#e8f5ea;color:#0a7a3d}
.bf.nbd .col{height:auto;display:grid;grid-template-columns:repeat(3,1fr);gap:10px;max-width:560px;margin:0 auto;width:100%}
.bf.nbd .col:before{display:none}
.bf.nbd .col figure{position:static;width:auto;transform:none;animation:none;padding:4px;border-radius:12px;box-shadow:0 4px 14px #0002}
.bf.nbd .ts{margin:0;background:#fff;border-bottom:1px solid #0e3b251a}
.bf.nbd .ts .w{box-shadow:none;border:0;border-radius:0;padding:14px clamp(12px,3vw,24px);background:none;grid-template-columns:repeat(auto-fit,minmax(160px,1fr))}
.bf.nbd .ts div{background:#f3f8f3;border:1px solid #cfe3d6;border-radius:12px;padding:10px 12px;color:var(--m)}
.bf.nbd .ts i{width:auto;height:auto;background:none;box-shadow:none;font-size:24px}
.bf.nbd .cmb,.bf.nbd .ben,.bf.nbd .fin,.bf.nbd section:has(details){display:none}
.bf.nbd .ttl{font-size:clamp(22px,5vw,30px)}.bf.nbd .ttl:after{display:none}
.bf.nbd .sub{margin:8px auto 22px}
.bf.nbd .grid{grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:12px}
.bf.nbd .card{border-radius:14px;text-align:center;box-shadow:0 2px 10px #0e3b2514}.bf.nbd .card:hover{transform:none}
.bf.nbd .ph{padding:8px}.bf.nbd .card .t{padding:4px 8px 12px}.bf.nbd .card h3{font-size:15px}.bf.nbd .card .t p{display:none}
.bf.nbd .tot{border-radius:14px;border-style:solid;border-color:#cfe3d6;box-shadow:none}
.bf.nbd .ord{background:#e4f1e8}.bf.nbd .ord .ttl{color:var(--m)}.bf.nbd .ord .ttl:after{display:none}.bf.nbd .ord .sub{color:var(--t)!important}
.bf.nbd .two{display:block;max-width:640px;margin:0 auto}
.bf.nbd form{display:flex;flex-direction:column;border-radius:16px;box-shadow:0 6px 24px #0e3b2522;padding:18px 16px}
.bf.nbd form .fg{display:block}.bf.nbd .g2{order:1}.bf.nbd .g1{order:2}.bf.nbd .g3{order:3}
.bf.nbd .stp{background:var(--m);color:#fff;border-radius:12px;padding:10px 14px;margin:18px 0 10px}
.bf.nbd .stp:after{display:none}.bf.nbd .stp i{background:#fff;color:var(--m);box-shadow:none}
.bf.nbd .g2 .stp{margin-top:0}
.bf.nbd form .btn{border-radius:14px;animation:none}.bf.nbd form .btn:before,.bf.nbd form .btn:after{display:none}
.bf.nbd form .sum{position:static;margin-top:14px;border:2px dashed #b9d8c3;border-top:2px dashed #b9d8c3;box-shadow:none;background:#f7fbf8;border-radius:14px;padding:14px 16px}
.bf.nbd .sum .row.g{background:#e8f5ea;border-radius:10px}
.bf.nbd .pko:has(input:checked){background:#eaf7ee}
.bf.nbd footer{background:var(--m)}
@media(max-width:980px){.bf.nbd .hero{text-align:center}}
</style><?php 
    return ob_get_clean();
}
/* ---------- একটাই পেজ: ল্যান্ডিং + চেকআউট ---------- */
foreach (['bijf_page', 'bijf_landing', 'bijf_checkout'] as $sc) {
    add_shortcode($sc, 'bijf_page');
}
add_shortcode('bijf_thanks', 'bijf_thanks');
function bijf_n($v)
{
    return bijf_bn(number_format((float) $v));
}
function bijf_nav($o)
{
    $lw = '';
    if (!empty($o['logo']) && function_exists('attachment_url_to_postid')) {
        $lid = (int) attachment_url_to_postid($o['logo']);
        $lm = $lid ? wp_get_attachment_metadata($lid) : [];
        if (!empty($lm['width']) && !empty($lm['height'])) {
            $lw = ' width="' . (int) $lm['width'] . '" height="' . (int) $lm['height'] . '"';
        }
    }
    $l = !empty($o['logo']) ? '<img src="' . esc_url($o['logo']) . '" alt="' . esc_attr($o['shop']) . '"' . $lw . ' decoding="async" style="height:38px;width:auto">' : '<b>' . esc_html($o['shop']) . '</b>';
    return '<div class="nav"><div class="w"><a href="' . esc_url(bijf_pg('land')) . '" style="text-decoration:none">' . $l . '</a><a class="c" href="tel:' . esc_attr($o['phone']) . '">📞 ' . esc_html(bijf_bn($o['phone'])) . '</a></div></div>';
}
/* ছবির লিংক → সার্ভারের ফাইল পথ (শুধু মিডিয়া লাইব্রেরি ও প্লাগইনের assets; বাইরের লিংক হলে false) */
function bijf_local_path($url)
{
    $url = preg_replace('#^https?:#i', '', (string) strtok((string) $url, '?'));
    $maps = [[preg_replace('#^https?:#i', '', BIJF_URL), BIJF_DIR]];
    $up = wp_get_upload_dir();
    if (!empty($up['baseurl']) && !empty($up['basedir'])) {
        $maps[] = [preg_replace('#^https?:#i', '', trailingslashit($up['baseurl'])), trailingslashit($up['basedir'])];
    }
    foreach ($maps as $m) {
        if (strpos($url, $m[0]) === 0) {
            $rel = rawurldecode(substr($url, strlen($m[0])));
            return strpos($rel, '..') === false ? $m[1] . ltrim($rel, '/') : false;
        }
    }
    return false;
}
/* ছবির মাপ (width/height) — ফাইল থেকে একবার পড়ে ক্যাশ করে */
function bijf_img_dims($path)
{
    if (!is_file($path)) {
        return [0, 0];
    }
    $k = 'bijf_d_' . md5($path . '|' . (int) @filemtime($path));
    $d = get_transient($k);
    if (!is_array($d)) {
        $sz = @getimagesize($path);
        $d = $sz ? [(int) $sz[0], (int) $sz[1]] : [0, 0];
        set_transient($k, $d, 30 * DAY_IN_SECONDS);
    }
    return $d;
}
/*
 * ছবি যাচাই: মিডিয়া লাইব্রেরির ফাইল মুছে/বদলে গেলে (যেমন .jpg → .webp) ভাঙা ছবি (404) না দেখিয়ে
 *  ১) একই নামের .webp/.jpg/.png খোঁজে  ২) না পেলে প্লাগইনের ডিফল্ট ছবি (নাম মিললে)  ৩) তাও না পেলে null (ছবি বাদ)
 * ফেরত: ['url'=>, 'id'=>, 'w'=>, 'h'=>] অথবা null
 */
function bijf_img_resolve($url)
{
    static $c = [];
    $url = trim((string) $url);
    if ($url === '') {
        return null;
    }
    if (array_key_exists($url, $c)) {
        return $c[$url];
    }
    $find = function ($u) {
        $id = function_exists('attachment_url_to_postid') ? (int) attachment_url_to_postid($u) : 0;
        if ($id) {
            return ['url' => $u, 'id' => $id, 'w' => 0, 'h' => 0];
        }
        $path = bijf_local_path($u);
        if ($path && is_file($path)) {
            $d = bijf_img_dims($path);
            return ['url' => $u, 'id' => 0, 'w' => $d[0], 'h' => $d[1]];
        }
        return null;
    };
    $r = $find($url);
    if (!$r && bijf_local_path($url) === false && strpos($url, '..') === false) {
        $r = ['url' => $url, 'id' => 0, 'w' => 0, 'h' => 0]; /* বাইরের/CDN লিংক — যাচাই করা যায় না, যেমন আছে তেমন */
    }
    if (!$r) {
        $q = strtok($url, '?');
        $base = preg_replace('/\.[A-Za-z0-9]+$/', '', $q);
        foreach (['webp', 'jpg', 'jpeg', 'png', 'avif'] as $ext) {
            if ($base . '.' . $ext !== $q && ($r = $find($base . '.' . $ext))) {
                break;
            }
        }
    }
    if (!$r) {
        $n = sanitize_file_name(basename(preg_replace('/\.[A-Za-z0-9]+$/', '', strtok($url, '?'))));
        $path = BIJF_DIR . 'assets/' . $n . '.webp';
        if ($n !== '' && is_file($path)) {
            $d = bijf_img_dims($path);
            $r = ['url' => BIJF_URL . 'assets/' . $n . '.webp', 'id' => 0, 'w' => $d[0], 'h' => $d[1]];
        }
    }
    return $c[$url] = $r;
}
/* ছবি: মিডিয়া লাইব্রেরির ছবি হলে ওয়ার্ডপ্রেসের ছোট সাইজ + srcset + আসল width/height (বড় আসল ফাইল পাঠানো বন্ধ — মোবাইল লোড দ্রুত)।
 * ফাইল না থাকলে খালি স্ট্রিং ফেরত দেয় (ভাঙা ছবি/404 নয়) — কলার নিজে বিকল্প (যেমন 🌱) দেখাবে। */
function bijf_img($url, $size = 'medium_large', $alt = '', $attr = [], $fb = [])
{
    $r = bijf_img_resolve($url);
    if (!$r) {
        return '';
    }
    if ($r['id'] && function_exists('wp_get_attachment_image')) {
        $h = wp_get_attachment_image($r['id'], $size, false, array_merge(['alt' => $alt, 'decoding' => 'async'], $attr));
        if ($h) {
            return $h;
        }
    }
    if (!isset($fb['width']) && !isset($attr['width']) && $r['w'] && $r['h']) {
        $fb['width'] = $r['w'];
        $fb['height'] = $r['h'];
    }
    $x = '';
    foreach (array_merge(['loading' => 'lazy', 'decoding' => 'async'], $fb, $attr) as $k => $v) {
        $x .= ' ' . $k . '="' . esc_attr($v) . '"';
    }
    return '<img src="' . esc_url($r['url']) . '" alt="' . esc_attr($alt) . '"' . $x . '>';
}
/* SEO: মেটা ডেসক্রিপশন (কোনো SEO প্লাগইন থাকলে সেটাই চলবে) */
add_action('wp_head', function () {
    if (!bijf_is_funnel() || defined('WPSEO_VERSION') || class_exists('RankMath') || defined('AIOSEO_VERSION')) {
        return;
    }
    $o = bijf_opt();
    $d = trim((string) $o['lead']);
    if ($d !== '') {
        echo '<meta name="description" content="' . esc_attr(mb_substr($d, 0, 155)) . '">' . "\n";
    }
}, 4);
/* হিরোর ট্যাগ (যেমন "৬ রকম সবজি · মোট ১০০টি বীজ") — ভাগ করে বড় রঙিন ব্যাজে, সংখ্যা আরও বড় ও মোটা অক্ষরে */
/* অফার টিকিট — বাঁয়ে ক্রিম অংশে দাম, ডানে সোনালি অংশে ফ্রি ডেলিভারি; মাঝে কুপনের মতো ছিদ্র-রেখা */
function bijf_offer($tpl, $price, $isFree, $was = 0)
{
    $txt = str_replace('{p}', bijf_n($price), (string) $tpl);
    $parts = array_values(array_filter(array_map('trim', preg_split('/[·•]/u', $txt)), 'strlen'));
    if (!$parts) {
        return '';
    }
    $l = '';
    $r = '';
    foreach ($parts as $k => $p) {
        $p = trim((string) preg_replace('/^[\p{So}\p{Cs}\x{FE0F}\x{200D}\s]+/u', '', $p)); /* ইমোজি বাদ — নিজস্ব আইকন বসে */
        if ($k > 0) {
            if ($p === '' || !$isFree && mb_strpos($p, 'ফ্রি') !== false) {
                continue;
            }
            $ic = '<svg class="oic" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6.5h11v9H3zM14 9.5h3.6l3.4 3.2v2.8H14z"/><circle cx="7.5" cy="17.5" r="1.8"/><circle cx="17.5" cy="17.5" r="1.8"/></svg>';
            if (preg_match('/^(.*?)\s*(ফ্রি)$/u', $p, $m) && $m[1] !== '') {
                $r = $ic . '<span class="ot"><small>' . esc_html($m[1]) . '</small><strong>' . esc_html($m[2]) . '</strong></span>';
            } else {
                $r = $ic . '<span class="ot"><strong>' . esc_html($p) . '</strong></span>';
            }
            continue;
        }
        $l .= '<span class="ofm">';
        foreach (preg_split('/([০-৯0-9][০-৯0-9,]*)/u', $p, -1, PREG_SPLIT_DELIM_CAPTURE) as $i => $b) {
            $l .= $i % 2 ? '<b>' . esc_html($b) . '</b>' : '<i>' . esc_html($b) . '</i>';
        }
        $l .= '</span>';
    }
    $top = '<em class="ofk">বিশেষ অফার</em>' . ($was > $price ? '<s class="ofw">৳ ' . esc_html(bijf_n($was)) . '</s>' : '');
    return '<div class="offer' . ($r === '' ? ' solo' : '') . '" role="note"><div class="oc"><div class="ofl"><div class="oft">' . $top . '</div>' . $l . '</div>' . ($r !== '' ? '<div class="ofr">' . $r . '</div>' : '') . '</div></div>';
}
function bijf_pill($tpl, $tot)
{
    $txt = str_replace('{n}', bijf_bn($tot), (string) $tpl);
    $parts = array_values(array_filter(array_map('trim', preg_split('/[·•]/u', $txt)), 'strlen'));
    if (!$parts) {
        return '';
    }
    $h = '<div class="pill">';
    foreach ($parts as $p) {
        $h .= '<span>';
        foreach (preg_split('/([০-৯0-9]+)/u', $p, -1, PREG_SPLIT_DELIM_CAPTURE) as $i => $b) {
            $h .= $i % 2 ? '<b>' . esc_html($b) . '</b>' : esc_html($b);
        }
        $h .= '</span>';
    }
    return $h . '</div>';
}
/* "কম্বো প্যাকে যা যা পাচ্ছেন" — ছবি + বড় অক্ষরের তালিকা। ফেরত: [html, মোট বীজ] */
function bijf_combo($o, $rows)
{
    $out = [];
    $tot = 0;
    foreach (bijf_rows($o['combo_list'], 2) as $i => $r) {
        $n = (int) bijf_en($r[1]);
        if ($n < 1) {
            continue;
        }
        $img = ($r[2] ?? '') !== '' ? $r[2] : ($rows[$i]['img'] ?? '');
        $out[] = [$r[0], $n, $img];
        $tot += $n;
    }
    if (!$out) {
        return ['', 0];
    }
    $h = '<div class="cmb"><ul class="cl">';
    foreach ($out as $x) {
        $im = $x[2] !== '' ? bijf_img($x[2], 'thumbnail', '', ['sizes' => '56px'], ['width' => 48, 'height' => 48]) : '';
        $h .= '<li>' . ($im !== '' ? $im : '<span aria-hidden="true" style="font-size:30px;width:48px;text-align:center">🌱</span>') . '<span class="cn">' . esc_html($x[0]) . '</span><span class="cd" aria-hidden="true"></span><span class="cq"><b>' . esc_html(bijf_bn($x[1])) . '</b>টি</span></li>';
    }
    return [$h . '</ul><div class="cmt"><span>' . esc_html(bijf_bn(count($out))) . ' রকম · সর্বমোট বীজ</span><span><b>' . esc_html(bijf_bn($tot)) . '</b>টি</span></div></div>', $tot];
}
/* ফ্রি ডেলিভারি + কত টাকা সাশ্রয় — টগল বার (ট্যাপ করলে হিসাব খোলে/বন্ধ হয়) */
function bijf_sv_html($o, $sv0, $fsa)
{
    if (empty($o['sv_on'])) {
        return '';
    }
    $din = (int) $o['d_in'];
    $dout = (int) $o['d_out'];
    $val = (int) $o['ship_val'];
    $min = (int) $o['ship_min'];
    $rows = '';
    $amt = $sv0;
    $plus = '';
    $head = '';
    if ($sv0 > 0) {
        $rows .= '<div><span>💰 দামে ছাড়</span><b>৳ ' . esc_html(bijf_n($sv0)) . '</b></div>';
    }
    if ($fsa) {
        $lbl = trim((string) $o['ship_lbl']);
        $head = $lbl !== '' ? $lbl : '🚚 ফ্রি ডেলিভারি';
        $d = $val > 0 ? $val : $din;
        if ($d > 0) {
            $amt += $d;
            $plus = $val <= 0 && $dout > $din ? '+' : '';
            $was = $val > 0 || $dout <= $din || $dout <= 0 ? '৳ ' . bijf_n($d) : 'ঢাকায় ৳ ' . bijf_n($din) . ' · বাইরে ৳ ' . bijf_n($dout);
            $rows .= '<div><span>🚚 ডেলিভারি চার্জ</span><span><s>' . esc_html($was) . '</s><em>ফ্রি</em></span></div>';
        } else {
            $rows .= '<div><span>🚚 ডেলিভারি চার্জ</span><em>ফ্রি</em></div>';
        }
    } elseif ($min > 0) {
        $head = '🚚 ৳' . bijf_n($min) . '+ অর্ডারে ডেলিভারি ফ্রি';
        $rows .= '<div><span>৳' . esc_html(bijf_n($min)) . ' বা বেশির অর্ডারে ডেলিভারি চার্জ লাগবে না</span></div>';
    } elseif ($sv0 > 0) {
        $head = '💰 আপনার সাশ্রয়';
    } else {
        return '';
    }
    if ($amt > 0 && $rows !== '') {
        $rows .= '<div class="tt"><span>মোট সাশ্রয়</span><span>৳ ' . esc_html(bijf_n($amt) . $plus) . '</span></div>';
    }
    return '<div class="svt h"><button type="button" class="svb" aria-expanded="false" aria-controls="bf-svp" data-bt="savings_toggle"><span class="svl">' . esc_html($head) . '</span>' . ($amt > 0 ? '<span class="svr">সাশ্রয় <b>৳ ' . esc_html(bijf_n($amt) . $plus) . '</b></span>' : '') . '<span class="svc" aria-hidden="true">▾</span></button><div class="svp" id="bf-svp" hidden>' . $rows . '</div></div>';
}
/* YouTube লিংক থেকে ভিডিও ID */
function bijf_yt_id($u)
{
    $u = trim((string) $u);
    if (preg_match('~(?:youtu\.be/|youtube(?:-nocookie)?\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/|v/))([A-Za-z0-9_-]{11})~', $u, $m)) {
        return $m[1];
    }
    return preg_match('/^[A-Za-z0-9_-]{11}$/', $u) ? $u : '';
}
/* ভিডিও সেকশন — প্রথমে থাম্বনেইল, পেজ লোড শেষে নিজে iframe বসে (বা ট্যাপ করলেই) */
function bijf_video($o)
{
    $id = bijf_yt_id($o['vid_url'] ?? '');
    if ($id === '') {
        return '';
    }
    $t = trim((string) $o['vid_title']);
    return '<div class="vid">' . ($t !== '' ? '<h3>' . esc_html($t) . '</h3>' : '') . '<div class="vbox" data-yt="' . esc_attr($id) . '" role="button" tabindex="0" aria-label="ভিডিও চালান"><img src="https://i.ytimg.com/vi/' . esc_attr($id) . '/hqdefault.jpg" alt="" loading="lazy" decoding="async"><span class="vpl" aria-hidden="true"></span></div></div>';
}
/* অর্ডার সারাংশ বক্স — সাধারণ স্টাইলে ফর্মের পাশে, সরল স্টাইলে ফর্মের ভেতরে (৩য় ধাপে) */
function bijf_sum_html($o, $p, $bp, $mpm)
{
    ob_start();
    ?><div class="box sum"><h3 style="margin-bottom:8px;font-size:20px"><span aria-hidden="true">🧾</span> অর্ডার সারাংশ</h3><div class="row" id="smr0"<?php echo $mpm ? ' style="display:none"' : ''; ?>><span><span id="sn"><?php 
        echo esc_html($p->get_name());
        ?></span> × <b id="sq">১</b></span><span>৳ <b id="ss"></b></span></div><?php 
        if (!empty($bp)) {
            ?><div class="row" id="sbr" style="display:none"><span><?php 
            echo esc_html($bp['p']->get_name());
            ?></span><span>৳ <b id="sbp"><?php 
            echo esc_html(bijf_bn(number_format($bp['price'])));
            ?></b></span></div><?php 
        }
        ?><div id="sxl"></div><div class="row" id="smr" style="display:none"><span>একাধিক প্রোডাক্টে ছাড়</span><span>− ৳ <b id="smd">০</b></span></div><?php 
        if (!empty($o['coupon_on'])) {
            ?><div class="row" id="scr" style="display:none"><span>কুপন ছাড়</span><span>− ৳ <b id="scd">০</b></span></div><?php 
        }
        ?><div class="row"><span>ডেলিভারি চার্জ</span><span><i id="sdt" style="font-style:normal">৳ </i><b id="sd"></b></span></div><div class="row g"><span>সর্বমোট</span><span>৳ <b id="st"></b></span></div><p id="sfh" class="tr" style="color:#176b40;font-weight:600;margin:6px 0 0"></p><p class="tr">পেমেন্ট: ক্যাশ অন ডেলিভারি</p></div><?php 
    return ob_get_clean();
}
function bijf_page()
{
    $o = bijf_opt();
    $ab = bijf_ab();
    if ($ab === 'b') {
        foreach (['title', 'lead', 'cta', 'sbtn'] as $k_) {
            if (trim((string) $o['ab_' . $k_]) !== '') {
                $o[$k_] = $o['ab_' . $k_];
            }
        }
    }
    $rows = bijf_rows($o['products'], 2);
    $tot = 0;
    foreach ($rows as $i => $r) {
        $tot += (int) bijf_en($r[1]);
        $rows[$i]['img'] = !empty($o['img' . ($i + 1)]) ? $o['img' . ($i + 1)] : $r[3] ?? '';
    }
    list($cmb, $ctot) = bijf_combo($o, $rows);
    if ($ctot > 0) {
        $tot = $ctot;
    }
    $hi = array_values(array_filter([$o['hi1'], $o['hi2'], $o['hi3']]));
    if (!$hi) {
        foreach ($rows as $r) {
            if ($r['img']) {
                $hi[] = $r['img'];
            }
        }
    }
    $p = bijf_prod();
    $pr = $p ? (float) $p->get_price() : 0;
    $rg = $p ? (float) $p->get_regular_price() : 0;
    $sv = max(0, $rg - $pr);
    $pks = bijf_packs();
    if ($pks) {
        $pr = (float) $pks[0]['price'];
        $rg = (float) $pks[0]['reg'];
        $sv = max(0, $rg - $pr);
    }
    $fsa = !empty($o['ship_free']) || $pks && $pks[0]['ship'] !== null && (float) $pks[0]['ship'] <= 0;
    $sv0 = $sv;
    if ($fsa && (int) $o['ship_val'] > 0) {
        $sv += (int) $o['ship_val'];
    }
    $fsl = $fsa ? trim((string) $o['ship_lbl']) : ((int) $o['ship_min'] > 0 ? '🚚 ৳' . bijf_n($o['ship_min']) . '+ অর্ডারে ডেলিভারি ফ্রি' : '');
    $svh = bijf_sv_html($o, $sv0, $fsa);
    $m = ['e1' => 'সেশন শেষ, পেজ রিলোড করে আবার চেষ্টা করুন।', 'e2' => 'কয়েক সেকেন্ড পর আবার চেষ্টা করুন।', 'e3' => 'অনেকবার চেষ্টা হয়েছে, কিছুক্ষণ পর আবার করুন।', 'e4' => 'নাম, ঠিকানা ও সঠিক মোবাইল নম্বর (01XXXXXXXXX) দিন।', 'e5' => 'অর্ডার জমা হয়নি, আবার চেষ্টা করুন অথবা আমাদের কল করুন।', 'e6' => 'কুপন কোডটি সঠিক নয় বা এই অর্ডারে প্রযোজ্য নয়। কুপন ছাড়া আবার চেষ্টা করুন।', 'e7' => 'দুঃখিত, এই মুহূর্তে স্টক শেষ। পরে আবার চেষ্টা করুন বা আমাদের কল করুন।', 'e8' => 'কমপক্ষে একটি প্রোডাক্টে টিক দিন।'];
    $mpm = bijf_mp_on() && bijf_mitems();
    $nbd = !empty($o['nbd_on']);
    if (isset($_GET['bijf_style'])) {
        $nbd = sanitize_key($_GET['bijf_style']) === 'nbd'; /* পরীক্ষা: ?bijf_style=nbd (সরল) বা ?bijf_style=new (নতুন) */
    }
    $g = sanitize_key($_GET['bijf'] ?? '');
    ob_start();
    echo bijf_css();
    ?>
<div class="bf<?php echo $nbd ? ' nbd' : ''; ?>" data-aj="<?php 
    echo esc_url(admin_url('admin-ajax.php'));
    ?>" data-ln="<?php 
    echo esc_attr(wp_create_nonce('bijf_js'));
    ?>" data-ld="<?php 
    echo (int) $o['lead_on'];
    ?>" data-pf="<?php 
    echo (int) $o['pf_on'];
    ?>"><?php 
    echo bijf_nav($o);
    ?>
<div class="hero<?php echo !empty($o['offer_on']) ? ' ho' : ''; ?>"><div class="w"><div><?php 
    if (!empty($o['offer_on'])) {
        echo bijf_offer($o['offer'], $pr, (bool) $fsa, $sv0 > 0 ? $rg : 0);
    }
    echo bijf_pill($o['pill'], $tot);
    ?><h1><?php 
    echo esc_html($o['title']);
    ?></h1><p class="lead"><?php 
    echo esc_html($o['lead']);
    ?></p>
<?php 
    echo $svh;
    ?><div class="acts"><a class="btn" href="#order"><?php 
    echo esc_html($o['cta']);
    ?></a><div class="pr"><?php 
    if ($sv0 > 0) {
        ?><s>৳ <?php 
        echo esc_html(bijf_n($rg));
        ?></s><?php 
    }
    ?><b>৳ <?php 
    echo esc_html(bijf_n($pr));
    ?></b><?php 
    if ($fsl !== '') {
        ?><span class="fd"><?php 
        echo esc_html($fsl);
        ?></span><?php 
    }
    ?></div></div><?php 
    if (!empty($o['offer_on'])) {
        ?><p class="cn"><span>ক্যাশ অন ডেলিভারি</span><span>সারা দেশে হোম ডেলিভারি</span></p><?php 
    }
    ?></div>
<div class="col" aria-hidden="true"><?php 
    $hn = 0;
    foreach (array_slice($hi, 0, 3) as $u) {
        $him = bijf_img($u, 'medium_large', '', ['loading' => 'eager', 'sizes' => '(max-width:980px) 45vw, 240px'] + ($hn === 0 ? ['fetchpriority' => 'high'] : []));
        if ($him === '') {
            continue; /* ফাইল নেই — ভাঙা ছবি না দেখিয়ে বাদ */
        }
        $hn++;
        ?><figure class="c<?php 
        echo $hn;
        ?>"><?php 
        echo $him;
        ?></figure><?php 
    }
    if ($sv > 0) {
        ?><div class="sale">সাশ্রয়<b>৳ <?php 
        echo esc_html(bijf_n($sv));
        ?></b><?php 
        if ($sv > $sv0) {
            ?><small>(ডেলিভারিসহ)</small><?php 
        }
        ?></div><?php 
    }
    ?></div></div></div>
<?php 
    if ($st = bijf_rows($o['strip'], 2)) {
        ?><div class="ts"><div class="w"><?php 
        foreach ($st as $x) {
            ?><div><i><?php 
            echo esc_html($x[0]);
            ?></i><?php 
            echo esc_html($x[1]);
            ?></div><?php 
        }
        ?></div></div><?php 
    }
    ?>
<section><div class="w"><h2 class="ttl"><?php 
    echo esc_html($o['sec1']);
    ?></h2><p class="sub"><?php 
    echo esc_html($o['sec1s']);
    ?></p><?php 
    echo $cmb;
    echo bijf_video($o);
    ?><div class="grid">
<?php 
    foreach ($rows as $r) {
        ?><div class="card"><div class="ph"><?php 
        $cim = $r['img'] ? bijf_img($r['img'], 'medium_large', $r[0], ['sizes' => '(max-width:760px) 46vw, 270px'], ['width' => 400, 'height' => 400]) : '';
        echo $cim !== '' ? $cim : '🌱';
        ?><span class="cnt"><?php 
        echo esc_html(bijf_bn(bijf_en($r[1])));
        ?>টি বীজ</span></div><div class="t"><h3><?php 
        echo esc_html($r[0]);
        ?></h3><p><?php 
        echo esc_html($r[2] ?? '');
        ?></p></div></div><?php 
    }
    ?></div>
<p class="tot">সর্বমোট <?php 
    echo esc_html(bijf_bn($tot));
    ?>টি বীজ · ৳ <?php 
    echo esc_html(bijf_n($pr));
    if ($fsl !== '') {
        ?> · <?php 
        echo esc_html($fsl);
    }
    ?></p></div></section>
<?php 
    if ($b = bijf_rows($o['ben'], 1)) {
        ?><section class="ben"><div class="w"><h2 class="ttl"><?php 
        echo esc_html($o['sec2']);
        ?></h2><p class="sub"></p><ul><?php 
        foreach ($b as $x) {
            ?><li><b><?php 
            echo esc_html($x[0]);
            ?></b><?php 
            echo esc_html($x[1] ?? '');
            ?></li><?php 
        }
        ?></ul></div></section><?php 
    }
    ?>
<section class="ord" id="order"><div class="w"><h2 class="ttl"><?php 
    echo esc_html($o['ctitle']);
    ?></h2><p class="sub" style="color:#fff"><?php 
    echo esc_html($o['osub']);
    ?></p>
<?php 
    if ($p) {
        ?><div class="two">
<form method="post" action="<?php 
        echo esc_url(admin_url('admin-post.php'));
        ?>" id="bf-f" data-p="<?php 
        echo esc_attr($pr);
        ?>" data-i="<?php 
        echo (int) $o['d_in'];
        ?>" data-o="<?php 
        echo (int) $o['d_out'];
        ?>" data-fr="<?php 
        echo !empty($o['ship_free']) ? 1 : 0;
        ?>" data-fm="<?php 
        echo (int) $o['ship_min'];
        ?>"<?php 
        echo $mpm ? ' data-mp="1" data-cfg="' . esc_attr(bijf_mp_cfg()) . '"' : '';
        ?>>
<?php 
        if (isset($m[$g])) {
            ?><div class="msg"><?php 
            echo esc_html($m[$g]);
            ?></div><?php 
        }
        ?>
<input type="hidden" name="action" value="bijf_order"><?php 
        wp_nonce_field('bijf_order', '_n');
        ?><input type="hidden" name="t" value="<?php 
        echo time();
        ?>"><div class="hp" aria-hidden="true"><input name="website" tabindex="-1" autocomplete="off"></div>
<div class="fg g1"><div class="stp s1"><i><?php echo $nbd ? '২' : '১'; ?></i>আপনার তথ্য দিন</div>
<div class="f2"><div><label for="billing_first_name">আপনার নাম</label><input id="billing_first_name" name="billing_first_name" required maxlength="80" autocomplete="name"></div><div><label for="billing_phone">মোবাইল নম্বর</label><input id="billing_phone" name="billing_phone" type="tel" inputmode="tel" required maxlength="16" placeholder="01XXXXXXXXX" autocomplete="tel"></div></div>
<p id="pfm" style="display:none;margin:-2px 0 10px;font-size:13px;color:#0e7a3f;font-weight:600"></p>
<label for="billing_address_1">পুরো ঠিকানা</label><style>.adc{display:flex;flex-direction:column;gap:6px;margin:0 0 8px}.adc[hidden]{display:none}.adc button{text-align:left;border:1px solid #cfe3d6;background:#f4faf6;border-radius:12px;padding:9px 12px;font:inherit;font-size:14px;line-height:1.35;color:var(--m,#0e3b25);cursor:pointer;box-shadow:none;width:100%;overflow:hidden;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical}</style><div id="bf-ad" class="adc" hidden></div><textarea id="billing_address_1" name="billing_address_1" rows="3" required maxlength="300" placeholder="বাসা/রোড, থানা — ঢাকার বাইরে হলে উপজেলা ও জেলাসহ লিখুন" autocomplete="street-address"></textarea>
<label for="billing_city">জেলা / শহর (ঐচ্ছিক)</label><input id="billing_city" name="billing_city" maxlength="60" autocomplete="address-level2" placeholder="যেমন: ঢাকা, গাজীপুর, কুমিল্লা">
</div><div class="fg g2"><div class="stp"><i><?php echo $nbd ? '১' : '২'; ?></i>প্যাক ও ডেলিভারি বেছে নিন</div>
<?php 
        if ($pks && !$mpm) {
            ?><fieldset class="pk"><legend>প্যাক বেছে নিন</legend><?php 
            foreach ($pks as $i => $k) {
                ?><label class="pko"><input type="radio" name="pack" value="<?php 
                echo (int) $i;
                ?>" data-p="<?php 
                echo esc_attr($k['price']);
                ?>" data-n="<?php 
                echo esc_attr($k['label']);
                ?>" data-id="<?php 
                echo (int) $k['id'];
                ?>" data-s="<?php 
                echo $k['ship'] === null ? '' : esc_attr($k['ship']);
                ?>"<?php 
                echo $i === 0 ? ' checked' : '';
                ?>><span class="pkl"><b><?php 
                echo esc_html($k['label']);
                ?></b><?php 
                if ($k['badge'] !== '') {
                    ?><em><?php 
                    echo esc_html($k['badge']);
                    ?></em><?php 
                }
                if ($k['ship'] !== null) {
                    ?><small><?php 
                    echo $k['ship'] > 0 ? '🚚 ডেলিভারি ৳' . esc_html(bijf_n($k['ship'])) : '🚚 ডেলিভারি ফ্রি';
                    ?></small><?php 
                } elseif (!empty($o['ship_free'])) {
                    ?><small>🚚 ডেলিভারি ফ্রি</small><?php 
                }
                ?></span><span class="pkp"><?php 
                if ($k['reg'] > $k['price']) {
                    ?><s>৳ <?php 
                    echo esc_html(bijf_n($k['reg']));
                    ?></s><?php 
                }
                ?>৳ <?php 
                echo esc_html(bijf_n($k['price']));
                ?></span></label><?php 
            }
            ?></fieldset><?php 
        }
        ?>
<div class="f2"><div><label for="fz">ডেলিভারি এলাকা</label><select id="fz" name="zone"><option value="in">ঢাকার ভেতর</option><option value="out">ঢাকার বাইরে</option></select></div><?php 
        if ($mpm) {
            ?><input type="hidden" id="fq" name="qty" value="1"><?php 
        } else {
            ?><div><label for="fq">কয়টি কম্বো প্যাক?</label><select id="fq" name="qty"><?php 
            for ($i = 1; $i <= 5; $i++) {
                echo '<option value="' . $i . '">' . esc_html(bijf_bn($i)) . 'টি</option>';
            }
            ?></select></div><?php 
        }
        ?></div>
<?php 
        if ($xs = $mpm ? bijf_mitems() : bijf_xprods()) {
            ?><fieldset class="xp"><legend><?php 
            echo esc_html($mpm ? $o['mp_title'] : $o['xtitle']);
            ?></legend><?php 
            $mfirst = true;
            foreach ($xs as $x) {
                $xk = $mpm ? $x['key'] : (int) $x['id'];
                $xon = $mpm && $mfirst;
                $mfirst = false;
                ?><div class="xpo"><label class="pko"><input type="checkbox" class="xc" name="<?php 
                echo $mpm ? 'mi[]' : 'xp[]';
                ?>" value="<?php 
                echo esc_attr($xk);
                ?>" data-id="<?php 
                echo (int) $x['id'];
                ?>"<?php 
                echo $xon ? ' checked' : '';
                ?> data-p="<?php 
                echo esc_attr($x['price']);
                ?>" data-n="<?php 
                echo esc_attr($x['label']);
                ?>"><?php 
                if ($x['img']) {
                    ?><img src="<?php 
                    echo esc_url($x['img']);
                    ?>" alt="" width="48" height="48"><?php 
                }
                ?><span class="pkl"><b><?php 
                echo esc_html($x['label']);
                ?></b><?php 
                if ($x['desc'] !== '') {
                    ?><small><?php 
                    echo esc_html($x['desc']);
                    ?></small><?php 
                }
                ?></span><span class="pkp"><?php 
                if ($x['reg'] > $x['price']) {
                    ?><s>৳ <?php 
                    echo esc_html(bijf_n($x['reg']));
                    ?></s><?php 
                }
                ?>৳ <?php 
                echo esc_html(bijf_n($x['price']));
                ?></span></label><select class="xq" name="<?php 
                echo $mpm ? 'mq' : 'xq';
                ?>[<?php 
                echo esc_attr($xk);
                ?>]" aria-label="পরিমাণ"<?php 
                echo $xon ? '' : ' style="display:none"';
                ?>><?php 
                for ($i = 1; $i <= 5; $i++) {
                    echo '<option value="' . $i . '">' . esc_html(bijf_bn($i)) . 'টি</option>';
                }
                ?></select></div><?php 
            }
            ?></fieldset><?php 
            if ($mpm) {
                ?><p id="mpn" class="tr" style="margin:6px 0 0;font-weight:600;color:#176b40"></p><?php 
            }
        }
        if ($bp = bijf_bump()) {
            $bi = wp_get_attachment_image_url($bp['p']->get_image_id(), 'thumbnail');
            ?><label class="bump" for="fb"><input type="checkbox" id="fb" name="bump" value="1" data-p="<?php 
            echo esc_attr($bp['price']);
            ?>"><b><?php 
            echo esc_html($o['bump_t']);
            ?></b><span class="bd"><?php 
            if ($bi) {
                ?><img src="<?php 
                echo esc_url($bi);
                ?>" alt="" width="64" height="64" loading="lazy" decoding="async"><?php 
            }
            ?><span><b style="color:inherit;font-size:15px"><?php 
            echo esc_html($bp['p']->get_name());
            ?></b><p><?php 
            if ($bp['reg'] > $bp['price']) {
                ?><s>৳ <?php 
                echo esc_html(bijf_n($bp['reg']));
                ?></s><?php 
            }
            ?><b>৳ <?php 
            echo esc_html(bijf_n($bp['price']));
            ?></b> — <?php 
            echo esc_html($o['bump_d']);
            ?></p></span></span></label><?php 
        }
        if (!empty($o['coupon_on'])) {
            ?><div class="cpn"><a href="#" id="cpt">🎟️ কুপন কোড আছে?</a><div id="cpb" style="display:none"><input id="cpi" maxlength="30" placeholder="কুপন কোড" autocomplete="off"><button type="button" id="cpa">প্রয়োগ</button></div><p id="cpm" class="tr" style="margin:6px 0 0"></p><input type="hidden" name="coupon" id="cpv" value=""></div><?php 
        }
        ?>
</div><div class="fg g3"><div class="stp"><i>৩</i>অর্ডার নিশ্চিত করুন</div>
<?php if ($nbd) { echo bijf_sum_html($o, $p, $bp ?? false, $mpm); } ?><button class="btn" type="submit"><?php 
        echo esc_html($o['sbtn']);
        ?></button><p class="tr"><?php 
        echo esc_html($o['trust']);
        ?></p><ul class="asr"><li><span>🔒</span>অগ্রিম পেমেন্ট নেই</li><li><span>📞</span>অর্ডারের পর ফোনে কনফার্ম</li><li><span>💵</span>পণ্য হাতে পেয়ে টাকা</li></ul></div></form>
<?php echo $nbd ? '' : bijf_sum_html($o, $p, $bp ?? false, $mpm); ?></div>
<?php 
    } else {
        echo '<p style="text-align:center">WooCommerce প্রোডাক্ট পাওয়া যায়নি।</p>';
    }
    ?></div></section>
<?php 
    if ($f = bijf_rows($o['faq'], 2)) {
        ?><section><div class="w"><h2 class="ttl"><?php 
        echo esc_html($o['sec3']);
        ?></h2><p class="sub"></p><?php 
        foreach ($f as $x) {
            ?><details><summary><?php 
            echo esc_html($x[0]);
            ?></summary><p><?php 
            echo esc_html($x[1]);
            ?></p></details><?php 
        }
        ?></div></section><?php 
    }
    ?>
<section class="fin"><div class="w"><h2>আপনার বাগান শুরু হোক আজ থেকেই 🌱</h2><p>ক্যাশ অন ডেলিভারি — পণ্য হাতে পেয়ে টাকা দিন। অর্ডার করতে ৩০ সেকেন্ডই যথেষ্ট।</p><a class="btn" href="#order"><?php 
    echo esc_html($o['cta']);
    ?></a></div></section>
<footer><?php 
    echo esc_html($o['foot']);
    ?> · <a href="tel:<?php 
    echo esc_attr($o['phone']);
    ?>"><?php 
    echo esc_html(bijf_bn($o['phone']));
    ?></a></footer>
<div class="mb" id="bf-mb"><div class="mbp"><b>৳ <?php 
    echo esc_html(bijf_n($pr));
    ?></b><?php 
    if ($fsl !== '') {
        ?><small><?php 
        echo esc_html($fsl);
        ?></small><?php 
    }
    ?></div><a class="btn" href="#order"><?php 
    echo esc_html($o['cta']);
    ?></a></div></div>
<script>(function(){var v=document.querySelector('.vbox[data-yt]');if(!v)return;var done=0,go=function(p){if(done)return;done=1;var f=document.createElement('iframe');f.src='https://www.youtube-nocookie.com/embed/'+v.dataset.yt+'?rel=0&playsinline=1'+(p?'&autoplay=1':'');f.title='ভিডিও';f.allow='accelerometer;autoplay;encrypted-media;picture-in-picture;fullscreen';f.allowFullscreen=true;f.referrerPolicy='strict-origin-when-cross-origin';v.innerHTML='';v.appendChild(f)};v.addEventListener('click',function(){go(1)});v.addEventListener('keydown',function(e){if(e.key==='Enter'||e.key===' '){e.preventDefault();go(1)}});var later=function(){setTimeout(function(){go(0)},800)};if(document.readyState==='complete')later();else window.addEventListener('load',later)})();</script>
<script>document.addEventListener('click',function(e){var b=e.target&&e.target.closest?e.target.closest('.svb'):null;if(!b)return;var p=document.getElementById(b.getAttribute('aria-controls')),o=b.getAttribute('aria-expanded')==='true';b.setAttribute('aria-expanded',o?'false':'true');if(p)p.hidden=o;if(b.parentNode)b.parentNode.classList.toggle('open',!o)});</script>
<script>(function(){var D='০১২৩৪৫৬৭৮৯',$=function(i){return document.getElementById(i)},b=function(n){return String(n).replace(/\d/g,function(c){return D[c]})},f=$('bf-f'),mb=$('bf-mb'),od=$('order'),R=document.querySelector('.bf'),AJ=R&&R.dataset.aj,LN=R&&R.dataset.ln,send=function(d){if(!AJ)return;var x=new FormData();for(var k in d)x.append(k,d[k]);try{fetch(AJ,{method:'POST',body:x,keepalive:true,credentials:'same-origin'})}catch(e){}},tk=function(ev){try{var k='bijf_e_'+ev,t=new Date().toDateString();if(localStorage.getItem(k)===t)return;localStorage.setItem(k,t)}catch(e){}send({action:'bijf_ev',ev:ev,_n:LN})};
tk('visit');
if(f){var bk=$('fb'),pk=f.querySelectorAll('input[name=pack]'),cc='',cd=0,cf=0,cm=$('cpm'),xc=f.querySelectorAll('.xc'),xq=function(c){return c.closest('.xpo').querySelector('.xq')},
xt=function(){var t=0;for(var i=0;i<xc.length;i++)if(xc[i].checked)t+=+xc[i].dataset.p*(+xq(xc[i]).value);return t},
xo=function(){var o={};for(var i=0;i<xc.length;i++)if(xc[i].checked)o[xc[i].value]=+xq(xc[i]).value;return o},
xr=function(){var c=$('sxl');if(!c)return;c.innerHTML='';for(var i=0;i<xc.length;i++)if(xc[i].checked){var q=+xq(xc[i]).value,r=document.createElement('div'),a=document.createElement('span'),p=document.createElement('span');r.className='row';a.textContent=xc[i].dataset.n+' × '+b(q);p.textContent='৳ '+b(xc[i].dataset.p*q);r.appendChild(a);r.appendChild(p);c.appendChild(r)}},
up=function(){for(var i=0;i<pk.length;i++)if(pk[i].checked)return pk[i];return null},
mp=f.dataset.mp==='1',MP=mp?JSON.parse(f.dataset.cfg||'{}'):{},
mn=function(){var n=0;for(var i=0;i<xc.length;i++)if(xc[i].checked)n+=MP.u?+xq(xc[i]).value:1;return n},
mpk=function(a,n){var r=null;for(var i=0;i<(a||[]).length;i++)if(a[i][0]<=n)r=a[i];return r},
md=function(){if(!mp)return 0;var r=mpk(MP.d,mn());if(!r)return 0;var t=xt();return Math.min(t,Math.round(r[1]?t*Math.min(100,r[2])/100:r[2]))},
ms=function(){if(!mp)return null;var r=mpk(MP.s,mn());return r?r[1]:null},
mh=function(m){var e=$('mpn');if(!e||!mp)return;var n=mn(),t=[],mx=9e9;(MP.d||[]).forEach(function(r){if(r[0]>n){t.push([r[0],(r[1]?b(r[2])+'%':'৳'+b(r[2]))+' ছাড়']);mx=Math.min(mx,r[0])}});(MP.s||[]).forEach(function(r){if(r[0]>n&&r[1]<=0){t.push([r[0],'ফ্রি ডেলিভারি']);mx=Math.min(mx,r[0])}});var s=m>0?'✅ ছাড় পাচ্ছেন ৳'+b(m):'';if(t.length){var g=t.filter(function(x){return x[0]===mx}).map(function(x){return x[1]}).join(' + ');s+=(s?' · ':'')+'🎁 আরও '+b(mx-n)+(MP.u?' পিস':'টি প্রোডাক্ট')+' নিলে '+g+'!'}e.textContent=s},
sb=function(){var a=up();return (mp?0:+f.qty.value*(a?+a.dataset.p:+f.dataset.p))+(bk&&bk.checked?+bk.dataset.p:0)+xt()},
sh=function(s){if(f.dataset.fr==='1'||cf)return 0;var m=+f.dataset.fm||0;if(m>0&&s-cd>=m)return 0;var mv=ms();if(mv!==null)return mv;var a=up();if(a&&a.dataset.s!=='')return +a.dataset.s;return +(f.zone.value=='out'?f.dataset.o:f.dataset.i)},
fh=function(s,d){var e=$('sfh'),m=+f.dataset.fm||0,r=m-(s-cd);if(e)e.textContent=d===0?'🎉 আপনার ডেলিভারি ফ্রি':(m>0&&r>0?'আরও ৳'+b(r)+' এর অর্ডারে ডেলিভারি ফ্রি!':'')},
u=function(){xr();var a=up(),q=+f.qty.value,m=md(),s=sb()-m,d=sh(s);if(a&&$('sn'))$('sn').textContent=a.dataset.n;if(cd>s)cd=s;$('sq').textContent=b(q);$('ss').textContent=b(q*(a?+a.dataset.p:+f.dataset.p));$('sd').textContent=d>0?b(d):'ফ্রি';$('sdt').style.display=d>0?'':'none';fh(s,d);if($('smr')){$('smr').style.display=m>0?'':'none';$('smd').textContent=b(m)}mh(m);if($('scr')){$('scr').style.display=cd>0?'':'none';$('scd').textContent=b(cd)}$('st').textContent=b(s-cd+d)},
chk=function(){if(!cc||!AJ)return;var x=new FormData(),a=up();x.append('action','bijf_coupon');x.append('_n',LN);x.append('code',cc);x.append('pack',a?a.value:'');x.append('qty',f.qty.value);x.append('bump',bk&&bk.checked?1:0);x.append('xs',JSON.stringify(xo()));x.append('mp',mp?1:0);fetch(AJ,{method:'POST',body:x,credentials:'same-origin'}).then(function(r){return r.json()}).then(function(j){var d=(j&&j.data)||{};if(j&&j.success){cd=+d.discount||0;cf=d.fs?1:0;$('cpv').value=cc;cm.textContent='✅ '+d.msg}else{cd=0;cf=0;cc='';$('cpv').value='';cm.textContent='❌ '+(d.msg||'কুপন প্রযোজ্য নয়')}u()}).catch(function(){cm.textContent=''})},
ch=function(){u();chk()};
f.qty.onchange=ch;f.zone.onchange=u;for(var pi=0;pi<pk.length;pi++)pk[pi].onchange=ch;if(bk)bk.onchange=function(){$('sbr').style.display=bk.checked?'':'none';ch()};for(var xi=0;xi<xc.length;xi++){(function(c){c.onchange=function(){xq(c).style.display=c.checked?'':'none';ch()};xq(c).onchange=ch})(xc[xi])}
if($('cpt')){$('cpt').onclick=function(e){e.preventDefault();$('cpb').style.display='flex';$('cpi').focus()};var ap=function(){var v=$('cpi').value.trim().toUpperCase();if(!v)return;cc=v;cm.textContent='যাচাই করা হচ্ছে...';chk()};$('cpa').onclick=ap;$('cpi').onkeydown=function(e){if(e.key==='Enter'){e.preventDefault();ap()}}}
u();
var K=['billing_first_name','billing_phone','billing_address_1'],S=[];try{S=JSON.parse(localStorage.getItem('bijf_sv')||'[]');if(!Array.isArray(S))S=[]}catch(e){S=[]}
if(!S.length){try{var oc=JSON.parse(localStorage.getItem('bijf_c')||'{}');if(oc.billing_first_name&&oc.billing_phone)S=[{n:oc.billing_first_name,p:oc.billing_phone,a:oc.billing_address_1||''}]}catch(e){}}
var sv=S[0];if(sv){if(sv.n&&!f.billing_first_name.value)f.billing_first_name.value=sv.n;if(sv.p&&!f.billing_phone.value)f.billing_phone.value=sv.p;if(sv.a&&!f.billing_address_1.value)f.billing_address_1.value=sv.a;if(sv.c&&f.billing_city&&!f.billing_city.value)f.billing_city.value=sv.c}
var ad=$('bf-ad'),AD=[],adAdd=function(a){a=(a||'').trim();if(a&&AD.indexOf(a)<0)AD.unshift(a)},adDraw=function(){if(!ad)return;ad.innerHTML='';if(!AD.length||f.billing_address_1.value.trim()){ad.hidden=true;return}AD.slice(0,3).forEach(function(a){var t=document.createElement('button');t.type='button';t.setAttribute('data-bt','saved_address');t.textContent='📍 '+a;t.onclick=function(){f.billing_address_1.value=a;ad.hidden=true;f.billing_address_1.dispatchEvent(new Event('input',{bubbles:true}))};ad.appendChild(t)});ad.hidden=false};
S.slice().reverse().forEach(function(x){adAdd(x.a)});adDraw();f.billing_address_1.addEventListener('input',adDraw);f.billing_address_1.addEventListener('focus',adDraw);
var ic=0;f.addEventListener('focusin',function(){if(ic)return;ic=1;tk('start');if(window.bijfT&&window.bijfD){var q=+f.qty.value,a=up();var ci=[];if(mp){for(var j=0;j<xc.length;j++)if(xc[j].checked)ci.push(xc[j].dataset.id);q=0;for(var j2=0;j2<xc.length;j2++)if(xc[j2].checked)q+=+xq(xc[j2]).value}bijfT('InitiateCheckout',{v:sb()-md(),ids:mp&&ci.length?ci:(a?[a.dataset.id]:window.bijfD.ids),q:q})}});
var sub=0,lt,lead=function(){if(sub||!R||R.dataset.ld!=='1')return;var p=f.billing_phone.value.replace(/[০-৯]/g,function(c){return D.indexOf(c)}).replace(/\D/g,'').slice(-11);if(!/^01[3-9]\d{8}$/.test(p))return;var a=up();send({action:'bijf_lead',_n:LN,phone:p,name:f.billing_first_name.value,address:f.billing_address_1.value,city:f.billing_city?f.billing_city.value:'',qty:f.qty.value,zone:f.zone.value,pack:a?a.value:''})};
K.forEach(function(k){if(f[k])f[k].addEventListener('input',function(){clearTimeout(lt);lt=setTimeout(lead,1500)})});
var pfd='',pft,zt=0,pfm=$('pfm'),pf=function(){if(!R||R.dataset.pf!=='1'||!AJ)return;var p=f.billing_phone.value.replace(/[০-৯]/g,function(c){return D.indexOf(c)}).replace(/\D/g,'').slice(-11);if(!/^01[3-9]\d{8}$/.test(p)||p===pfd)return;pfd=p;var x=new FormData();x.append('action','bijf_prefill');x.append('_n',LN);x.append('phone',p);fetch(AJ,{method:'POST',body:x,credentials:'same-origin'}).then(function(r){return r.json()}).then(function(j){var d=j&&j.success&&j.data;if(!d)return;var n=f.billing_first_name,a=f.billing_address_1,g=0;if(d.name&&!n.value.trim()){n.value=d.name;g=1}if(d.address&&!a.value.trim()){adAdd(d.address);adDraw();g=1}if(d.zone&&!zt&&f.zone.value!==d.zone){f.zone.value=d.zone;u();g=1}if(g&&pfm){pfm.textContent='✅ আপনার আগের তথ্য পাওয়া গেছে — ঠিকানার ঘরের উপরে ট্যাপ করে বসান';pfm.style.display='block'}}).catch(function(){})};
f.zone.addEventListener('change',function(){zt=1});
f.billing_phone.addEventListener('input',function(){clearTimeout(pft);pft=setTimeout(pf,500)});f.billing_phone.addEventListener('change',pf);f.billing_phone.addEventListener('blur',pf);setTimeout(pf,300);var pn=0,pt2=setInterval(function(){pf();if(++pn>40)clearInterval(pt2)},1000);
document.addEventListener('visibilitychange',function(){if(document.visibilityState==='hidden')lead()});
f.onsubmit=function(){if(mp&&!mn()){var e=$('mpn');if(e){e.textContent='⚠️ কমপক্ষে একটি প্রোডাক্টে টিক দিন';try{e.scrollIntoView({block:'center'})}catch(x){}}return false}sub=1;try{var d={n:f.billing_first_name.value.trim(),p:f.billing_phone.value.trim(),a:f.billing_address_1.value.trim(),c:f.billing_city?f.billing_city.value.trim():''};if(d.n&&d.p){S=S.filter(function(x){return x.p!==d.p});S.unshift(d);S=S.slice(0,3);localStorage.setItem('bijf_sv',JSON.stringify(S))}}catch(e){}var x=f.querySelector('.btn');setTimeout(function(){x.disabled=true;x.textContent='অপেক্ষা করুন...'},10)}}
if(window.bijfT&&window.bijfD)bijfT('ViewContent',window.bijfD);
if(mb&&od&&'IntersectionObserver' in window)new IntersectionObserver(function(e){mb.classList.toggle('hide',e[0].isIntersecting)}).observe(od);})();</script>
<script>(function(){if(!('IntersectionObserver' in window)||window.matchMedia('(prefers-reduced-motion:reduce)').matches)return;var els=document.querySelectorAll('.bf .card,.bf .ben li,.bf .cmb,.bf details,.bf .fin .w,.bf .tot');if(!els.length)return;var io=new IntersectionObserver(function(es){es.forEach(function(e){if(e.isIntersecting){e.target.classList.add('in');io.unobserve(e.target)}})},{rootMargin:'0px 0px -6% 0px',threshold:.08});els.forEach(function(el,i){el.classList.add('rv');el.style.setProperty('--d',((i%4)*.07)+'s');io.observe(el)})})();</script>
<?php 
    return ob_get_clean();
}
/* ---------- অর্ডার তৈরি → WooCommerce Orders → থ্যাংক-ইউ পেজ ---------- */
add_action('admin_post_nopriv_bijf_order', 'bijf_submit');
add_action('admin_post_bijf_order', 'bijf_submit');
function bijf_submit()
{
    $back = remove_query_arg(['bijf', 'oid', 'k'], wp_get_referer() ?: bijf_pg('land'));
    $fail = function ($c) use ($back) {
        wp_safe_redirect(add_query_arg('bijf', $c, $back) . '#order');
        exit;
    };
    if (!class_exists('WooCommerce')) {
        $fail('e5');
    }
    if (!isset($_POST['_n']) || !wp_verify_nonce(wp_unslash($_POST['_n']), 'bijf_order')) {
        $fail('e1');
    }
    if (!empty($_POST['website']) || time() - (int) ($_POST['t'] ?? 0) < 3) {
        $fail('e2');
    }
    $rk = 'bijf_ok_' . md5(bijf_ip());
    $cnt = (int) get_transient($rk);
    if ($cnt >= 10 && !current_user_can('manage_options')) {
        $fail('e3');
    }
    $name = mb_substr(sanitize_text_field(wp_unslash($_POST['billing_first_name'] ?? '')), 0, 80);
    $phone = preg_replace('/[^0-9+]/', '', bijf_en(sanitize_text_field(wp_unslash($_POST['billing_phone'] ?? ''))));
    $addr = mb_substr(sanitize_textarea_field(wp_unslash($_POST['billing_address_1'] ?? '')), 0, 300);
    $city = mb_substr(sanitize_text_field(wp_unslash($_POST['billing_city'] ?? '')), 0, 60);
    $qty = max(1, min(5, (int) ($_POST['qty'] ?? 1)));
    $mpm = bijf_mp_on() && bijf_mitems();
    $ml = $mpm ? bijf_mp_lines() : [];
    if ($mpm && !$ml) {
        $fail('e8');
    }
    $pks = bijf_packs();
    $pk = null;
    $pi = -1;
    if ($mpm) {
        $qty = 1;
    } elseif ($pks) {
        $pi = (int) ($_POST['pack'] ?? 0);
        if (!isset($pks[$pi])) {
            $pi = 0;
        }
        $pk = $pks[$pi];
    }
    $out = ($_POST['zone'] ?? '') === 'out';
    if ($city === '') {
        $city = $out ? '' : 'ঢাকা';
    }
    $p = bijf_prod();
    if (!$p || $name === '' || $addr === '' || !preg_match('/^(?:\+?88)?01[3-9][0-9]{8}$/', $phone)) {
        $fail('e4');
    }
    if (!$mpm && !$p->is_in_stock()) {
        $fail('e7');
    }
    $dm = (int) bijf_opt()['dup_min'];
    $ph11 = bijf_ph($phone);
    $dk = 'bijf_dp_' . md5($ph11);
    $lk = md5($ph11);
    if ($dm > 0) {
        $pv = (int) get_transient($dk);
        $po = $pv ? wc_get_order($pv) : false;
        if ($po && !in_array($po->get_status(), ['cancelled', 'failed', 'trash', 'refunded'], true)) {
            bijf_ev('dup');
            $pgx = get_option('bijf_pg', []);
            $tpx = !empty($pgx['thx']) && get_post_status($pgx['thx']) === 'publish' ? get_permalink($pgx['thx']) : $back;
            wp_safe_redirect(add_query_arg(['oid' => $po->get_id(), 'k' => $po->get_order_key(), 'dup' => 1], $tpx));
            exit;
        }
        if (!bijf_lock($lk)) {
            $fail('e2');
        }
        register_shutdown_function('bijf_unlock', $lk);
    }
    $xl = [];
    if (!empty($_POST['xp']) && is_array($_POST['xp'])) {
        $xa = bijf_xprods();
        $xqa = isset($_POST['xq']) && is_array($_POST['xq']) ? $_POST['xq'] : [];
        foreach (array_slice(array_unique(array_map('intval', $_POST['xp'])), 0, 8) as $xid) {
            if (isset($xa[$xid])) {
                $xl[] = [$xa[$xid], max(1, min(5, (int) ($xqa[$xid] ?? 1)))];
            }
        }
    }
    $o = bijf_opt();
    $uid = get_current_user_id();
    try {
        $ord = wc_create_order(['status' => 'pending', 'customer_id' => $uid]);
        if (is_wp_error($ord)) {
            throw new Exception($ord->get_error_message());
        }
        $mpn = 0;
        $mpd = 0.0;
        if ($mpm) {
            $msub = 0;
            foreach ($ml as $mx) {
                $lt = $mx[0]['price'] * $mx[1];
                $msub += $lt;
                $ord->add_product($mx[0]['p'], $mx[1], ['subtotal' => $lt, 'total' => $lt]);
            }
            $mpn = bijf_mp_count($ml);
            $mpd = bijf_mp_disc($msub, $mpn);
        } elseif ($pk) {
            $ord->add_product($pk['p'], $qty, ['subtotal' => $pk['price'] * $qty, 'total' => $pk['price'] * $qty]);
        } else {
            $ord->add_product($p, $qty);
        }
        if (!empty($_POST['bump']) && $bm = bijf_bump()) {
            $ord->add_product($bm['p'], 1, ['subtotal' => $bm['price'], 'total' => $bm['price']]);
        }
        foreach ($xl as $xe) {
            $ord->add_product($xe[0]['p'], $xe[1], ['subtotal' => $xe[0]['price'] * $xe[1], 'total' => $xe[0]['price'] * $xe[1]]);
        }
        $cc = !empty($o['coupon_on']) ? wc_format_coupon_code(sanitize_text_field(wp_unslash($_POST['coupon'] ?? ''))) : '';
        if ($cc !== '') {
            $ar = $ord->apply_coupon($cc);
            if (is_wp_error($ar)) {
                $ord->delete(true);
                $fail('e6');
            }
        }
        $fs = false;
        if ($cc !== '') {
            $cobj = new WC_Coupon($cc);
            $fs = (bool) $cobj->get_free_shipping();
        }
        if ($mpd > 0) {
            $fee = new WC_Order_Item_Fee();
            $fee->set_name('একাধিক প্রোডাক্টে ছাড় (' . bijf_bn($mpn) . 'টি)');
            $fee->set_tax_status('none');
            $fee->set_amount((string) -$mpd);
            $fee->set_total((string) -$mpd);
            $ord->add_item($fee);
        }
        $ord->calculate_totals();
        $shp = bijf_ship($out, (float) $ord->get_total(), $pk, $fs, $mpm ? bijf_mp_shipv($mpn) : null);
        $sh = new WC_Order_Item_Shipping();
        $sh->set_method_title('ডেলিভারি — ' . ($shp > 0 ? $out ? 'ঢাকার বাইরে' : 'ঢাকার ভেতর' : 'ফ্রি'));
        $sh->set_total((string) $shp);
        $ord->add_item($sh);
        $a = ['first_name' => $name, 'phone' => $phone, 'address_1' => $addr, 'city' => $city, 'country' => 'BD'];
        $ord->set_address($a, 'billing');
        $ord->set_address($a, 'shipping');
        $ord->set_payment_method('cod');
        $ord->set_payment_method_title('ক্যাশ অন ডেলিভারি');
        $ord->set_customer_ip_address(bijf_cip());
        $ord->update_meta_data('_bijf_funnel', 1);
        if ($mpm) {
            $ord->update_meta_data('_bijf_mp', $mpn);
            $ord->add_order_note('একাধিক প্রোডাক্ট মোড: ' . $mpn . ($mpd > 0 ? ' — ছাড় ৳' . $mpd : '') . ' — ডেলিভারি ৳' . $shp);
        }
        $ord->update_meta_data('_bijf_ua', substr(sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 300));
        foreach (['_fbp' => '_bijf_fbp', '_fbc' => '_bijf_fbc', 'bijf_xid' => '_bijf_xid'] as $ck => $mk) {
            if (!empty($_COOKIE[$ck])) {
                $ord->update_meta_data($mk, preg_replace('/[^A-Za-z0-9._\-]/', '', (string) wp_unslash($_COOKIE[$ck])));
            }
        }
        $ord->update_meta_data('_bijf_url', esc_url_raw($back));
        $sq = [];
        parse_str((string) wp_parse_url($back, PHP_URL_QUERY), $sq);
        $sr = [];
        foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'fbclid'] as $uk) {
            if (!empty($sq[$uk]) && is_string($sq[$uk])) {
                $sr[] = $uk . '=' . substr(sanitize_text_field($sq[$uk]), 0, 80);
            }
        }
        if ($sr) {
            $ord->update_meta_data('_bijf_src', implode(' & ', $sr));
            $ord->add_order_note('বিজ্ঞাপন সোর্স: ' . implode(' · ', $sr));
        }
        $ord->calculate_totals();
        $ord->save();
        $oid = $ord->get_id();
        $key = $ord->get_order_key();
        if (empty($o['mail'])) {
            add_filter('pre_wp_mail', '__return_false', 99999);
        }
        try {
            $ord->update_status('processing', 'ফানেল থেকে নতুন অর্ডার');
        } catch (Throwable $e2) {
            update_option('bijf_err', bijf_stamp() . ' — অর্ডার #' . $oid . ' জমা হয়েছে, কিন্তু ইমেইল পাঠানো যায়নি (' . $e2->getMessage() . '). SMTP প্লাগইন (FluentSMTP / WP Mail SMTP) ইনস্টল করুন।', false);
            $ord->set_status('processing');
            $ord->save();
        }
        remove_filter('pre_wp_mail', '__return_false', 99999);
        if ($uid) {
            foreach (['first_name' => $name, 'phone' => $phone, 'address_1' => $addr, 'city' => $city, 'country' => 'BD'] as $mk => $mv) {
                update_user_meta($uid, 'billing_' . $mk, $mv);
            }
        }
        $oid = $ord->get_id();
        $key = $ord->get_order_key();
    } catch (Throwable $e) {
        remove_filter('pre_wp_mail', '__return_false', 99999); /* ব্যর্থ হলেও মেইল-ফিল্টার যেন থেকে না যায় */
        update_option('bijf_err', bijf_stamp() . ' — ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')', false);
        if (function_exists('wc_get_logger')) {
            wc_get_logger()->error($e->getMessage(), ['source' => 'bijf-funnel']);
        }
        $fail('e5');
    }
    set_transient($rk, $cnt + 1, HOUR_IN_SECONDS);
    if ($dm > 0) {
        set_transient($dk, $oid, $dm * MINUTE_IN_SECONDS);
    }
    if ($xl || $mpm && count($ml) > 1) {
        bijf_ev('xp');
    }
    bijf_ev('order');
    bijf_ev('rev', (int) round($ord->get_total()));
    if (!empty($_POST['bump']) && bijf_bump()) {
        bijf_ev('bump');
    }
    global $wpdb;
    $lp = $wpdb->get_row($wpdb->prepare("SELECT status,psent FROM {$wpdb->prefix}bijf_leads WHERE phone=%s", $ph11));
    $dupP = $lp && $lp->status !== 'converted' && (int) $lp->psent > time() - 14 * DAY_IN_SECONDS;
    bijf_lead_done($phone, $oid, ['name' => $name, 'address' => $addr, 'city' => $city, 'zone' => $out ? 'out' : 'in', 'qty' => $qty, 'pack' => $pi]);
    bijf_notify($ord, 'new');
    if ($dupP) {
        /* এই গ্রাহকের জন্য অ্যাডমিন আগেই Purchase পাঠিয়েছেন — দ্বিতীয়বার গেলে বিক্রি দ্বিগুণ গণনা হতো */
        $ord->update_meta_data('_bijf_srv', 1);
        $ord->update_meta_data('_bijf_tracked', time());
        $ord->add_order_note('Purchase ইভেন্ট পাঠানো হয়নি — অসম্পূর্ণ অর্ডার থেকে আগেই পাঠানো হয়েছে (দ্বিগুণ গণনা এড়াতে)।');
        $ord->save();
    } else {
        bijf_track_submit($ord, $back);
    }
    if ($shp <= 0) {
        bijf_ev('fs');
    }
    if ($pi >= 0) {
        bijf_ev('pk' . $pi);
    }
    if ($cc !== '') {
        bijf_ev('coupon');
        bijf_ev('cp_amt', (int) round((float) $ord->get_discount_total()));
    }
    if (!empty($o['ab_on'])) {
        $ab = bijf_ab();
        bijf_ev($ab . '_order');
        bijf_ev($ab . '_rev', (int) round($ord->get_total()));
        $ord->update_meta_data('_bijf_ab', $ab);
        $ord->save();
    }
    $pg = get_option('bijf_pg', []);
    $tp = !empty($pg['thx']) && get_post_status($pg['thx']) === 'publish' ? get_permalink($pg['thx']) : $back;
    $q = ['oid' => $oid, 'k' => $key];
    if (!empty($pg['thx']) && get_post_status($pg['thx']) === 'publish' && $ns = bijf_first_step()) {
        $q['st'] = $ns;
    }
    wp_safe_redirect(add_query_arg($q, $tp));
    exit;
}
/* ---------- থ্যাংক-ইউ পেজ ---------- */
function bijf_thanks()
{
    $o = bijf_opt();
    $ord = isset($_GET['oid']) && function_exists('wc_get_order') ? wc_get_order((int) $_GET['oid']) : false;
    $ok = $ord instanceof WC_Order && hash_equals($ord->get_order_key(), (string) ($_GET['k'] ?? ''));
    if ($ok && $ov = bijf_offer_view($ord, $o)) {
        return $ov;
    }
    ob_start();
    echo bijf_css();
    ?>
<div class="bf"><?php 
    echo bijf_nav($o);
    ?><section style="min-height:70vh"><div class="w" style="max-width:680px">
<div class="box done"><div class="e">✅</div><h2 style="color:var(--m);margin:8px 0 6px;font-size:clamp(22px,4vw,28px)"><?php 
    echo esc_html($o['thx']);
    ?></h2>
<?php 
    if ($ok && !empty($_GET['dup'])) {
        ?><p class="msg" style="background:#fff8e6;color:#7a5a00">ℹ️ এই নম্বর থেকে একটু আগেই এই অর্ডারটি জমা হয়েছে — নতুন করে নেওয়া হয়নি। কিছু বদলাতে চাইলে আমাদের কল করুন।</p><?php 
    }
    if ($ok) {
        ?><p class="tr" style="margin:0 0 14px">অর্ডার নম্বর <b>#<?php 
        echo esc_html(bijf_bn($ord->get_id()));
        ?></b> · <?php 
        echo esc_html(bijf_bn(wc_format_datetime($ord->get_date_created())));
        ?></p>
<div style="text-align:left"><?php 
        foreach ($ord->get_items() as $it) {
            ?><div class="row"><span><?php 
            echo esc_html($it->get_name());
            ?> × <?php 
            echo esc_html(bijf_bn($it->get_quantity()));
            ?></span><span>৳ <?php 
            echo esc_html(bijf_n($it->get_total()));
            ?></span></div><?php 
        }
        foreach ($ord->get_fees() as $fe) {
            ?><div class="row"><span><?php 
            echo esc_html($fe->get_name());
            ?></span><span>− ৳ <?php 
            echo esc_html(bijf_n(abs((float) $fe->get_total())));
            ?></span></div><?php 
        }
        ?>
<div class="row"><span>ডেলিভারি চার্জ</span><span>৳ <?php 
        echo esc_html(bijf_n($ord->get_shipping_total()));
        ?></span></div><div class="row g"><span>সর্বমোট (ক্যাশ অন ডেলিভারি)</span><span>৳ <?php 
        echo esc_html(bijf_n($ord->get_total()));
        ?></span></div>
<p style="margin-top:14px;font-size:15px"><b><?php 
        echo esc_html($ord->get_billing_first_name());
        ?></b> · <?php 
        echo esc_html(bijf_bn($ord->get_billing_phone()));
        ?><br><?php 
        echo esc_html($ord->get_billing_address_1() . ($ord->get_billing_city() ? ', ' . $ord->get_billing_city() : ''));
        ?></p></div>
<?php 
        if ($ss = array_filter(array_map('trim', preg_split('/\r?\n/', $o['thxs'])))) {
            ?><h3 style="margin-top:22px;font-size:18px;text-align:left">এরপর কী হবে?</h3><ol class="ol"><?php 
            foreach ($ss as $x) {
                ?><li><?php 
                echo esc_html($x);
                ?></li><?php 
            }
            ?></ol><?php 
        }
    } else {
        ?><p>অর্ডারের তথ্য দেখানো যাচ্ছে না। আপনার অর্ডার জমা হয়ে থাকলে আমরা শীঘ্রই কল করব।</p><?php 
    }
    ?>
<p style="margin-top:22px"><a class="btn" style="width:100%;background:#25d366;color:#fff" target="_blank" rel="noopener" href="https://wa.me/<?php 
    echo esc_attr($o['wa']);
    ?>">WhatsApp-এ কথা বলুন</a></p>
<p style="margin-top:12px"><a href="<?php 
    echo esc_url(bijf_pg('land'));
    ?>" style="color:var(--m);font-weight:600">← হোম পেজে ফিরুন</a></p></div></div></section>
<footer><?php 
    echo esc_html($o['foot']);
    ?></footer></div>
<?php 
    if ($ok) {
        echo bijf_purchase($ord) . bijf_purchase_x($ord);
    }
    return ob_get_clean();
}
