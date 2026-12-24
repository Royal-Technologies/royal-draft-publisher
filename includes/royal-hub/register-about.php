<?php
if (!defined('ABSPATH')) { exit; }

add_action('admin_menu', function () {
    if (!(true)) { return; }
    // Skip duplicate menu if already registered (e.g. Post2Social + Pro).
    if (isset($GLOBALS['submenu']['options-general.php'])) {
        foreach ($GLOBALS['submenu']['options-general.php'] as $item) {
            if (isset($item[2]) && $item[2] === 'royal-draft-publisher-about') { return; }
        }
    }
    add_submenu_page(
        'options-general.php',
        'Royal Draft Publisher — About Royal Technologies',
        'Draft Publisher About',
        'manage_options',
        'royal-draft-publisher-about',
        function () {
            require_once __DIR__ . '/class-royal-hub-client.php';
            require_once __DIR__ . '/class-royal-hub-about.php';
            $plugin_main = dirname(dirname(__DIR__)) . '/royal-draft-publisher.php';
            $ver = '26.12.24';
            echo '<div class="wrap">';
            Royal_Hub_About::render([
                'slug'       => 'royal-draft-publisher',
                'name'       => 'Royal Draft Publisher',
                'version'    => $ver,
                'logo_url'   => plugins_url('includes/royal-hub/royal-logo.png', $plugin_main),
                'plugin_url' => 'https://www.royaltechbd.com/plugins/',
                'license'    => 'free',
            ]);
            echo '</div>';
        }
    );
}, 99);

add_filter('plugin_action_links_' . plugin_basename(dirname(dirname(__DIR__)) . '/royal-draft-publisher.php'), function ($links) {
    $url = admin_url('admin.php?page=royal-draft-publisher-about');
    if ('options-general.php' === 'options-general.php') {
        $url = admin_url('options-general.php?page=royal-draft-publisher-about');
    }
    $links[] = '<a href="' . esc_url($url) . '">About</a>';
    return $links;
});
