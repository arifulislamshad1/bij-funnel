<?php
/*
Plugin Name: বীজ ফানেল (WooCommerce)
Description: ল্যান্ডিং → চেকআউট → থ্যাংক-ইউ ফানেল। প্রোডাক্ট ও অর্ডার WooCommerce-এ। Facebook CAPI / GA4 / TikTok ট্র্যাকিং, অসম্পূর্ণ অর্ডার, আপসেল, অ্যানালিটিক্স — সব বাংলাদেশ সময়ে (BDT)।
Version: 7.8
Requires at least: 6.0
Requires PHP: 7.4
Requires Plugins: woocommerce
Text Domain: bij-funnel
*/

if (!defined('ABSPATH')) {
    exit;
}

define('BIJF_VERSION', '7.8');
define('BIJF_FILE', __FILE__);
define('BIJF_DIR', plugin_dir_path(__FILE__));
define('BIJF_URL', plugin_dir_url(__FILE__));
define('BIJF_DBV', '4'); // ডেটাবেস স্কিমা ভার্সন (টেবিল বদলালে বাড়ান)

/* WooCommerce HPOS (High-Performance Order Storage) সামঞ্জস্য */
add_action('before_woocommerce_init', function () {
    if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', BIJF_FILE, true);
    }
});

/*
 * মডিউল লোড — ক্রম গুরুত্বপূর্ণ নয় (সব ফাংশন হুক চালুর আগেই লোড হয়), তবে
 * helpers ও schema সবার আগে রাখা হয়েছে।
 *
 *   helpers            সাধারণ হেল্পার, BD সময়, IP/বট, লক, ডিফার
 *   schema             সব সেটিংসের তালিকা (লেবেল, ধরন, ডিফল্ট)
 *   install            ডেটাবেস টেবিল ও ভার্সন মাইগ্রেশন
 *   admin-ui           নতুন সেটিংস UI (উইজার্ড, ড্যাশবোর্ড, রিপিটার, ট্র্যাকিং কার্ড)
 *   admin-settings     সেটিংস সেভ, প্রথম সেটআপ, হোম পেজ সিঙ্ক
 *   tracking-frontend  ব্রাউজার Pixel/GTM স্ক্রিপ্ট, কুকি
 *   tracking-server    Meta CAPI, GA4, ওয়েবহুক, ক্যানসেল/ডেলিভারি সিগন্যাল, লগ
 *   engagement         আচরণ ট্র্যাকিং — ক্লিক / স্ক্রল % / সময় → Facebook কাস্টম ইভেন্ট (Pixel + CAPI)
 *   funnel-page        টেমপ্লেট, CSS, ল্যান্ডিং/চেকআউট/থ্যাংক-ইউ, অর্ডার সাবমিট
 *   funnel-order       শিপিং হিসাব ও Purchase ফায়ার
 *   funnel-extras      প্যাক, A/B টেস্ট, কুপন, এক্সট্রা প্রোডাক্ট
 *   offers             আপসেল / ডাউনসেল
 *   leads-stats        অসম্পূর্ণ অর্ডার ক্যাপচার ও ভিজিট কাউন্টার
 *   leads-actions      অসম্পূর্ণ অর্ডার এডিট / Purchase পাঠান / অ্যাপ্রুভ → WooCommerce অর্ডার; সব ডিভাইসে অটোফিল
 *   notifications      Telegram / WhatsApp অর্ডার অ্যালার্ট
 *   admin-leads-stats  অসম্পূর্ণ অর্ডার ও অ্যানালিটিক্স পেজ
 *   admin-health       "সব ঠিক আছে?" চেক পেজ
 *   admin-log          ট্র্যাকিং লগ পেজ (ফিল্টার, সার্চ, পেজিনেশন)
 */
foreach ([
    'helpers',
    'schema',
    'install',
    'admin-ui',
    'admin-settings',
    'tracking-frontend',
    'tracking-server',
    'engagement',
    'funnel-page',
    'funnel-order',
    'funnel-extras',
    'offers',
    'leads-stats',
    'leads-actions',
    'notifications',
    'admin-leads-stats',
    'admin-health',
    'admin-log',
] as $bijf_module) {
    require_once BIJF_DIR . 'includes/' . $bijf_module . '.php';
}
unset($bijf_module);
