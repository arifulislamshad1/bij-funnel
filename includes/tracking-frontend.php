<?php
/**
 * বীজ ফানেল — ব্রাউজার Pixel / GTM / GA4 স্ক্রিপ্ট ও কুকি
 */
if (!defined('ABSPATH')) {
    exit;
}

function bijf_tk()
{
    $o = bijf_opt();
    return ['fb' => preg_replace('/\D/', '', (string) $o['fb_px']), 'tt' => preg_replace('/[^A-Za-z0-9]/', '', (string) $o['tt_px']), 'ga' => preg_replace('/[^A-Za-z0-9-]/', '', (string) $o['ga4']), 'tok' => trim((string) $o['fb_tok']), 'test' => preg_replace('/[^A-Za-z0-9]/', '', (string) $o['fb_test']), 'gsec' => trim((string) $o['ga_sec']), 'on' => !empty($o['trk_on']), 'sst' => !empty($o['sst_on']), 'all' => !empty($o['sst_all']), 'adm' => !empty($o['trk_adm']), 'gtm' => preg_match('/^GTM-[A-Z0-9]{4,12}$/', strtoupper(trim((string) $o['gtm_id']))) ? strtoupper(trim((string) $o['gtm_id'])) : '', 'hook' => esc_url_raw(trim((string) $o['hook_url']))];
}
function bijf_trk_active($t)
{
    return $t['on'] && ($t['fb'] || $t['tt'] || $t['ga'] || $t['gtm']) && !($t['adm'] && current_user_can('manage_options') && !bijf_force());
}
add_action('wp_head', function () {
    if (!bijf_is_funnel()) {
        return;
    }
    $t = bijf_tk();
    if (!bijf_trk_active($t)) {
        return;
    }
    $p = bijf_prod();
    $pp = $p;
    $d = ['ids' => $p ? [(string) $p->get_id()] : [], 'v' => $p ? (float) $p->get_price() : 0];
    if ($pk0 = bijf_packs()) {
        $d = ['ids' => [(string) $pk0[0]['id']], 'v' => $pk0[0]['price']];
        $pp = $pk0[0]['p'];
    }
    $d['n'] = $pp ? $pp->get_name() : '';
    $d['c'] = '';
    if ($pp && function_exists('wp_get_post_terms')) {
        $tid = $pp->get_parent_id() ?: $pp->get_id();
        $cn = wp_get_post_terms($tid, 'product_cat', ['fields' => 'names']);
        if (is_array($cn)) {
            $d['c'] = implode(' > ', array_slice($cn, 0, 3));
        }
    }
    $d['aj'] = admin_url('admin-ajax.php');
    $d['k'] = wp_create_nonce('bijf_js');
    $d['s'] = $t['sst'] && $t['all'] && $t['fb'] && $t['tok'] ? 1 : 0;
    $d['g'] = $t['gtm'] ? 1 : 0;
    echo '<script>window.bijfD=' . wp_json_encode($d, JSON_UNESCAPED_UNICODE) . ';';
    /* স্পিড: Facebook/TikTok/GTM/GA4-র বাইরের স্ক্রিপ্ট প্রথম স্ক্রল/টাচ/ক্লিকে (অথবা লোডের ৪ সেকেন্ড পর) নামে। সার্ভার-সাইড ইভেন্ট (Conversion API) আগের মতোই সাথে সাথে যায় */
    if (!empty(bijf_opt()['late_js'])) {
        $late = <<<'J'
        (function(){var q=[],d=0,E=['touchstart','scroll','pointerdown','keydown','mousemove'];function run(){if(d)return;d=1;E.forEach(function(e){removeEventListener(e,run)});while(q.length){try{q.shift()()}catch(x){}}}window.bijfLate=function(f){if(d){try{f()}catch(x){}}else q.push(f)};E.forEach(function(e){addEventListener(e,run,{passive:true})});addEventListener('load',function(){setTimeout(run,__MS__)})})();
        J;
        echo str_replace('__MS__', (string) (max(1, min(60, (int) (bijf_opt()['late_s'] ?? 4))) * 1000), $late);
    } else {
        echo 'window.bijfLate=function(f){f()};';
    }
    echo <<<'J'
    window.bijfId=function(){var r;try{r=window.crypto&&crypto.randomUUID?crypto.randomUUID().replace(/-/g,'').slice(0,20):''}catch(e){}return 'bijf_'+(r||Date.now().toString(36)+Math.random().toString(36).slice(2,10))};window.bijfIds={};
    window.bijfS=function(n,id,d){var D=window.bijfD;if(!D||!D.s||!id)return;d=d||{};try{var x=new FormData();x.append('action','bijf_sst');x.append('_n',D.k);x.append('ev',n);x.append('id',id);x.append('url',location.href);x.append('v',d.v||D.v||0);x.append('ids',JSON.stringify(d.ids||D.ids||[]));x.append('q',d.q||1);x.append('nm',d.n||D.n||'');x.append('ct',d.c||D.c||'');if(navigator.sendBeacon)navigator.sendBeacon(D.aj,x);else fetch(D.aj,{method:'POST',body:x,keepalive:true,credentials:'same-origin'})}catch(e){}};
    J;
    if ($t['gtm']) {
        echo <<<'J'
        (function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s);j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i;bijfLate(function(){f.parentNode.insertBefore(j,f)})})(window,document,'script','dataLayer','
        J;
        echo $t['gtm'] . "');";
    }
    if ($t['fb']) {
        echo <<<'J'
        !function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;bijfLate(function(){s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)})}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');
        J;
        $am = bijf_am();
        echo "fbq('init','" . $t['fb'] . "'" . ($am !== '' ? ',' . $am : '') . ");var pid=bijfId();bijfIds.PageView=pid;if(window.dataLayer)dataLayer.push({event:'bijf_pageview',event_id:pid});fbq('track','PageView',{},{eventID:pid});bijfS('PageView',pid,{});";
    }
    if ($t['tt']) {
        echo <<<'J'
        !function(w,d,t){w.TiktokAnalyticsObject=t;var ttq=w[t]=w[t]||[];ttq.methods=["page","track","identify","instances","debug","on","off","once","ready","alias","group","enableCookie","disableCookie"],ttq.setAndDefer=function(t,e){t[e]=function(){t.push([e].concat(Array.prototype.slice.call(arguments,0)))}};for(var i=0;i<ttq.methods.length;i++)ttq.setAndDefer(ttq,ttq.methods[i]);ttq.instance=function(t){for(var e=ttq._i[t]||[],n=0;n<ttq.methods.length;n++)ttq.setAndDefer(e,ttq.methods[n]);return e},ttq.load=function(e,n){var i="https://analytics.tiktok.com/i18n/pixel/events.js";ttq._i=ttq._i||{},ttq._i[e]=[],ttq._i[e]._u=i,ttq._t=ttq._t||{},ttq._t[e]=+new Date,ttq._o=ttq._o||{},ttq._o[e]=n||{};var o=document.createElement("script");o.type="text/javascript",o.async=!0,o.src=i+"?sdkid="+e+"&lib="+t;bijfLate(function(){var a=document.getElementsByTagName("script")[0];a.parentNode.insertBefore(o,a)})};
        J;
        echo "ttq.load('" . $t['tt'] . "');ttq.page();}(window,document,'ttq');";
    }
    if ($t['ga']) {
        echo "window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}gtag('js',new Date());gtag('config','" . $t['ga'] . "');";
    }
    echo <<<'J'
    window.bijfT=function(n,d,id){try{var D=window.bijfD||{},ids=d.ids||[],q=d.q||1,nm=d.n||D.n||'',ct=d.c||D.c||'';if(!id)id=window.bijfId();window.bijfIds[n]=id;
    if(window.fbq){var p={value:d.v,currency:'BDT',content_ids:ids,content_type:'product',num_items:q};if(nm)p.content_name=nm;if(ct)p.content_category=ct;fbq('track',n,p,{eventID:id})}
    if(window.ttq)ttq.track(n=='Purchase'?'CompletePayment':n,{content_type:'product',contents:ids.map(function(x){return{content_id:String(x),quantity:q}}),value:d.v,currency:'BDT'});
    if(window.gtag){var g=n=='Purchase'?'purchase':(n=='InitiateCheckout'?'begin_checkout':'view_item'),o={currency:'BDT',value:d.v,items:ids.map(function(x){return{item_id:String(x),quantity:q}})};if(n=='Purchase'&&id)o.transaction_id=id;gtag('event',g,o)}
    if(D.g&&window.dataLayer){var eo={currency:'BDT',value:d.v,items:ids.map(function(x){return{item_id:String(x),item_name:nm,quantity:q}})};if(n=='Purchase'&&id)eo.transaction_id=id;dataLayer.push({ecommerce:null});dataLayer.push({event:n=='Purchase'?'purchase':(n=='InitiateCheckout'?'begin_checkout':'view_item'),event_id:id||'',ecommerce:eo})}
    if(n!=='Purchase')window.bijfS(n,id,{v:d.v,ids:ids,q:q,n:nm,c:ct})}catch(e){}};
    J;
    if (bijf_eng_on($t)) {
        echo bijf_eng_js();
    }
    echo '</script>';
    if ($t['ga']) {
        echo '<script>bijfLate(function(){var s=document.createElement("script");s.async=1;s.src="https://www.googletagmanager.com/gtag/js?id=' . esc_js($t['ga']) . '";document.head.appendChild(s)})</script>';
    }
}, 5);
/* iOS/Safari ITP ও অ্যাড-ব্লকার: _fbp/_fbc কুকি সার্ভার থেকে সেট (৯০ দিন) — Pixel ব্লক হলেও সার্ভার ইভেন্টে ম্যাচিং থাকে */
add_action('template_redirect', function () {
    if (!bijf_is_funnel() || bijf_bot() || headers_sent()) {
        return;
    }
    $t = bijf_tk();
    if (!bijf_trk_active($t) || $t['fb'] === '') {
        return;
    }
    $h = (string) wp_parse_url(home_url(), PHP_URL_HOST);
    $dom = $h !== '' && strpos($h, '.') !== false && !filter_var($h, FILTER_VALIDATE_IP) ? '.' . preg_replace('/^www\./', '', $h) : '';
    $set = function ($k, $v) use ($dom) {
        setcookie($k, $v, ['expires' => time() + 90 * DAY_IN_SECONDS, 'path' => '/', 'domain' => $dom, 'secure' => is_ssl(), 'httponly' => false, 'samesite' => 'Lax']);
        $_COOKIE[$k] = $v;
    };
    $ms = (int) round(microtime(true) * 1000);
    if (empty($_COOKIE['_fbp']) || !preg_match('/^fb\.\d\.\d{10,13}\.\d+$/', (string) $_COOKIE['_fbp'])) {
        $set('_fbp', 'fb.1.' . $ms . '.' . mt_rand(1000000000, 2147483647));
    }
    $q = isset($_GET['fbclid']) ? preg_replace('/[^A-Za-z0-9_\-]/', '', (string) wp_unslash($_GET['fbclid'])) : '';
    if ($q !== '') {
        $c = (string) ($_COOKIE['_fbc'] ?? '');
        if ($c === '' || substr($c, -strlen($q)) !== $q) {
            $set('_fbc', 'fb.1.' . $ms . '.' . $q);
        }
    }
}, 2);
add_action('wp_body_open', function () {
    if (!bijf_is_funnel()) {
        return;
    }
    $t = bijf_tk();
    if (!bijf_trk_active($t) || $t['gtm'] === '') {
        return;
    }
    echo '<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=' . esc_attr($t['gtm']) . '" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>';
});
/* ---------- ভার্সন ৫.১: Event Match Quality ও COD-র জন্য সিগন্যাল ---------- */
/* ভিজিটর আইডি (external_id) — সব ইভেন্টে একই ব্যক্তিকে চেনাতে */
add_action('template_redirect', function () {
    if (!bijf_is_funnel() || bijf_bot() || headers_sent()) {
        return;
    }
    $t = bijf_tk();
    if (!bijf_trk_active($t) || $t['fb'] === '') {
        return;
    }
    if (!empty($_COOKIE['bijf_xid']) && preg_match('/^[a-z0-9]{16,32}$/', (string) $_COOKIE['bijf_xid'])) {
        return;
    }
    $h = (string) wp_parse_url(home_url(), PHP_URL_HOST);
    $dom = $h !== '' && strpos($h, '.') !== false && !filter_var($h, FILTER_VALIDATE_IP) ? '.' . preg_replace('/^www\./', '', $h) : '';
    $v = strtolower(wp_generate_password(20, false, false));
    setcookie('bijf_xid', $v, ['expires' => time() + 180 * DAY_IN_SECONDS, 'path' => '/', 'domain' => $dom, 'secure' => is_ssl(), 'httponly' => false, 'samesite' => 'Lax']);
    $_COOKIE['bijf_xid'] = $v;
}, 3);
