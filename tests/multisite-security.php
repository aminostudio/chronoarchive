<?php
/**
 * Genuine WordPress multisite authorization regression, run on disposable CI.
 *
 * Usage:
 * wp eval-file wp-content/plugins/chronoarchive/tests/multisite-security.php
 *
 * @package ChronoArchive
 */
if ( ! defined( 'ABSPATH' ) || ! is_multisite() ) {
    fwrite( STDERR, "ABORT: WordPress multisite required.\n" );
    exit( 2 );
}

if ( 'chronoarchive-multisite-ci' !== get_blog_option( get_main_site_id(), 'blogname' ) ) {
    fwrite( STDERR, "ABORT: site is not isolated CI WordPress.\n" );
    exit( 2 );
}

$passes = 0;
$failures = 0;
$check = static function ( $name, $condition ) use ( &$passes, &$failures ) {
    if ( $condition ) {
        ++$passes;
        echo "PASS: {$name}\n";
    } else {
        ++$failures;
        echo "FAIL: {$name}\n";
    }
};

$sites = get_sites( array( 'number' => 20 ) );
$main_site = get_main_site_id();
$subsite_id = null;
foreach ( $sites as $site ) {
    if ( (int) $site->blog_id !== (int) $main_site ) {
        $subsite_id = (int) $site->blog_id;
        break;
    }
}
$check( 'Secondary site exists', null !== $subsite_id );
if ( null === $subsite_id ) {
    exit( 1 );
}

$super_id = 1;
$check( 'Network super administrator is configured', is_super_admin( $super_id ) );

$plugin = new WP_Plugin_ChronoArchive();
$main_css = '.main-site{color:navy}';
update_option( 'WP_ChronoArchive_options', array(
    'custom_css' => $main_css,
    'custom_css_approved' => '1',
    'default_format' => 'option',
    'default_select_text' => 'Main site selector',
) );
$plugin->_set_options();
$check( 'Main site uses its own shortcode defaults', false !== strpos(
    do_shortcode( '[chronoarchive]' ), 'Main site selector'
) );
switch_to_blog( $subsite_id );
$check( 'Switching sites does not copy main site options or CSS approval',
    '' === $plugin->options['custom_css'] &&
    '' === $plugin->options['custom_css_approved'] &&
    false === strpos( do_shortcode( '[chronoarchive]' ), '<select' ) );
$plugin->plugin_enqueue_styles();
$check( 'Switched subsite does not enqueue the main site CSS',
    ! wp_style_is( 'chronoarchive-custom', 'enqueued' ) );
restore_current_blog();
$check( 'Restoring the main site reloads its own defaults and CSS',
    $main_css === $plugin->options['custom_css'] &&
    '1' === $plugin->options['custom_css_approved'] &&
    false !== strpos( do_shortcode( '[chronoarchive]' ), 'Main site selector' ) );
delete_option( 'WP_ChronoArchive_options' );

$subadmin = wp_insert_user( array(
    'user_login' => 'ca_ci_subadmin',
    'user_pass' => wp_generate_password( 36 ),
    'user_email' => 'ca-subadmin@example.test',
    'role' => 'subscriber',
) );
if ( is_wp_error( $subadmin ) ) {
    fwrite( STDERR, "ABORT: cannot create disposable user.\n" );
    exit( 1 );
}
add_user_to_blog( $subsite_id, $subadmin, 'administrator' );
$check( 'Subsite administrator is not super administrator', ! is_super_admin( $subadmin ) );

switch_to_blog( $subsite_id );
wp_set_current_user( $subadmin );
$check( 'Subsite administrator can manage options', current_user_can( 'manage_options' ) );
$check( 'Subsite administrator cannot edit unfiltered CSS', ! current_user_can( 'edit_css' ) );

