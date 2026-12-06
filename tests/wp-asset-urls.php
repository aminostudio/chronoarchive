<?php
/**
 * Check all distributed assets with WordPress's actual plugin loaders.
 *
 * @package ChronoArchive
 */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'chronoarchive-ci' !== get_option( 'blogname' ) ) {
    exit( 2 );
}

$mode = $args[0] ?? '';
if ( ! in_array( $mode, array( 'standard', 'must-use' ), true ) || ! defined( 'CHRONOARCHIVE_PLUGIN_FILE' ) ) {
    WP_CLI::error( 'Expected a loaded ChronoArchive plugin and a fixture loader type.' );
}
$plugin_dir = 'must-use' === $mode ? WPMU_PLUGIN_DIR : WP_PLUGIN_DIR;
$plugin_url = 'must-use' === $mode ? WPMU_PLUGIN_URL : WP_PLUGIN_URL;
$expected_file = "$plugin_dir/chronoarchive/chronoarchive.php";
if ( $expected_file !== CHRONOARCHIVE_PLUGIN_FILE ) {
    WP_CLI::error( "ChronoArchive did not load from the expected $mode directory." );
}

global $chronoarchive_plugin;
$enqueue_admin = array( $chronoarchive_plugin, 'archive_admin_js_scripts' );
if ( false === has_action( 'admin_enqueue_scripts', $enqueue_admin ) ) {
    WP_CLI::error( 'ChronoArchive did not register its admin asset callback.' );
}
$chronoarchive_plugin->archive_admin_js_scripts( 'settings_page_chronoarchive_options' );
$chronoarchive_plugin->archive_admin_js_scripts( 'widgets.php' );
do_shortcode( '[chronoarchive format="option"]' );
$assets = array(
    array( wp_styles(), 'chronoarchive_admin', 'assets/css/admin-settings.css' ),
    array( wp_scripts(), 'chronoarchive_admin', 'assets/js/admin-settings.js' ),
    array( wp_scripts(), 'chronoarchive_widget_admin', 'js/widget_form.js' ),
    array( wp_scripts(), 'chronoarchive_dropdown', 'assets/js/archive-dropdown.js' ),
);
foreach ( $assets as list( $registry, $handle, $path ) ) {
    $registered = $registry->registered[ $handle ] ?? null;
    if ( ! $registered || "$plugin_url/chronoarchive/$path" !== $registered->src ||
        ChronoArchive_Plugin::VERSION !== $registered->ver ||
        ! is_file( plugin_dir_path( CHRONOARCHIVE_PLUGIN_FILE ) . $path ) ) {
        WP_CLI::error( "Invalid $mode asset registration: $path" );
    }
    WP_CLI::log( "PASS: $mode assets use the WordPress URL and candidate version for $path" );
}
