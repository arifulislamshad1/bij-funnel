<?php
/**
 * বীজ ফানেল — আচরণ ট্র্যাকিং (v6.4)
 *
 * কোন এলিমেন্টে কতবার ক্লিক, কত % স্ক্রল, কতক্ষণ পেজে ছিল — সব Facebook-এ কাস্টম ইভেন্ট:
 *   ElementClick  প্রতিটি ক্লিক (এলিমেন্টের নাম, ধরন, সেকশন, এই এলিমেন্টে কত নম্বর ক্লিক, মোট ক্লিক)
 *   ScrollDepth   ১০%, ২০% … ১০০% স্ক্রল (প্রতিটি একবার)
 *   TimeOnPage    সক্রিয় থাকার সময় (৫, ১০, ১৫, ৩০, ৪৫, ৬০, ৯০, ১২০, ১৮০, ৩০০ সেকেন্ড)
 *   PageExit      পেজ ছাড়ার সময় সারাংশ (মোট সেকেন্ড, সর্বোচ্চ স্ক্রল %, মোট ক্লিক, সবচেয়ে বেশি ক্লিক হওয়া এলিমেন্ট)
 *
 * ব্রাউজার Pixel (trackCustom) + সার্ভার CAPI (একই event_id → ডিডুপ্লিকেশন)।
 * সার্ভারে ইভেন্ট ব্যাচ করে পাঠানো হয় (এক রিকোয়েস্টে অনেক ইভেন্ট) — সাইট ধীর হয় না, লগও ভরে না।
 * ব্যক্তিগত তথ্য (নাম/ফোন/ঠিকানা) এই ইভেন্টে কখনও যায় না — শুধু এলিমেন্টের নাম।
 */
if (!defined('ABSPATH')) {
    exit;
}

/* কোন ইভেন্ট ও কোন প্যারামিটার সার্ভারে গ্রহণযোগ্য */
function bijf_eng_events()
{
    return ['ElementClick', 'ScrollDepth', 'TimeOnPage', 'PageExit'];
}
function bijf_eng_on($t = null)
{
    $t = $t ?: bijf_tk();
    $o = bijf_opt();
    return !empty($o['eng_on']) && $t['fb'] !== '';
}