$legacy_css = '.legacy{color:teal}';
update_option( 'ChronoArchiveoptions', array(
    'custom_css' => $legacy_css,
    'use_cpt_archive' => '1',
) );
$plugin->_set_options();
$plugin->plugin_enqueue_styles();
$check( 'Legacy unapproved network CSS is not loaded',
    ! wp_style_is( 'chronoarchive-custom', 'enqueued' ) );

$submitted = $plugin->sanitize_settings( array(
    'custom_css' => '.untrusted{background:url(https://other.invalid/path)}',
    'custom_css_approved' => '1',
    'use_cpt_archive' => '',
) );
$check( 'Subsite admin cannot change previously stored CSS',
    $legacy_css === $submitted['custom_css'] );
$check( 'Subsite admin cannot forge CSS approval',
    '' === $submitted['custom_css_approved'] );
$check( 'Non-CSS options remain editable',
    '' === $submitted['use_cpt_archive'] );
update_option( 'WP_ChronoArchive_options', $submitted );
$check( 'First save preserves CSS loaded from the historic option key',
    $legacy_css === get_option( 'WP_ChronoArchive_options' )['custom_css'] );

ob_start();
$plugin->options_page();
$settings = ob_get_clean();
$check( 'Subsite admin sees CSS setting disabled',
    false !== strpos( $settings, 'chronoarchive-custom-css' ) &&
    false !== strpos( $settings, 'disabled=' ) );

wp_set_current_user( $super_id );
$check( 'Super admin may edit CSS', current_user_can( 'edit_css' ) );

// Network-active Annual Archive is a distinct collision case from a
// single-site activation. Simulate it in disposable CI and restore the
// network activation record immediately afterwards.
$existing_network_plugins = get_site_option( 'active_sitewide_plugins', array() );
$existing_network_plugins = is_array( $existing_network_plugins ) ? $existing_network_plugins : array();
ob_start();
$plugin->legacy_plugin_conflict_notice();
$no_network_conflict = ob_get_clean();
$check( 'No network predecessor notice without a collision', '' === $no_network_conflict );
$simulated_network_plugins = $existing_network_plugins;
$simulated_network_plugins['anual-archive/annual_archive.php'] = time();
update_site_option( 'active_sitewide_plugins', $simulated_network_plugins );
ob_start();
$plugin->legacy_plugin_conflict_notice();
$network_conflict = ob_get_clean();
$check( 'Super admin sees network-wide legacy shortcode conflict',
    false !== strpos( $network_conflict, 'notice-warning' ) &&
    false !== strpos( $network_conflict, '[archives]' ) &&
    false !== strpos( $network_conflict, '[arcpromat]' ) );
update_site_option( 'active_sitewide_plugins', $existing_network_plugins );

$approved = $plugin->sanitize_settings( array(
    'custom_css' => '.reviewed{color:navy}',
    'use_cpt_archive' => '1',
) );
$check( 'Super admin authorizes reviewed CSS', '1' === $approved['custom_css_approved'] );
update_option( 'WP_ChronoArchive_options', $approved );
$plugin->_set_options();
$plugin->plugin_enqueue_styles();
$css = wp_styles()->get_data( 'chronoarchive-custom', 'after' );
$check( 'Approved network CSS is delivered via the Styles API',
    is_array( $css ) && false !== strpos( implode( "\n", $css ), '.reviewed' ) );

wp_set_current_user( $subadmin );
$forged = $plugin->sanitize_settings( array(
    'custom_css' => '.override{color:red}',
    'custom_css_approved' => '',
    'use_cpt_archive' => '',
) );
$check( 'Later restricted save preserves CSS and approval',
    $approved['custom_css'] === $forged['custom_css'] &&
    '1' === $forged['custom_css_approved'] );

delete_option( 'WP_ChronoArchive_options' );
delete_option( 'ChronoArchiveoptions' );
restore_current_blog();

printf( "\nMultisite authorization: %d passed, %d failed.\n", $passes, $failures );
exit( $failures ? 1 : 0 );
