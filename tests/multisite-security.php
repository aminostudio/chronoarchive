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

global $chronoarchive_plugin;
$plugin = $chronoarchive_plugin;
$main_css = '.main-site-fixture { color: navy; }';
$main_options = array(
    'custom_css' => $main_css,
    'custom_css_approved' => '1',
    'default_format' => 'option',
    'default_select_text' => 'Main site selector',
);
update_option( 'WP_ChronoArchive_options', $main_options );
$plugin->_set_options();
$check( 'Main site loads its own historical shortcode defaults',
    false !== strpos( do_shortcode( '[chronoarchive]' ), 'Main site selector' ) );
$check( 'Old approved CSS is absent from the main site runtime options',
    ! array_key_exists( 'custom_css', $plugin->options ) &&
    ! array_key_exists( 'custom_css_approved', $plugin->options ) );
switch_to_blog( $subsite_id );
$check( 'Switching sites does not copy main site defaults',
    false === strpos( do_shortcode( '[chronoarchive]' ), '<select' ) );
restore_current_blog();
$check( 'Restoring the main site reloads its own defaults',
    false !== strpos( do_shortcode( '[chronoarchive]' ), 'Main site selector' ) );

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

$legacy_css = '.subsite-fixture { color: teal; }';
$legacy_options = array( 'custom_css' => $legacy_css, 'use_cpt_archive' => '1' );
update_option( 'ChronoArchiveoptions', $legacy_options );
$plugin->_set_options();
$check( 'The subsite retains non-CSS settings from its old option key',
    '1' === $plugin->options['use_cpt_archive'] && ! array_key_exists( 'custom_css', $plugin->options ) );

$plugin->admin_init();
$submission = array(
    'custom_css' => '.review-fixture { color: red; }',
    'custom_css_approved' => '1',
    'default_select_text' => 'Subsite selector',
    'default_format' => 'option',
);
update_option( 'chronoarchive_options', $submission );
$stored = get_option( 'chronoarchive_options' );
$check( 'Subsite administrator can save display options but cannot save CSS',
    'Subsite selector' === $stored['default_select_text'] &&
    ! array_key_exists( 'custom_css', $stored ) &&
    ! array_key_exists( 'custom_css_approved', $stored ) );
$check( 'Saving defaults preserves the historical option for recovery',
    $legacy_options === get_option( 'ChronoArchiveoptions' ) );
ob_start();
$plugin->options_page();
$settings = ob_get_clean();
$check( 'Subsite admin sees native CSS guidance and no retired editor',
    false !== strpos( $settings, 'Additional CSS' ) &&
    false === strpos( $settings, $legacy_css ) &&
    false === strpos( $settings, 'chronoarchive-custom-css' ) );
wp_set_current_user( $super_id );
$check( 'Super administrator retains the WordPress edit_css capability', current_user_can( 'edit_css' ) );
update_option( 'chronoarchive_options', array_merge( $submission, array( 'default_type' => 'monthly' ) ) );
$stored = get_option( 'chronoarchive_options' );
$check( 'Super administrator cannot add CSS to the plugin option either',
    'monthly' === $stored['default_type'] && ! array_key_exists( 'custom_css', $stored ) );
$check( 'New option takes precedence over historical defaults',
    false !== strpos( do_shortcode( '[chronoarchive]' ), 'Subsite selector' ) );
do_action( 'wp_enqueue_scripts' );
$check( 'No retired stylesheet is registered on the subsite',
    ! wp_style_is( 'chronoarchive-custom', 'registered' ) );
restore_current_blog();
$check( 'Saving settings in the subsite leaves the main site row intact',
    $main_options === get_option( 'WP_ChronoArchive_options' ) &&
    false !== strpos( do_shortcode( '[chronoarchive]' ), 'Main site selector' ) );
do_action( 'wp_enqueue_scripts' );
$check( 'No retired stylesheet is registered on the main site',
    ! wp_style_is( 'chronoarchive-custom', 'registered' ) );

printf( "\nMultisite authorization: %d passed, %d failed.\n", $passes, $failures );
exit( $failures ? 1 : 0 );