/* ব্রাউজার স্ক্রিপ্ট — wp_head-এর Pixel স্ক্রিপ্টের ভেতরে বসে (bijfD, bijfId আগেই তৈরি থাকে) */
function bijf_eng_js()
{
    return <<<'J'
(function(){var D=window.bijfD,W=window,doc=document;if(!D||!W.bijfId)return;
var LIM=90,sent=0,Q=[],ft=0,clicks=0,ec={},maxS=0,act=0,fired={},tfired={},exits=0,lastExit='',lastLab={c:null,t:0},tick=0;
var dev=/Mobi|Android|iPhone|iPad/i.test(navigator.userAgent)?'mobile':'desktop';
var TS=[5,10,15,30,45,60,90,120,180,300];
function pt(){return doc.getElementById('bf-f')?'landing':'other'}
function mix(a,b){var o={},k;for(k in a)o[k]=a[k];for(k in b)o[k]=b[k];return o}
function base(){return{seconds_on_page:act,max_scroll_percent:maxS,click_count:clicks,device:dev,page_type:pt()}}
function flush(){clearTimeout(ft);ft=0;if(!Q.length)return;var b=Q.splice(0,40),x=new FormData();x.append('action','bijf_eng');x.append('_n',D.k);x.append('url',location.href);x.append('ev',JSON.stringify(b));
var ok=false;try{if(navigator.sendBeacon)ok=navigator.sendBeacon(D.aj,x)}catch(e){}
if(!ok){try{fetch(D.aj,{method:'POST',body:x,keepalive:true,credentials:'same-origin'})}catch(e){}}
if(Q.length)ft=setTimeout(flush,1000)}
function ev(n,p,force){if(sent>=LIM&&!force)return;sent++;var id=W.bijfId(),cd=mix(base(),p||{});
try{if(W.fbq)fbq('trackCustom',n,cd,{eventID:id})}catch(e){}
if(D.s){Q.push({n:n,i:id,t:Math.floor(Date.now()/1000),d:cd});if(!ft)ft=setTimeout(flush,4000)}}
/* ---- স্ক্রল % (০% = উপরে, ১০০% = একদম নিচে) ---- */
var st=0;function sc(){st=0;var h=Math.max(doc.documentElement.scrollHeight,doc.body?doc.body.scrollHeight:0)-W.innerHeight;if(h<=0)return;var y=W.pageYOffset||doc.documentElement.scrollTop||0,p=Math.min(100,Math.max(0,Math.round(y/h*100)));if(p>maxS)maxS=p;
for(var m=10;m<=100;m+=10){if(maxS>=m&&!fired[m]){fired[m]=1;ev('ScrollDepth',{scroll_percent:m})}}}
W.addEventListener('scroll',function(){if(!st)st=setTimeout(sc,150)},{passive:true});
/* ---- সক্রিয় সময় (ট্যাব দেখা না গেলে গণনা বন্ধ) ---- */
tick=setInterval(function(){if(doc.visibilityState&&doc.visibilityState!=='visible')return;act++;
for(var i=0;i<TS.length;i++){if(act>=TS[i]&&!tfired[TS[i]]){tfired[TS[i]]=1;ev('TimeOnPage',{seconds_on_page:TS[i]})}}
if(act>=600)clearInterval(tick)},1000);
/* ---- ক্লিক ---- */
var SEC=[['.nav','header'],['.mb','sticky_bar'],['.hero','hero'],['.ts','trust_strip'],['.cmb','combo_list'],['.grid','product_cards'],['.ben','benefits'],['#order','order_form'],['details','faq'],['.done','thank_you'],['footer','footer']];
function sec(el){for(var i=0;i<SEC.length;i++){try{if(el.closest(SEC[i][0]))return SEC[i][1]}catch(e){}}return 'page'}
function lab(el){var t=(el.tagName||'').toLowerCase(),h=t==='a'?(el.getAttribute('href')||''):'',v=el.getAttribute&&el.getAttribute('data-bt');
if(v)return v;
if(h.indexOf('tel:')===0)return 'phone_call';if(h.indexOf('wa.me')>-1||h.indexOf('whatsapp')>-1)return 'whatsapp';if(h==='#order')return 'cta_order';
if(t==='input'&&(el.type==='radio'||el.type==='checkbox'))return (el.name||el.id||t)+'='+(el.value||'')+(el.checked?'':'(off)');
if(t==='input'||t==='textarea'||t==='select')return el.id||el.name||t;
if(t==='button'&&el.form&&el.form.id==='bf-f'&&el.type==='submit')return 'submit_order';
v=el.getAttribute&&(el.getAttribute('aria-label')||el.id);if(v)return v;
v=(el.innerText||el.textContent||'').replace(/\s+/g,' ').trim();if(v)return v.slice(0,40);
return t+(typeof el.className==='string'&&el.className?'.'+el.className.split(' ')[0]:'')}
doc.addEventListener('click',function(e){try{var t=e.target;if(!t||t.nodeType!==1)t=t&&t.parentElement;if(!t)return;
var el=t.closest('a,button,summary,label,input,select,textarea,[data-bt],.cl li,.card,.sale,.pill,.ts>div,.tot')||t,now=Date.now();
/* label ক্লিকে ব্রাউজার ভেতরের input-এও ক্লিক পাঠায় — দুইবার গোনা এড়ানো */
if(el.tagName==='LABEL'){lastLab={c:el.control||el.querySelector('input,select,textarea'),t:now}}
else if(lastLab.c&&el===lastLab.c&&now-lastLab.t<120){lastLab={c:null,t:0};return}
var key=sec(el)+'|'+lab(el);clicks++;ec[key]=(ec[key]||0)+1;
/* একই এলিমেন্টে বারবার ক্লিক হলে প্রথম ৫টি ইভেন্ট যায়; বাকিগুলো গণনায় থাকে (PageExit-এ) */
if(ec[key]<=5)ev('ElementClick',{element:lab(el),element_type:(el.tagName||'').toLowerCase(),section:sec(el),element_click_no:ec[key]})}catch(x){}},true);
/* ---- পেজ ছাড়ার সারাংশ ---- */
function top(){var a=[],k;for(k in ec)a.push([k,ec[k]]);a.sort(function(x,y){return y[1]-x[1]});return a.slice(0,5).map(function(x){return x[0]+':'+x[1]}).join(', ').slice(0,200)}
function bye(){var sig=act+'|'+maxS+'|'+clicks;if(sig===lastExit||exits>=3)return;lastExit=sig;exits++;ev('PageExit',{total_clicks:clicks,top_elements:top()},true);flush()}
doc.addEventListener('visibilitychange',function(){if(doc.visibilityState==='hidden')bye()});
W.addEventListener('pagehide',bye);
})();
J;
}

