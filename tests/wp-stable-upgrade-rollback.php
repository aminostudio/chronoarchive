<?php
/**
 * Persist and verify ordinary WordPress data across the stable slug change.
 *
 * @package ChronoArchive
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
    exit( 2 );
}

$home = wp_parse_url( get_option( 'home' ) );
$home_path = untrailingslashit( $home['path'] ?? '' );
if ( 'chronoarchive-stable-transition' !== get_option( 'blogname' ) ||
    'http' !== ( $home['scheme'] ?? '' ) ||
    ! in_array( ( $home['host'] ?? '' ), array( 'localhost', '127.0.0.1' ), true ) ||
    ! in_array( ( $home['port'] ?? 80 ), array( 80, 8096 ), true ) ||
    // Recent WP-CLI versions may add the install directory to a loopback URL.
    ! in_array( $home_path, array( '', '/' . wp_basename( ABSPATH ) ), true ) ) {
    WP_CLI::error( 'Expected a dedicated ChronoArchive loopback transition site.' );
}
if ( 'guard' === $args[0] ) {
    WP_CLI::log( 'PASS: disposable transition site guard' );
    return;
}

$options = array(
    'use_cpt_archive' => '1',
    'custom_css'     => '.archive-test { color: navy; }',
    'custom_css_approved' => '1',
    'default_type'   => 'monthly',
);
$widget = array(
    'title'     => 'Saved LAB archive widget',
    'type'      => 'yearly',
    'format'    => 'html',
    'showcount' => 1,
);
$sidebars = array(
    'wp_inactive_widgets' => array( 'chronoarchive_widget-2' ),
    'array_version'       => 3,
);
$shortcodes = '[chronoarchive type="yearly"] [archives type="yearly"] [arcpromat type="yearly"]';
$title = 'ChronoArchive transition fixture';
$assert = static function ( $condition, $message ) {
    if ( ! $condition ) {
        WP_CLI::error( $message );
    }
    WP_CLI::log( "PASS: $message" );
};

if ( 'seed' === $args[0] ) {
    update_option( 'WP_ChronoArchive_options', $options );
    update_option( 'widget_chronoarchive_widget', array( 2 => $widget, '_multiwidget' => 1 ) );
    update_option( 'sidebars_widgets', $sidebars );
    $fixture = wp_insert_post(
        array(
            'post_title'   => $title,
            'post_content' => $shortcodes,
            'post_date'    => '2019-12-28 10:00:00',
            'post_status'  => 'publish',
        ),
        true
    );
    $assert( is_int( $fixture ) && $fixture > 0, 'published dated fixture saved' );
    update_option( 'chronoarchive_transition_fixture', $fixture );
    return;
}

$assert( 'verify' === $args[0] && in_array( count( $args ), array( 3, 4 ), true ), 'verification arguments' );
list( , $version, $slug ) = $args;
$basename = "$slug/chronoarchive.php";
$assert( array( $basename ) === get_option( 'active_plugins' ), 'one active plugin at the expected case-sensitive basename' );
require_once ABSPATH . 'wp-admin/includes/plugin.php';
$metadata = get_plugin_data( WP_PLUGIN_DIR . '/' . $basename );
$assert( $version === $metadata['Version'], "active file reports version $version" );
$assert( $options === get_option( 'WP_ChronoArchive_options' ), 'ChronoArchive options preserved' );
$widgets = get_option( 'widget_chronoarchive_widget' );
$assert( $widget === ( $widgets[2] ?? null ), 'saved classic widget options preserved' );
$assert( $sidebars === get_option( 'sidebars_widgets' ), 'widget assignment preserved' );
$post = get_post( (int) get_option( 'chronoarchive_transition_fixture' ) );
$assert( $post && $title === $post->post_title && 'publish' === $post->post_status && $shortcodes === $post->post_content, 'published fixture and saved shortcodes preserved' );

$output = do_shortcode( '[chronoarchive type="yearly"]' );
$assert( false !== strpos( $output, '>2019<' ), 'branded shortcode renders the published fixture' );
$reviewed = 'reviewed' === ( $args[3] ?? '' );
foreach ( array( 'archives', 'arcpromat' ) as $tag ) {
    $example = "[$tag type=\"yearly\"]";
    if ( $reviewed ) {
        $assert( ! shortcode_exists( $tag ) && do_shortcode( $example ) === $example,
            "[$tag] remains available to other plugins and saved content stays intact" );
    } else {
        $assert( false !== strpos( do_shortcode( $example ), '>2019<' ), "baseline still renders through [$tag]" );
    }
}

if ( $reviewed ) {
    global $chronoarchive_plugin;
    $assert( 'monthly' === $chronoarchive_plugin->options['default_type'], 'supported defaults fall back to the old settings' );
    $assert( ! array_key_exists( 'custom_css', $chronoarchive_plugin->options ), 'saved CSS is absent from candidate runtime settings' );
    do_action( 'wp_enqueue_scripts' );
    $assert( ! wp_style_is( 'chronoarchive-custom', 'registered' ), 'candidate does not register old inline CSS' );
    $chronoarchive_plugin->admin_init();
    update_option( 'chronoarchive_options', array( 'default_type' => 'weekly', 'custom_css' => $options['custom_css'] ) );
    $assert( 'weekly' === get_option( 'chronoarchive_options' )['default_type'] &&
        ! array_key_exists( 'custom_css', get_option( 'chronoarchive_options' ) ), 'candidate saves only the current option fields' );
    $assert( $options === get_option( 'WP_ChronoArchive_options' ), 'old CSS and defaults remain recoverable after saving candidate settings' );
}

ob_start();
the_widget( 'ChronoArchive_Widget', $widgets[2] );
$output = ob_get_clean();
$assert( false !== strpos( $output, $widget['title'] ) && false !== strpos( $output, '>2019<' ), 'saved classic widget renders the fixture' );
