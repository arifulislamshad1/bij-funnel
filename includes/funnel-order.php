<?php
/**
 * বীজ ফানেল — শিপিং হিসাব ও Purchase ফায়ার
 */
if (!defined('ABSPATH')) {
    exit;
}

function bijf_ship($out, $sub, $pk = null, $fs = false, $mps = null)
{
    $o = bijf_opt();
    if (!empty($o['ship_free']) || $fs) {
        return 0;
    }
    if ((int) $o['ship_min'] > 0 && $sub >= (int) $o['ship_min']) {
        return 0;
    }
    if ($mps !== null) {
        return (float) $mps; /* একাধিক প্রোডাক্ট মোডের ডেলিভারি নিয়ম */
    }
    if ($pk && $pk['ship'] !== null) {
        return (float) $pk['ship'];
    }
    return (float) ($out ? (int) $o['d_out'] : (int) $o['d_in']);
}
function bijf_purchase($ord)
{
    $t = bijf_tk();
    if (!bijf_trk_active($t)) {
        return '';
    }
    if ($ord->get_meta('_bijf_tracked')) {
        return '';
    }
    $ord->update_meta_data('_bijf_tracked', time());
    $ord->save();
    $ids = [];
    $q = 0;
    foreach ($ord->get_items() as $it) {
        $ids[] = (string) $it->get_product_id();
        $q += (int) $it->get_quantity();
    }
    $eid = 'bijf_' . $ord->get_id();
    $v = (float) $ord->get_total();
    return bijf_fire($ord, $ids, $q, $eid, $v);
}
