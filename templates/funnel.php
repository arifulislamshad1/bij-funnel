<?php if(!defined('ABSPATH'))exit;?><!doctype html>
<html <?php language_attributes();?>><head><meta charset="<?php bloginfo('charset');?>"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<?php remove_action('wp_head','_block_template_viewport_meta_tag',0);if(!current_theme_supports('title-tag')&&!has_action('wp_head','_block_template_render_title_tag'))echo '<title>'.esc_html(wp_get_document_title()).'</title>';?>
<?php wp_head();?><style>html,body{margin:0!important;padding:0!important;max-width:none!important}body{background:#fff}</style></head>
<body <?php body_class();?>><?php if(function_exists('wp_body_open'))wp_body_open();
echo '<main id="bf-main">';while(have_posts()){the_post();echo do_shortcode(get_the_content());}echo '</main>';wp_footer();?></body></html>