/* ---------- সার্ভার: ব্যাচ করে Facebook CAPI-তে পাঠানো ---------- */
add_action('wp_ajax_nopriv_bijf_eng', 'bijf_eng_ajax');
add_action('wp_ajax_bijf_eng', 'bijf_eng_ajax');
function bijf_eng_ajax()
{
    $t = bijf_tk();
    if (bijf_trk_active($t) && bijf_eng_on($t) && $t['sst'] && $t['all'] && $t['tok'] && wp_verify_nonce(wp_unslash($_POST['_n'] ?? ''), 'bijf_js') && !bijf_bot() && bijf_rl('eng', 1500)) {
        $url = esc_url_raw(wp_unslash($_POST['url'] ?? ''));
        $hh = wp_parse_url($url, PHP_URL_HOST);
        if (!$hh || $hh !== wp_parse_url(home_url(), PHP_URL_HOST)) {
            $url = home_url('/');
        }
        $list = json_decode((string) wp_unslash($_POST['ev'] ?? '[]'), true);
        $events = bijf_eng_build(is_array($list) ? $list : [], $url);
        if ($events) {
            bijf_defer(function () use ($t, $events) {
                bijf_eng_post($t, $events);
            });
        }
    }
    wp_send_json_success();
}
/* ব্রাউজার থেকে আসা তালিকা → যাচাই করা CAPI ইভেন্টের তালিকা */
function bijf_eng_build($list, $url)
{
    $num = ['seconds_on_page', 'max_scroll_percent', 'scroll_percent', 'click_count', 'element_click_no', 'total_clicks'];
    $str = ['element', 'element_type', 'section', 'device', 'page_type', 'top_elements'];
    $ud = bijf_ud(null, $url);
    $out = [];
    foreach (array_slice($list, 0, 40) as $x) {
        if (!is_array($x)) {
            continue;
        }
        $n = (string) ($x['n'] ?? '');
        $id = substr(preg_replace('/[^A-Za-z0-9_\-]/', '', (string) ($x['i'] ?? '')), 0, 64);
        if (!in_array($n, bijf_eng_events(), true) || $id === '') {
            continue;
        }
        $ts = (int) ($x['t'] ?? 0);
        if ($ts < time() - 1800 || $ts > time() + 60) {
            $ts = time();
        }
        $cd = [];
        $d = is_array($x['d'] ?? null) ? $x['d'] : [];
        foreach ($num as $k) {
            if (isset($d[$k]) && is_numeric($d[$k])) {
                $cd[$k] = max(0, min(100000, (int) $d[$k]));
            }
        }
        foreach ($str as $k) {
            if (isset($d[$k]) && is_scalar($d[$k])) {
                $cd[$k] = mb_substr(sanitize_text_field((string) $d[$k]), 0, 200);
            }
        }
        $out[] = ['event_name' => $n, 'event_time' => $ts, 'event_id' => $id, 'event_source_url' => $url, 'action_source' => 'website', 'user_data' => $ud, 'custom_data' => $cd];
    }
    return $out;
}
function bijf_eng_post($t, $events)
{
    $body = ['data' => $events];
    if ($t['test']) {
        $body['test_event_code'] = $t['test'];
    }
    $r = wp_remote_post('https://graph.facebook.com/' . BIJF_FBV . '/' . $t['fb'] . '/events', ['timeout' => 5, 'headers' => ['Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . $t['tok']], 'body' => wp_json_encode($body)]);
    $code = 'ERR';
    $resp = '';
    $ok = false;
    if (is_wp_error($r)) {
        $resp = $r->get_error_message();
    } else {
        $code = wp_remote_retrieve_response_code($r);
        $resp = wp_remote_retrieve_body($r);
        $j = json_decode($resp, true);
        $ok = $code === 200 && is_array($j) && !empty($j['events_received']);
    }
    /* লগ টেবিল ভরে না যায় (Purchase লগ সরে যাবে) — তাই সফল হলে শুধু Test code চালু থাকলে লগ; ব্যর্থ হলে সবসময় */
    if ($ok && !$t['test']) {
        return true;
    }
    $names = [];
    foreach ($events as $e) {
        $names[] = $e['event_name'];
    }
    $note = $ok ? 'আচরণ ইভেন্ট (' . implode(', ', array_slice(array_unique($names), 0, 6)) . ') — Test Events ট্যাবে দেখুন।' : '❌ আচরণ ইভেন্ট Facebook নেয়নি — নিচের রেসপন্স দেখুন (Purchase প্রভাবিত নয়)।';
    bijf_log('Facebook CAPI', 'Engagement ×' . count($events), $events[0]['event_id'] ?? '', '', $ok ? 'SENT' : 'FAILED', $code, $resp, $body, $note);
    return $ok;
}
