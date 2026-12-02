<?php
/**
 * Real WordPress regression checks. Runs ONLY in disposable GitHub Actions WP.
 *
 * Run: wp eval-file wp-content/plugins/chronoarchive/tests/wp-integration.php
 *      --path=/tmp/chrono-wp
 *
 * @package ChronoArchive
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit( 1 );
}
global $wpdb;
// WP loads plugin sources inside its loader scope; their variables are not global.
$plugin_under_test = new WP_Plugin_ChronoArchive();

$passed = 0;
$failed = 0;
$fixture_ids = array();
$assert = static function ( $name, $condition ) use ( &$passed, &$failed ) {
    if ( $condition ) {
        ++$passed;
        echo "PASS: {$name}\n";
    } else {
        ++$failed;
        echo "FAIL: {$name}\n";
    }
};

// Independent site, never run this file against Amino #LAB or a client database.
if ( 'chronoarchive-ci' !== get_option( 'blogname' ) ) {
    fwrite( STDERR, "ABORT: site is not the disposable ChronoArchive CI instance.\n" );
    exit( 2 );
}

update_option( 'start_of_week', 1 ); // Monday, including cross-year weeks.
foreach ( range( 1997, 2026 ) as $year ) {
    $id = wp_insert_post( array(
        'post_title'   => 'CA-CI Fixture ' . $year,
        'post_content' => 'Synthetic archive content.',
        'post_date'    => sprintf( '%04d-01-02 12:00:00', $year ),
        'post_status'  => 'publish',
        'post_type'    => 'post',
    ), true );
    if ( is_wp_error( $id ) ) {
        throw new RuntimeException( 'Unable to create fixture for ' . $year . ': ' . $id->get_error_message() );
    }
    $fixture_ids[] = $id;
}
$boundary_ids = array();
foreach ( array( '2019-12-31 12:00:00', '2020-01-01 12:00:00' ) as $date ) {
    $id = wp_insert_post( array(
        'post_title' => 'CA-CI Boundary ' . $date,
        'post_date' => $date,
        'post_status' => 'publish',
        'post_type' => 'post',
    ), true );
    if ( is_wp_error( $id ) ) {
        throw new RuntimeException( 'Unable to create weekly boundary fixture' );
    }
    $fixture_ids[] = $id;
    $boundary_ids[] = $id;
}

// Exercise real MariaDB in strict grouping mode before the ordinary archive
// render suite. WordPress normally removes ONLY_FULL_GROUP_BY from its SQL
// session, so errors in grouping can otherwise remain invisible in CI.
$previous_sql_mode = (string) $wpdb->get_var( 'SELECT @@SESSION.sql_mode' );
$strict_query = $wpdb->query( "SET SESSION sql_mode = 'ONLY_FULL_GROUP_BY'" );
$strict_enabled = false !== $strict_query &&
    false !== strpos( (string) $wpdb->get_var( 'SELECT @@SESSION.sql_mode' ), 'ONLY_FULL_GROUP_BY' );
$assert( 'MariaDB ONLY_FULL_GROUP_BY enabled for archive regression', $strict_enabled );
if ( $strict_enabled ) {
    wp_cache_flush();
    foreach ( array( 'yearly', 'monthly', 'daily', 'weekly', 'decade' ) as $bucket_type ) {
        $wpdb->last_error = '';
        $strict_html = WP_Plugin_ChronoArchive::wp_get_archives_advanced( array(
            'type' => $bucket_type, 'order' => 'ASC', 'limit' => 4, 'echo' => 0,
        ) );
        $assert( 'Strict SQL ' . $bucket_type . ': no database error', '' === $wpdb->last_error );
        $assert( 'Strict SQL ' . $bucket_type . ': archive links generated',
            is_string( $strict_html ) && false !== strpos( $strict_html, '<a ' ) );
    }
    // Grouped lists also need deterministic ordering and LIMIT semantics.
    $strict_year_desc = WP_Plugin_ChronoArchive::wp_get_archives_advanced( array(
        'type' => 'yearly', 'order' => 'DESC', 'limit' => 2, 'echo' => 0,
    ) );
    $assert( 'Strict SQL descending year order and limit',
        is_string( $strict_year_desc ) &&
        false !== strpos( $strict_year_desc, '2026' ) &&
        false !== strpos( $strict_year_desc, '2025' ) &&
        2 === substr_count( $strict_year_desc, '<li>' ) );
}
$restored_sql_mode = $wpdb->query( $wpdb->prepare( 'SET SESSION sql_mode = %s', $previous_sql_mode ) );
$assert( 'Original database session SQL mode restored', false !== $restored_sql_mode &&
    $previous_sql_mode === (string) $wpdb->get_var( 'SELECT @@SESSION.sql_mode' ) );

foreach ( array( 'archives', 'arcpromat', 'chronoarchive' ) as $alias ) {
    $assert( 'Alias registered ' . $alias, shortcode_exists( $alias ) );
}
$year_html = do_shortcode( '[chronoarchive type="yearly" order="ASC" show_post_count="1"]' );
$assert( 'Year archive contains 1997', false !== strpos( $year_html, '>1997</a>' ) );
$assert( 'Year archive contains 2026', false !== strpos( $year_html, '>2026</a>' ) );
$assert( 'Year list has at least 30 entries', substr_count( $year_html, '<li>' ) >= 30 );

$decade_html = do_shortcode( '[chronoarchive type="decade" order="ASC" show_post_count="1"]' );
$assert( 'Decades render 1990 to 2029', false !== strpos( $decade_html, '1990' ) &&
    false !== strpos( $decade_html, '2020' ) );
$assert( 'Four decades generated', 4 === substr_count( $decade_html, '<li>' ) );

foreach ( array( 'monthly', 'weekly', 'daily', 'alpha', 'postbypost' ) as $type ) {
    $html = do_shortcode( '[chronoarchive type="' . $type . '" limit="5"]' );
    $assert( 'Non-empty ' . $type . ' archive', is_string( $html ) && false !== strpos( $html, '<a ' ) );
    $assert( 'Limit 5 respected for ' . $type, substr_count( $html, '<li>' ) <= 5 );
}
$weekly = do_shortcode( '[chronoarchive type="weekly" limit="60"]' );
$assert( 'Cross-year week correctly linked', false !== strpos( $weekly, 'chrono_week=2019-12-30' ) );

$unsafe = do_shortcode( '[archives type="yearly" limit="2" tag="script" before="<span onclick=0>Prefix</span>"]' );
$assert( 'Invalid container falls back to UL', 0 === strpos( trim( $unsafe ), '<ul>' ) );
$assert( 'Shortcode event handler removed', false === stripos( $unsafe, 'onclick=' ) );

// Verify that the shortcode parser cannot attach a quoted attribute
// to an allowlisted container on any supported shortcode alias.
foreach ( array( 'archives', 'arcpromat', 'chronoarchive' ) as $alias ) {
    $quoted_shortcode = '[' . $alias . ' tag=\'ul data-ca-probe="marker"\' limit=\'2\']';
    $quoted_html = do_shortcode( $quoted_shortcode );
    $assert( 'Shortcode rejects quoted container attributes (' . $alias . ')',
        0 === strpos( trim( $quoted_html ), '<ul>' ) &&
        false === stripos( $quoted_html, 'data-ca-probe=' ) &&
        false === stripos( $quoted_html, 'marker' ) &&
        false !== strpos( $quoted_html, '<a ' ) );
}

// Also cover unquoted values in rejected container names.
foreach ( array( 'archives', 'arcpromat', 'chronoarchive' ) as $alias ) {
    $variant = '[' . $alias . ' tag=\'ul data-ca-probe=marker\' limit=\'2\']';
    $html_variant = do_shortcode( $variant );
    $assert( 'Shortcode rejects unquoted container attributes (' . $alias . ')',
        0 === strpos( trim( $html_variant ), '<ul>' ) &&
        false === stripos( $html_variant, 'data-ca-probe=' ) &&
        false !== strpos( $html_variant, '<a ' ) );
}

// All shortcode aliases must reject a malformed numeric LIMIT *before*
// absint() can accept a numeric prefix. Test the default markup path as
// well as the dropdown path, and confirm no grouped SQL is executed.
foreach ( array( 'archives', 'arcpromat', 'chronoarchive' ) as $limit_alias ) {
    foreach ( array( 'yearly', 'monthly', 'weekly', 'daily', 'decade', 'alpha', 'postbypost' ) as $limit_mode ) {
        foreach ( array( '1 extra-token', '2e2', '-3', '3.4' ) as $bad_limit ) {
            $queries_before_invalid = $wpdb->num_queries;
            $bad_shortcode = '[' . $limit_alias . ' type="' . $limit_mode .
                '" limit="' . $bad_limit . '"]';
            $invalid_shortcode_html = do_shortcode( $bad_shortcode );
            $assert( 'Invalid shortcode limit rejects all content (' . $limit_alias . '/' . $limit_mode . '/' . $bad_limit . ')',
                '' === $invalid_shortcode_html &&
                $queries_before_invalid === $wpdb->num_queries );
        }
    }
    $queries_before_dropdown = $wpdb->num_queries;
    $invalid_dropdown = do_shortcode(
        '[' . $limit_alias . ' type="monthly" format="option" limit="1 extra-token"]'
    );
    $assert( 'Invalid dropdown shortcode never renders or queries (' . $limit_alias . ')',
        '' === $invalid_dropdown &&
        $queries_before_dropdown === $wpdb->num_queries );
    $valid_shortcode = do_shortcode( '[' . $limit_alias . ' type="yearly" limit="2"]' );
    $assert( 'Decimal-only shortcode still returns two years (' . $limit_alias . ')',
        2 === substr_count( $valid_shortcode, '<li>' ) );
}

// The named shortcode_atts_archives hook may return malformed values.
// This is a typed-input resilience test using real WordPress functions.
$malformed_shortcode_filter = static function ( $attributes ) {
    $attributes['type'] = array( 'yearly' );
    $attributes['before'] = array( '<svg onload=0>' );
    $attributes['after'] = new stdClass();
    $attributes['tag'] = array( 'script' );
    $attributes['select_text'] = array( '<img src=x onerror=0>' );
    $attributes['order'] = array( 'DESC' );
    $attributes['limit'] = array( 2 );
    return $attributes;
};
add_filter( 'shortcode_atts_archives', $malformed_shortcode_filter, 10, 1 );
$filtered_error = '';
try {
    $filtered_shortcode = do_shortcode( '[chronoarchive type="yearly" limit="2"]' );
} catch ( Throwable $exception ) {
    $filtered_error = $exception->getMessage();
    $filtered_shortcode = '';
}
remove_filter( 'shortcode_atts_archives', $malformed_shortcode_filter, 10 );
$assert( 'Malformed shortcode filter values do not throw', '' === $filtered_error );
$assert( 'Malformed filtered tag renders allowed container', 0 === strpos( trim( $filtered_shortcode ), '<ul>' ) );
$assert( 'Filtered unsafe HTML cannot execute',
    false === stripos( $filtered_shortcode, '<svg' ) &&
    false === stripos( $filtered_shortcode, '<script' ) &&
    false === stripos( $filtered_shortcode, 'onerror=' ) );
$assert( 'Malformed filtered shortcode retains archive links', false !== strpos( $filtered_shortcode, '<a ' ) );

$object_shortcode_filter = static function () { return new stdClass(); };
add_filter( 'shortcode_atts_archives', $object_shortcode_filter, 10, 1 );
$filtered_default = do_shortcode( '[archives type="yearly" limit="2"]' );
remove_filter( 'shortcode_atts_archives', $object_shortcode_filter, 10 );
$assert( 'Non-array attribute filter returns safe default archive',
    0 === strpos( trim( $filtered_default ), '<ul>' ) && false !== strpos( $filtered_default, '<a ' ) );

$select = do_shortcode( '[chronoarchive type="yearly" format="option" limit="2" select_text="Select archive"]' );
$assert( 'Selector has accessible label', false !== strpos( $select, '<label' ) );
$assert( 'No inline onchange', false === stripos( $select, 'onchange=' ) );
ob_start();
WP_Plugin_ChronoArchive::wp_get_archives_advanced( array(
    'type' => 'yearly', 'limit' => 2, 'format' => 'option', 'echo' => 1,
) );
$rendered_options = ob_get_clean();
$assert( 'Direct API escapes HTML option format', substr_count( $rendered_options, '<option' ) === 2 );
ob_start();
WP_Plugin_ChronoArchive::wp_get_archives_advanced( array(
    'type' => 'yearly', 'limit' => 2, 'format' => 'link', 'echo' => 1,
) );
$rendered_links = ob_get_clean();
$assert( 'Direct API preserves sanitized LINK format', substr_count( $rendered_links, '<link' ) === 2 );
// WordPress's get_archives_link filter may provide additional HTML. Its result
// is untrusted for shortcode display, both when echoed and when returned.
$malformed_archives_link = static function ( $link ) {
    return $link . '<script>/* fixture */</script><img src=x onerror=0>';
};
add_filter( 'get_archives_link', $malformed_archives_link, 10, 1 );
$filtered_markup = do_shortcode( '[chronoarchive type="yearly" limit="1"]' );
$filtered_options = do_shortcode( '[chronoarchive type="yearly" format="option" limit="1"]' );
$filtered_links = WP_Plugin_ChronoArchive::wp_get_archives_advanced(
    array( 'type' => 'yearly', 'format' => 'link', 'limit' => 1, 'echo' => 0 )
);
remove_filter( 'get_archives_link', $malformed_archives_link, 10 );
$assert( 'Returned archive HTML removes active filtered markup',
    false === stripos( $filtered_markup, '<script' ) &&
    false === stripos( $filtered_markup, 'onerror=' ) &&
    false === stripos( $filtered_markup, 'onload=' ) &&
    false !== strpos( $filtered_markup, '<a ' ) );
$assert( 'Returned OPTION archive output preserves strict markup',
    2 === substr_count( $filtered_options, '<option value=' ) &&
    false === stripos( $filtered_options, '<img' ) &&
    false === stripos( $filtered_options, '<script' ) );
$assert( 'Returned LINK archive output strips filtered HTML tags',
    1 === substr_count( $filtered_links, '<link' ) &&
    false === stripos( $filtered_links, '<img' ) &&
    false === stripos( $filtered_links, '<script' ) );

// A cached empty archive is still a successful cache hit. The historical
// truthy/falsy check queried MariaDB again on every empty result.
register_post_type( 'ca_empty_cache', array( 'public' => true, 'has_archive' => false ) );
$cache_initial = $wpdb->num_queries;
$empty_first = WP_Plugin_ChronoArchive::wp_get_archives_advanced( array(
    'type' => 'yearly', 'post_type' => 'ca_empty_cache', 'echo' => 0,
) );
$cache_after_first = $wpdb->num_queries;
$empty_second = WP_Plugin_ChronoArchive::wp_get_archives_advanced( array(
    'type' => 'yearly', 'post_type' => 'ca_empty_cache', 'echo' => 0,
) );
$cache_after_second = $wpdb->num_queries;
$assert( 'Empty public CPT produces no archive links',
    '' === $empty_first && '' === $empty_second );
$assert( 'First empty archive is actually queried', $cache_after_first > $cache_initial );
$assert( 'Cached empty archive does not repeat its SQL query',
    $cache_after_second === $cache_after_first );
unregister_post_type( 'ca_empty_cache' );

// A changed historical SQL-fragment callback must fail closed before a
// native query. It cannot be silently ignored, because that could remove a
// site-specific visibility constraint and broaden the public archive.
wp_cache_flush();
$legacy_unsafe_where = static function () { return 'WHERE ('; };
add_filter( 'getarchives_where', $legacy_unsafe_where, 10, 1 );
$blocked_queries_before = $wpdb->num_queries;
$blocked_output = WP_Plugin_ChronoArchive::wp_get_archives_advanced( array(
    'type' => 'yearly', 'post_type' => 'post', 'echo' => 0,
) );
$assert( 'Changed legacy SQL WHERE fails closed without a native query',
    '' === $blocked_output && $wpdb->num_queries === $blocked_queries_before );
remove_filter( 'getarchives_where', $legacy_unsafe_where, 10 );

// Publishing and deleting posts must invalidate an already warmed archive.
// WordPress clean_post_cache() updates the posts last_changed token.
wp_cache_flush();
$archive_pre_insert = WP_Plugin_ChronoArchive::wp_get_archives_advanced( array(
    'type' => 'yearly', 'echo' => 0, 'order' => 'ASC',
) );
$archive_pre_repeat = WP_Plugin_ChronoArchive::wp_get_archives_advanced( array(
    'type' => 'yearly', 'echo' => 0, 'order' => 'ASC',
) );
$assert( 'Cache returns identical warm archive before post changes',
    is_string( $archive_pre_insert ) && $archive_pre_insert === $archive_pre_repeat );
$pre_change_token = wp_cache_get_last_changed( 'posts' );
$cache_test_id = wp_insert_post( array(
    'post_title' => 'CA Cache Invalidation 1981',
    'post_date' => '1981-06-15 12:00:00',
    'post_status' => 'publish',
    'post_type' => 'post',
), true );
$cache_test_created = ! is_wp_error( $cache_test_id ) && (int) $cache_test_id > 0;
$assert( 'Archive invalidation fixture created', $cache_test_created );
if ( $cache_test_created ) {
    $after_insert_token = wp_cache_get_last_changed( 'posts' );
    $archive_post_insert = WP_Plugin_ChronoArchive::wp_get_archives_advanced( array(
        'type' => 'yearly', 'echo' => 0, 'order' => 'ASC',
    ) );
    $assert( 'Publishing an article invalidates posts cache generation',
        $pre_change_token !== $after_insert_token );
    $assert( 'Published article appears in refreshed historical archive',
        false === strpos( $archive_pre_insert, '1981' ) &&
        false !== strpos( $archive_post_insert, '1981' ) );
    wp_delete_post( (int) $cache_test_id, true );
    $archive_after_delete = WP_Plugin_ChronoArchive::wp_get_archives_advanced( array(
        'type' => 'yearly', 'echo' => 0, 'order' => 'ASC',
    ) );
    $assert( 'Deleted article disappears from refreshed archive',
        is_string( $archive_after_delete ) &&
        false === strpos( $archive_after_delete, '1981' ) );
}


// Historic getarchives_where and getarchives_join fragments are never
// passed to MariaDB. Exact no-op callbacks remain compatible, while any
// altered or malformed fragment fails closed instead of losing restrictions.
$original_sql_where = '';
$noop_where = static function ( $where ) use ( &$original_sql_where ) {
    $original_sql_where = $where;
    return $where;
};
add_filter( 'getarchives_where', $noop_where, 10, 1 );
$noop_archives = WP_Plugin_ChronoArchive::wp_get_archives_advanced( array(
    'type' => 'yearly', 'echo' => 0, 'limit' => 2,
) );
remove_filter( 'getarchives_where', $noop_where, 10 );
$assert( 'Legacy no-op WHERE callback remains compatible',
    false !== strpos( $noop_archives, '<li>' ) &&
    false !== strpos( $original_sql_where, "post_type = 'post'" ) );
foreach ( array( 'getarchives_where', 'getarchives_join' ) as $legacy_hook ) {
    foreach ( array( array( 'unsafe' ), false, " WHERE 1=1\0", ' WHERE 1=1' ) as $legacy_value ) {
        $callback = static function () use ( $legacy_value ) { return $legacy_value; };
        add_filter( $legacy_hook, $callback, 10, 1 );
        foreach ( array( 'yearly', 'monthly', 'daily', 'weekly', 'decade', 'alpha', 'postbypost' ) as $mode ) {
            $before_queries = $wpdb->num_queries;
            $value = WP_Plugin_ChronoArchive::wp_get_archives_advanced( array(
                'type' => $mode, 'echo' => 0,
            ) );
            $assert( 'Changed legacy SQL hook fails closed (' . $legacy_hook . '/' . $mode . ')',
                '' === $value && $wpdb->num_queries === $before_queries );
        }
        remove_filter( $legacy_hook, $callback, 10 );
    }
}

// The supported extension contract is now WordPress's native posts_join and
// posts_where filters. A one-to-many metadata join must not double-count
// an individual post in grouped archive buckets or listing modes.
$join_post = wp_insert_post( array(
    'post_title' => 'CA CI JOIN Cardinality Fixture',
    'post_date' => '2016-08-17 14:20:00',
    'post_status' => 'publish', 'post_type' => 'post',
), true );
$assert( 'Native JOIN cardinality fixture created', ! is_wp_error( $join_post ) );
if ( ! is_wp_error( $join_post ) ) {
    $fixture_ids[] = $join_post;
    add_post_meta( $join_post, 'ca_join_cardinality', 'first' );
    add_post_meta( $join_post, 'ca_join_cardinality', 'second' );
    $native_join = static function ( $join, $query ) use ( $wpdb ) {
        if ( 'post' !== $query->get( 'post_type' ) ) {
            return $join;
        }
        return $join . " INNER JOIN {$wpdb->postmeta} AS ca_join_meta ON ca_join_meta.post_id = {$wpdb->posts}.ID";
    };
    $native_where = static function ( $where, $query ) {
        return 'post' === $query->get( 'post_type' )
            ? $where . " AND ca_join_meta.meta_key = 'ca_join_cardinality'" : $where;
    };
    add_filter( 'posts_join', $native_join, 10, 2 );
    add_filter( 'posts_where', $native_where, 10, 2 );
    foreach ( array( 'yearly', 'monthly', 'daily', 'weekly', 'decade', 'alpha', 'postbypost' ) as $mode ) {
        wp_cache_flush();
        $joined_markup = WP_Plugin_ChronoArchive::wp_get_archives_advanced( array(
            'type' => $mode, 'show_post_count' => true, 'echo' => 0,
        ) );
        $assert( 'Native SQL filters retain unique post counts (' . $mode . ')',
            '' === $wpdb->last_error &&
            1 === substr_count( $joined_markup, '<li>' ) &&
            ( in_array( $mode, array( 'alpha', 'postbypost' ), true ) ||
              false !== strpos( $joined_markup, '(1)' ) ) );
    }
    remove_filter( 'posts_where', $native_where, 10 );
    remove_filter( 'posts_join', $native_join, 10 );
}

// Native restrictions must still run after an unrestricted grouped-cache hit.
// Core's comment-closing filter and ChronoArchive's own main-query filter
// normally disable this optimization. Remove both to exercise a real hit.
$restore_comment_filter = remove_filter( 'the_posts', '_close_comments_for_old_posts', 10 );
$archive_query_filters = array();
foreach ( $GLOBALS['wp_filter']['pre_get_posts']->callbacks[10] ?? array() as $hook ) {
    $callback = $hook['function'];
    if ( is_array( $callback ) && $callback[0] instanceof WP_Plugin_ChronoArchive &&
        'ChronoArchive_decade_filter' === $callback[1] ) {
        remove_action( 'pre_get_posts', $callback );
        $archive_query_filters[] = $callback;
    }
}
wp_cache_flush();
$aggregate_cache_key = 'ca_grouped:' . md5( serialize( array(
    WP_Plugin_ChronoArchive::VERSION, 'yearly', 'post', 'DESC', 0, 1,
    wp_cache_get_last_changed( 'posts' ), get_current_user_id(),
) ) );
$aggregate_args = array( 'type' => 'yearly', 'echo' => 0, 'show_post_count' => true );
$initial_archive = WP_Plugin_ChronoArchive::wp_get_archives_advanced( $aggregate_args );
$aggregate_rows = wp_cache_get( $aggregate_cache_key, 'posts' );
$assert( 'Unrestricted native query populated the aggregate cache',
    is_array( $aggregate_rows ) && ! empty( $aggregate_rows ) );
$before_cache_hit = $wpdb->num_queries;
$assert( 'Aggregate cache returns identical markup without database queries',
    $initial_archive === WP_Plugin_ChronoArchive::wp_get_archives_advanced( $aggregate_args ) &&
    $before_cache_hit === $wpdb->num_queries );

// Toggle request-local policy without changing user ID or posts last_changed:
// persistent object caches can otherwise expose excluded archive dates/counts.
foreach ( array( 'parse_query', 'pre_get_posts', 'posts_search', 'posts_where_paged',
    'posts_where_request', 'posts_clauses_request', 'posts_request' ) as $policy_hook ) {
    $restrict_archive = false;
    $archive_policy = static function ( $value, $query = null ) use ( &$restrict_archive, $policy_hook ) {
        $query = $value instanceof WP_Query ? $value : $query;
        if ( ! $query instanceof WP_Query || ! $query->get( 'chronoarchive_origin' ) || ! $restrict_archive ) {
            return $value;
        }
        if ( $value instanceof WP_Query ) {
            $value->set( 'post__in', array( 0 ) );
        } elseif ( is_array( $value ) ) {
            $value['where'] .= ' AND 1=0';
        } elseif ( 'posts_request' === $policy_hook ) {
            $value = preg_replace( '/\\bWHERE\\b/', 'WHERE 1=0 AND', $value, 1 );
        } else {
            $value .= ' AND 1=0';
        }
        return $value;
    };
    foreach ( array( 'yearly', 'monthly', 'daily', 'weekly', 'decade' ) as $policy_mode ) {
        wp_cache_flush();
        $policy_args = array( 'type' => $policy_mode, 'echo' => 0, 'show_post_count' => true );
        $unrestricted_archive = WP_Plugin_ChronoArchive::wp_get_archives_advanced( $policy_args );
        $assert( 'Unrestricted archive primes cache (' . $policy_hook . '/' . $policy_mode . ')',
            is_string( $unrestricted_archive ) && false !== strpos( $unrestricted_archive, '<li>' ) );
        // Priority zero also needs strict has_filter() detection.
        add_filter( $policy_hook, $archive_policy, 0, 2 );
        $open_archive = WP_Plugin_ChronoArchive::wp_get_archives_advanced( $policy_args );
        $restrict_archive = true;
        $restricted_archive = WP_Plugin_ChronoArchive::wp_get_archives_advanced( $policy_args );
        $assert( 'Warm archive respects native restriction (' . $policy_hook . '/' . $policy_mode . ')',
            '' === $restricted_archive && '' === $wpdb->last_error );
        $restrict_archive = false;
        $assert( 'Request-local policy can reopen archive (' . $policy_hook . '/' . $policy_mode . ')',
            $open_archive === $unrestricted_archive &&
            WP_Plugin_ChronoArchive::wp_get_archives_advanced( $policy_args ) === $unrestricted_archive );
        remove_filter( $policy_hook, $archive_policy, 0 );
    }
}

if ( $restore_comment_filter ) {
    add_filter( 'the_posts', '_close_comments_for_old_posts', 10, 2 );
}
foreach ( $archive_query_filters as $callback ) {
    add_action( 'pre_get_posts', $callback );
}

// All individual listing modes are native WP_Query, even when a no-op
// historical archive SQL callback has been registered.
$native_observed = 0;
$native_spy = static function ( $query ) use ( &$native_observed ) {
    if ( 'post' === $query->get( 'post_type' ) && ! $query->is_main_query() ) {
        ++$native_observed;
    }
};
add_action( 'pre_get_posts', $native_spy, 100, 1 );
foreach ( array( 'alpha', 'postbypost' ) as $listing_mode ) {
    foreach ( array( 'ASC', 'DESC' ) as $direction ) {
        foreach ( array( 7, 0 ) as $listing_limit ) {
            $args = array(
                'type' => $listing_mode, 'echo' => 0, 'limit' => $listing_limit,
                'alpha_order' => $direction, 'post_order' => $direction,
            );
            wp_cache_flush();
            $native_before = $native_observed;
            $baseline = WP_Plugin_ChronoArchive::wp_get_archives_advanced( $args );
            $assert( 'All listing paths use WP_Query (' . $listing_mode . '/' . $direction . '/' . $listing_limit . ')',
                $native_observed > $native_before && false !== strpos( $baseline, '<li>' ) );
            add_filter( 'getarchives_where', $noop_where, 10, 1 );
            $with_noop = WP_Plugin_ChronoArchive::wp_get_archives_advanced( $args );
            remove_filter( 'getarchives_where', $noop_where, 10 );
            $assert( 'Legacy no-op filters do not affect native listing output',
                $baseline === $with_noop );
        }
    }
}
remove_action( 'pre_get_posts', $native_spy, 100 );

// Keep standard WP_Query SQL filters active: suppress_filters=true would
// silently break third-party WordPress post-level restrictions.
$posts_where_called = 0;
$native_where_spy = static function ( $where, $query ) use ( &$posts_where_called ) {
    if ( 'post' === $query->get( 'post_type' ) ) {
        ++$posts_where_called;
    }
    return $where;
};
add_filter( 'posts_where', $native_where_spy, 10, 2 );
WP_Plugin_ChronoArchive::wp_get_archives_advanced( array(
    'type' => 'yearly', 'post_type' => 'post', 'echo' => 0, 'limit' => 5,
) );
WP_Plugin_ChronoArchive::wp_get_archives_advanced( array(
    'type' => 'alpha', 'post_type' => 'post', 'echo' => 0, 'limit' => 5,
) );
remove_filter( 'posts_where', $native_where_spy, 10 );
$assert( 'Native grouped and listing WP_Query retain posts_where filters',
    $posts_where_called >= 2 );

foreach ( array( 'alpha', 'postbypost' ) as $listing_mode ) {
    $invalid_numeric = WP_Plugin_ChronoArchive::wp_get_archives_advanced( array(
        'type' => $listing_mode, 'limit' => 'not-a-number', 'echo' => 0,
    ) );
    $assert( 'Malformed nonnumeric native listing limit fails closed (' . $listing_mode . ')',
        '' === $invalid_numeric && '' === $wpdb->last_error );
}

// Test with a public custom post type, including its two dated published
// fixtures, to protect non-blog archive support.
register_post_type( 'ca_native_list', array( 'public' => true, 'has_archive' => true ) );
foreach ( array(
    array( 'First CPT listing entry', '2018-01-04 10:30:00' ),
    array( 'Second CPT listing entry', '2022-05-06 14:00:00' ),
) as $details ) {
    $cpt_fixture = wp_insert_post( array(
        'post_title' => $details[0], 'post_date' => $details[1],
        'post_type' => 'ca_native_list', 'post_status' => 'publish',
    ), true );
    $assert( 'Public native listing CPT post inserted', ! is_wp_error( $cpt_fixture ) );
    if ( ! is_wp_error( $cpt_fixture ) ) {
        $fixture_ids[] = $cpt_fixture;
    }
}
foreach ( array( 'alpha', 'postbypost' ) as $listing_mode ) {
    $listing_args = array(
        'type' => $listing_mode, 'echo' => 0, 'post_type' => 'ca_native_list',
        'alpha_order' => 'ASC', 'post_order' => 'DESC',
    );
    wp_cache_flush();
    $native_result = WP_Plugin_ChronoArchive::wp_get_archives_advanced( $listing_args );
    add_filter( 'getarchives_where', $noop_where, 10, 1 );
    $legacy_result = WP_Plugin_ChronoArchive::wp_get_archives_advanced( $listing_args );
    remove_filter( 'getarchives_where', $noop_where, 10 );
    $assert( 'Public CPT native listing retains unique links (' . $listing_mode . ')',
        is_string( $native_result ) && 2 === substr_count( $native_result, '<li>' ) );
    $assert( 'Public CPT native listing matches legacy output (' . $listing_mode . ')',
        $native_result === $legacy_result );
}
unregister_post_type( 'ca_native_list' );


// Real SQL audit: all seven modes use WordPress-constructed queries, not
// archive-specific direct aggregate SQL. Invalid values reach no query sink.
$native_sql_seen = array();
$native_sql_audit = static function ( $statement ) use ( &$native_sql_seen, $wpdb ) {
    if ( 0 === stripos( ltrim( $statement ), 'SELECT ' ) &&
        false !== strpos( $statement, $wpdb->posts ) &&
        false !== strpos( $statement, 'post_status' ) ) {
        $native_sql_seen[] = $statement;
    }
    return $statement;
};
add_filter( 'query', $native_sql_audit, 10, 1 );
foreach ( array( 'yearly', 'monthly', 'daily', 'weekly', 'decade', 'alpha', 'postbypost' ) as $native_mode ) {
    wp_cache_flush();
    $native_sql_seen = array();
    $wpdb->last_error = '';
    $native_output = WP_Plugin_ChronoArchive::wp_get_archives_advanced( array(
        'type' => $native_mode, 'post_type' => 'post', 'echo' => 0, 'limit' => 3,
    ) );
    $assert( 'Native WP_Query emits valid public archive (' . $native_mode . ')',
        is_string( $native_output ) && false !== strpos( $native_output, '<li>' ) &&
        '' === $wpdb->last_error && count( $native_sql_seen ) >= 1 );
    $assert( 'Native SQL uses published-only post-type restrictions (' . $native_mode . ')',
        count( $native_sql_seen ) >= 1 &&
        false !== strpos( $native_sql_seen[0], "'post'" ) &&
        false !== strpos( $native_sql_seen[0], "'publish'" ) &&
        false === strpos( $native_sql_seen[0], 'COUNT(DISTINCT' ) );
}
foreach ( array( "post' invalid-suffix --", array( 'post' ) ) as $unsafe_type ) {
    $native_sql_seen = array();
    $unsafe_result = WP_Plugin_ChronoArchive::wp_get_archives_advanced( array(
        'type' => 'yearly', 'post_type' => $unsafe_type, 'echo' => 0,
    ) );
    $assert( 'Invalid post type cannot reach native WP_Query',
        '' === $unsafe_result && 0 === count( $native_sql_seen ) );
}
foreach ( array( '1 extra-token', '2e2', '-3', '3foo', '3.2', '0 invalid-suffix' ) as $bad_limit ) {
    foreach ( array( 'yearly', 'monthly', 'weekly', 'daily', 'decade', 'alpha', 'postbypost' ) as $limit_mode ) {
        wp_cache_flush();
        $native_sql_seen = array();
        $wpdb->last_error = '';
        $bad_result = WP_Plugin_ChronoArchive::wp_get_archives_advanced( array(
            'type' => $limit_mode, 'limit' => $bad_limit,
            'order' => 'DESC; DELETE FROM wp_posts', 'echo' => 0,
        ) );
        $assert( 'Invalid numeric limit fails closed before any query (' . $limit_mode . '/' . $bad_limit . ')',
            '' === $bad_result && '' === $wpdb->last_error && 0 === count( $native_sql_seen ) );
    }
}
foreach ( array( '0', '000', '' ) as $zero_limit ) {
    wp_cache_flush();
    $native_sql_seen = array();
    $zero_html = WP_Plugin_ChronoArchive::wp_get_archives_advanced( array(
        'type' => 'yearly', 'limit' => $zero_limit, 'echo' => 0,
    ) );
    $assert( 'Native grouped zero/omitted limit remains unlimited (' . $zero_limit . ')',
        is_string( $zero_html ) && substr_count( $zero_html, '<li>' ) > 3 &&
        count( $native_sql_seen ) >= 1 );
}
$two_html = WP_Plugin_ChronoArchive::wp_get_archives_advanced( array(
    'type' => 'yearly', 'limit' => ' 2 ', 'echo' => 0,
) );
$assert( 'Native grouped decimal limit still caps buckets',
    2 === substr_count( $two_html, '<li>' ) );
remove_filter( 'query', $native_sql_audit, 10 );

$assert( 'Unknown post type returns empty entries', false === strpos(
    do_shortcode( '[chronoarchive type="yearly" post_type="missing_ca_type"]' ), '<a ' ) );

$main_backup = $GLOBALS['wp_the_query'];
$query = new WP_Query();
$GLOBALS['wp_the_query'] = $query;
$query->parse_query( array( 'year' => 2019, 'chrono_week' => '2019-12-30' ) );
$plugin_under_test->ChronoArchive_decade_filter( $query );
$dates = $query->get( 'date_query' );
$assert( 'Week rewrites main archive query', is_array( $dates ) &&
    '2019-12-30' === ( $dates[0]['after'] ?? '' ) &&
    '2020-01-05' === ( $dates[0]['before'] ?? '' ) );
$assert( 'Year restriction cleared for cross-year range', empty( $query->get( 'year' ) ) );
$week_posts = $query->get_posts();
$week_ids = wp_list_pluck( $week_posts, 'ID' );
$assert( 'Cross-year query retrieves both Dec and Jan posts',
    in_array( $boundary_ids[0], $week_ids, true ) && in_array( $boundary_ids[1], $week_ids, true ) );
$GLOBALS['wp_the_query'] = $main_backup;

$query = new WP_Query();
$GLOBALS['wp_the_query'] = $query;
$query->parse_query( array( 'year' => 2025, 'decade' => '2025' ) );
$plugin_under_test->ChronoArchive_decade_filter( $query );
$assert( 'Invalid decade fails closed', array( 0 ) === $query->get( 'post__in' ) );
$assert( 'Invalid decade has no results', 0 === count( $query->get_posts() ) );
$GLOBALS['wp_the_query'] = $main_backup;

foreach ( array( '2019-12-31', '2024-02-31', 'not-a-date' ) as $bad_week ) {
    $invalid_week_query = new WP_Query();
    $GLOBALS['wp_the_query'] = $invalid_week_query;
    $invalid_week_query->parse_query( array( 'year' => 2024, 'chrono_week' => $bad_week ) );
    $plugin_under_test->ChronoArchive_decade_filter( $invalid_week_query );
    $assert( 'Invalid week input is rejected: ' . $bad_week,
        array( 0 ) === $invalid_week_query->get( 'post__in' ) );
}
$GLOBALS['wp_the_query'] = $main_backup;

// WordPress normally stores 0–6 for start_of_week. A corrupted/legacy
// value must use the same Monday fallback in both link generation and
// incoming weekly URL validation; otherwise valid links yield zero posts.
update_option( 'start_of_week', 1 );
$monday_weekly = do_shortcode( '[chronoarchive type="weekly" limit="60"]' );
update_option( 'start_of_week', 7 );
$invalid_start_week = WP_Plugin_ChronoArchive::wp_get_archives_advanced( array(
    'type' => 'weekly', 'echo' => 0,
) );
$assert( 'Invalid start_of_week uses Monday for generated weekly links',
    false !== strpos( $invalid_start_week, 'chrono_week=2019-12-30' ) );
$assert( 'Invalid start_of_week uses Monday for the weekly labels',
    $monday_weekly === do_shortcode( '[chronoarchive type="weekly" limit="60"]' ) );
$fallback_week_query = new WP_Query();
$GLOBALS['wp_the_query'] = $fallback_week_query;
$fallback_week_query->parse_query( array( 'year' => 2019, 'chrono_week' => '2019-12-30' ) );
$plugin_under_test->ChronoArchive_decade_filter( $fallback_week_query );
$fallback_dates = $fallback_week_query->get( 'date_query' );
$assert( 'Invalid start_of_week preserves valid Monday weekly URLs',
    is_array( $fallback_dates ) &&
    '2019-12-30' === ( $fallback_dates[0]['after'] ?? '' ) &&
    '2020-01-05' === ( $fallback_dates[0]['before'] ?? '' ) &&
    array( 0 ) !== $fallback_week_query->get( 'post__in' ) );
$GLOBALS['wp_the_query'] = $main_backup;
update_option( 'start_of_week', 1 );

$homepage_query = new WP_Query();
$GLOBALS['wp_the_query'] = $homepage_query;
$homepage_query->parse_query( array( 'chrono_week' => '2024-01-01' ) );
$plugin_under_test->ChronoArchive_decade_filter( $homepage_query );
$assert( 'Week selector cannot rewrite non-archive query',
    empty( $homepage_query->get( 'date_query' ) ) );
$GLOBALS['wp_the_query'] = $main_backup;

$decade_query = new WP_Query();
$GLOBALS['wp_the_query'] = $decade_query;
$decade_query->parse_query( array( 'year' => 2010, 'decade' => '2010' ) );
$plugin_under_test->ChronoArchive_decade_filter( $decade_query );
// Verify the entire decade, not just WordPress's default 10-post page.
$decade_query->set( 'posts_per_page', -1 );
$decade_posts = $decade_query->get_posts();
$assert( 'Valid decade query includes at least ten posts', count( $decade_posts ) >= 10 );
$years_found = array_map( static function( $post ) { return (int) substr( $post->post_date, 0, 4 ); }, $decade_posts );
$assert( 'Decade SQL respects both endpoints', in_array( 2010, $years_found, true ) &&
    in_array( 2019, $years_found, true ) && ! in_array( 2020, $years_found, true ) );
$GLOBALS['wp_the_query'] = $main_backup;


// WordPress get_year_link() uses ?m=YYYY for plain permalinks, not ?year.
// Test the EXACT format generated by the plugin's visible archive links;
// the previous year-only test missed the January boundary regression.
$plain_week = new WP_Query();
$GLOBALS['wp_the_query'] = $plain_week;
$plain_week->parse_query( array( 'm' => '2019', 'chrono_week' => '2019-12-30' ) );
$plugin_under_test->ChronoArchive_decade_filter( $plain_week );
$plain_week->set( 'posts_per_page', -1 );
$plain_week_ids = wp_list_pluck( $plain_week->get_posts(), 'ID' );
$assert( 'Plain-permalink weekly query clears inherited m=YYYY restriction',
    '' === $plain_week->get( 'm' ) &&
    in_array( $boundary_ids[0], $plain_week_ids, true ) &&
    in_array( $boundary_ids[1], $plain_week_ids, true ) );
$GLOBALS['wp_the_query'] = $main_backup;

$plain_decade = new WP_Query();
$GLOBALS['wp_the_query'] = $plain_decade;
$plain_decade->parse_query( array( 'm' => '2010', 'decade' => '2010' ) );
$plugin_under_test->ChronoArchive_decade_filter( $plain_decade );
$plain_decade->set( 'posts_per_page', -1 );
$plain_decade_years = array_map(
    static function( $post ) { return (int) substr( $post->post_date, 0, 4 ); },
    $plain_decade->get_posts()
);
$assert( 'Plain-permalink decade clears inherited m=YYYY restriction',
    '' === $plain_decade->get( 'm' ) &&
    in_array( 2010, $plain_decade_years, true ) &&
    in_array( 2019, $plain_decade_years, true ) &&
    ! in_array( 2020, $plain_decade_years, true ) );
$GLOBALS['wp_the_query'] = $main_backup;

// A site can set its date policy before ChronoArchive handles the main
// archive route. In either mode, the result must satisfy both date ranges.
foreach ( array(
    'week' => array( 'year' => 2019, 'chrono_week' => '2019-12-30' ),
    'decade' => array( 'year' => 2020, 'decade' => '2020' ),
) as $protected_mode => $protected_args ) {
    $protected_query = new WP_Query();
    $GLOBALS['wp_the_query'] = $protected_query;
    $protected_query->parse_query( $protected_args );
    $protected_query->set( 'posts_per_page', -1 );
    $protected_query->set( 'date_query', array(
        'relation' => 'OR',
        array( 'year' => 2018 ),
        array( 'year' => 2020, 'month' => 1, 'day' => 1 ),
    ) );
    $protected_ids = wp_list_pluck( $protected_query->get_posts(), 'ID' );
    $assert( 'Archive date range intersects native date policy (' . $protected_mode . ')',
        in_array( $boundary_ids[1], $protected_ids, true ) &&
        ! in_array( $boundary_ids[0], $protected_ids, true ) &&
        1 === count( array_unique( wp_list_pluck( $protected_query->posts, 'post_date' ) ) ) );
}
$GLOBALS['wp_the_query'] = $main_backup;

$assert( 'CSS invalid object rejected', '' === WP_Plugin_ChronoArchive::safe_custom_css( array( 'bad' ) ) );
$assert( 'Legacy CSS cannot end style tag', false === strpos(
    WP_Plugin_ChronoArchive::safe_custom_css( '.x{} </style><script></script>' ), '<' ) );
$plugin_under_test->options['custom_css'] = '.ci{color:purple} </style><script></script>';
$plugin_under_test->plugin_enqueue_styles();
$inline_css = wp_styles()->get_data( 'chronoarchive-custom', 'after' );
$assert( 'Custom CSS enqueued through WP Styles', is_array( $inline_css ) && count( $inline_css ) > 0 );
$assert( 'Enqueued CSS cannot contain raw HTML tag', is_array( $inline_css ) &&
    false === strpos( implode( "\n", $inline_css ), '<' ) );

// WordPress 4.9+ already implements shortcode handling for both visual
// and legacy Text widgets via widget_text_content. Registering the old
// widget_text/do_shortcode global filter duplicates that core behavior and
// can alter shortcode/paragraph rendering order across unrelated widgets.
$assert( 'Plugin does not re-register obsolete global Text-widget shortcode filter',
    false === has_filter( 'widget_text', 'do_shortcode' ) &&
    false !== has_filter( 'widget_text_content', 'do_shortcode' ) );
$text_widget = new WP_Widget_Text();
foreach ( array(
    'legacy' => array( 'text' => '[chronoarchive type="yearly" format="html" limit="2"]', 'filter' => false, 'visual' => false ),
    'visual' => array( 'text' => '[chronoarchive type="yearly" format="html" limit="2"]', 'filter' => true, 'visual' => true ),
) as $mode => $instance ) {
    ob_start();
    $text_widget->widget(
        array( 'before_widget' => '<aside>', 'after_widget' => '</aside>',
            'before_title' => '<h3>', 'after_title' => '</h3>' ),
        $instance
    );
    $rendered_text_widget = ob_get_clean();
    $assert( 'Core ' . $mode . ' Text widget still expands ChronoArchive shortcode',
        false !== strpos( $rendered_text_widget, '<aside>' ) &&
        false !== strpos( $rendered_text_widget, '<a ' ) &&
        false !== strpos( $rendered_text_widget, '<ul>' ) &&
        false === strpos( $rendered_text_widget, '[chronoarchive' ) );
}

$widget = new ChronoArchive_Widget();
$widget_title = 'Archive \\ Library';
$saved_widget_title = $widget->update( array( 'title' => $widget_title ), array() );
ob_start();
$widget->form( $saved_widget_title );
$saved_widget_form = ob_get_clean();
$assert( 'Classic widget preserves literal backslashes in saved titles and forms',
    $widget_title === $saved_widget_title['title'] &&
    false !== strpos( $saved_widget_form, 'value="' . $widget_title . '"' ) );
$bad_instance = array( 'title' => array( 'bad' ), 'before' => array( 'bad' ),
    'type' => array( 'bad' ), 'format' => array( 'bad' ), 'post_type' => array( 'bad' ) );
$normalized = $widget->update( $bad_instance, array() );
$assert( 'Widget update rejects non-scalar fields', '' === $normalized['title'] &&
    'yearly' === $normalized['type'] && 'html' === $normalized['format'] );

foreach ( array( '3 extra-token', '-2', '3e2', '2.5', '7 invalid-suffix' ) as $bad_widget_limit ) {
    $invalid_widget_settings = $widget->update( array( 'type' => 'yearly', 'limit' => $bad_widget_limit ), array() );
    $assert( 'Classic widget rejects invalid limit before saving (' . $bad_widget_limit . ')',
        '' === $invalid_widget_settings['limit'] );
}
foreach ( array( '2' => 2, ' 4 ' => 4, '000' => 0 ) as $valid_widget_limit => $expected_widget_limit ) {
    $valid_widget_settings = $widget->update( array( 'type' => 'yearly', 'limit' => (string) $valid_widget_limit ), array() );
    $assert( 'Classic widget retains numeric limit (' . $valid_widget_limit . ')',
        (int) $valid_widget_settings['limit'] === $expected_widget_limit );
}
// A malicious limit in a *pre-upgrade stored widget* does not go through
// update(). Runtime must fail closed instead of rendering an unbounded list.
ob_start();
$widget->widget( array( 'before_widget' => '<aside>', 'after_widget' => '</aside>' ),
    array( 'type' => 'yearly', 'limit' => '3 extra-token' ) );
$malformed_stored_widget = ob_get_clean();
$assert( 'Historic widget invalid limit does not expose archive links',
    false !== strpos( $malformed_stored_widget, '<aside>' ) &&
    false === strpos( $malformed_stored_widget, '<a ' ) );

ob_start();
$widget->form( $bad_instance );
$form = ob_get_clean();
$assert( 'Malformed historic widget form renders safely', false !== strpos( $form, '<input' ) );
ob_start();
$widget->widget( array( 'before_widget' => '<aside>', 'after_widget' => '</aside>' ),
    array( 'type' => 'yearly', 'limit' => 2 ) );
$widget_output = ob_get_clean();
$assert( 'Classic widget renders archive links', false !== strpos( $widget_output, '<a ' ) );
$assert( 'Trusted widget theme wrappers are preserved', false !== strpos( $widget_output, '<aside>' ) &&
    false !== strpos( $widget_output, '</aside>' ) );

// A classic WP_Widget is NOT the main plugin instance: $this->version
// would be an undefined property here on PHP 8.x. Deregister to prove
// that the widget itself supplies the correct JS version on first use.
wp_dequeue_script( 'chronoarchive-dropdown' );
wp_deregister_script( 'chronoarchive-dropdown' );
$widget_version_warnings = array();
$old_error_handler = set_error_handler(
    static function ( $severity, $message ) use ( &$widget_version_warnings ) {
        if ( false !== strpos( $message, 'version' ) ) {
            $widget_version_warnings[] = $message;
        }
        return false;
    }
);
ob_start();
$widget->widget( array( 'before_widget' => '<aside>', 'after_widget' => '</aside>' ),
    array( 'type' => 'yearly', 'format' => 'option', 'limit' => 3 ) );
$widget_option_html = ob_get_clean();
restore_error_handler();
$dropdown_registration = wp_scripts()->registered['chronoarchive-dropdown'] ?? null;
$assert( 'Classic widget dropdown registers plugin-versioned JavaScript',
    $dropdown_registration &&
    WP_Plugin_ChronoArchive::VERSION === $dropdown_registration->ver );
$assert( 'Classic widget does not access an undefined version property',
    array() === $widget_version_warnings );
$assert( 'Classic widget emits accessible archive select',
    false !== strpos( $widget_option_html, '<select' ) &&
    false !== strpos( $widget_option_html, 'screen-reader-text' ) );

// Each shortcode and widget dropdown must have a unique ID in one page,
// with a matching accessible label, even with repeated content.
$two_dropdowns = array(
    do_shortcode( '[chronoarchive type="yearly" format="option" limit="2"]' ),
    do_shortcode( '[archives type="monthly" format="option" limit="2"]' ),
    $widget_option_html,
);
$dropdown_ids = array();
$dropdowns_have_labels = true;
foreach ( $two_dropdowns as $dropdown_html ) {
    if ( preg_match( '/<select\b[^>]*\bid="([^"]+)"/', $dropdown_html, $matches ) ) {
        $dropdown_ids[] = $matches[1];
        if ( false === strpos( $dropdown_html, 'for="' . $matches[1] . '"' ) ) {
            $dropdowns_have_labels = false;
        }
    } else {
        $dropdowns_have_labels = false;
    }
}
$assert( 'Multiple widgets and shortcodes use unique select IDs',
    3 === count( $dropdown_ids ) && 3 === count( array_unique( $dropdown_ids ) ) );
$assert( 'Each archive select has its own matching accessible label',
    $dropdowns_have_labels );

// WordPress's edit_css meta capability maps to unfiltered_html and is
// restricted for multisite site administrators. Exercise both capability
// paths using a temporary mapping filter on disposable CI only.
$css_test_user = get_current_user_id();
wp_set_current_user( 1 );
$assert( 'Test administrator has edit_css privilege on a single site',
    current_user_can( 'edit_css' ) );
$approved_by_admin = $plugin_under_test->sanitize_settings( array(
    'custom_css' => '.approved{color:blue}</style><script></script>',
    'use_cpt_archive' => '1',
) );
$assert( 'Authorized CSS settings receive explicit approval',
    '1' === $approved_by_admin['custom_css_approved'] &&
    false === strpos( $approved_by_admin['custom_css'], '<' ) );
$css_with_escape = '.archive::before{content:"\\2192"}';
$placeholder_with_backslash = 'Library \\ Archive';
$escaped_defaults = $plugin_under_test->sanitize_settings( array(
    'custom_css' => $css_with_escape,
    'default_select_text' => $placeholder_with_backslash,
) );
$assert( 'Settings API sanitization preserves CSS escapes and literal backslashes',
    $css_with_escape === $escaped_defaults['custom_css'] &&
    $placeholder_with_backslash === $escaped_defaults['default_select_text'] );

// Emulate the WP multisite subsite-admin permission boundary without
// actually changing the user roles or network configuration.
$deny_edit_css = static function ( $caps, $cap ) {
    return 'edit_css' === $cap ? array( 'do_not_allow' ) : $caps;
};
update_option( 'WP_ChronoArchive_options', array(
    'custom_css' => '.old{color:green}',
    'use_cpt_archive' => '',
) );
add_filter( 'map_meta_cap', $deny_edit_css, 10, 2 );
$assert( 'Site administrator may manage options without edit_css',
    current_user_can( 'manage_options' ) && ! current_user_can( 'edit_css' ) );
$blocked_css = $plugin_under_test->sanitize_settings( array(
    'custom_css' => '.attacker{background:url(https://example.test/track)}',
    'custom_css_approved' => '1',
    'use_cpt_archive' => '1',
) );
$assert( 'Unprivileged CSS write and self-approval refused',
    '.old{color:green}' === $blocked_css['custom_css'] &&
    '' === $blocked_css['custom_css_approved'] &&
    '1' === $blocked_css['use_cpt_archive'] );
ob_start();
$plugin_under_test->options_page();
$read_only_css_admin = ob_get_clean();
$assert( 'Restricted administrator sees disabled CSS editor',
    false !== strpos( $read_only_css_admin, 'chronoarchive-custom-css' ) &&
    false !== strpos( $read_only_css_admin, 'disabled=' ) );

update_option( 'WP_ChronoArchive_options', $approved_by_admin );
$unchanged_css = $plugin_under_test->sanitize_settings( array(
    'custom_css' => '.overwrite{color:red}',
    'use_cpt_archive' => '',
) );
$assert( 'Non-edit_css save preserves previously approved CSS',
    $unchanged_css['custom_css'] === $approved_by_admin['custom_css'] &&
    '1' === $unchanged_css['custom_css_approved'] );
remove_filter( 'map_meta_cap', $deny_edit_css, 10 );
delete_option( 'WP_ChronoArchive_options' );
wp_set_current_user( $css_test_user );

// Global settings must apply to omitted attributes on all three shortcode
// aliases while each explicit shortcode attribute remains authoritative.
$validated_defaults = $plugin_under_test->sanitize_settings( array(
    'custom_css' => '',
    'default_type' => 'monthly',
    'default_format' => 'option',
    'default_order' => 'ASC',
    'default_limit' => '3',
    'default_show_post_count' => '1',
    'default_select_text' => 'Browse months',
) );
$assert( 'Admin default choices are validated and persisted',
    'monthly' === $validated_defaults['default_type'] &&
    'option' === $validated_defaults['default_format'] &&
    'ASC' === $validated_defaults['default_order'] &&
    '3' === $validated_defaults['default_limit'] &&
    '1' === $validated_defaults['default_show_post_count'] &&
    'Browse months' === $validated_defaults['default_select_text'] );
update_option( 'WP_ChronoArchive_options', $validated_defaults );
$plugin_under_test->_set_options();
foreach ( array( 'archives', 'arcpromat', 'chronoarchive' ) as $shortcode_alias ) {
    $default_output = do_shortcode( '[' . $shortcode_alias . ']' );
    $assert( 'Global dropdown defaults apply to ' . $shortcode_alias,
        false !== strpos( $default_output, '<select' ) &&
        false !== strpos( $default_output, '>Browse months</option>' ) &&
        3 === substr_count( $default_output, '<option value=' ) - 1 );
}
$override_output = do_shortcode( '[chronoarchive type="yearly" format="html" order="DESC" show_post_count="0" limit="2"]' );
$assert( 'Explicit shortcode attributes override global defaults',
    false === strpos( $override_output, '<select' ) &&
    2 === substr_count( $override_output, '<li>' ) &&
    false !== strpos( $override_output, '2026' ) &&
    false === strpos( $override_output, '&nbsp;(' ) );
$bad_defaults = $plugin_under_test->sanitize_settings( array(
    'default_type' => 'script',
    'default_format' => 'iframe',
    'default_order' => 'DROP TABLE',
    'default_limit' => '1 extra-token',
    'default_show_post_count' => '',
    'default_select_text' => '<svg onload=0>',
) );
$assert( 'Malicious shortcode defaults fail closed',
    'yearly' === $bad_defaults['default_type'] &&
    'html' === $bad_defaults['default_format'] &&
    'DESC' === $bad_defaults['default_order'] &&
    '' === $bad_defaults['default_limit'] &&
    '' === $bad_defaults['default_show_post_count'] &&
    false === stripos( $bad_defaults['default_select_text'], '<svg' ) );
delete_option( 'WP_ChronoArchive_options' );
$plugin_under_test->_set_options();

// Render administrator settings with a malicious historic textarea value.
// WordPress esc_textarea() must keep the payload inside the textarea.
update_option( 'WP_ChronoArchive_options', array(
    'custom_css' => '</textarea><script>/* fixture */</script>',
    'use_cpt_archive' => '1',
) );
$old_user = get_current_user_id();
wp_set_current_user( 1 );
ob_start();
$plugin_under_test->options_page();
$admin_html = ob_get_clean();
$assert( 'Admin settings screen renders', false !== strpos( $admin_html, 'chronoarchive-custom-css' ) );
$assert( 'Admin dashboard includes generator and shortcode examples',
    false !== strpos( $admin_html, 'chronoarchive-builder' ) &&
    false !== strpos( $admin_html, 'chronoarchive-generated' ) &&
    false !== strpos( $admin_html, '[chronoarchive type=&quot;monthly&quot; format=&quot;option&quot;]' ) &&
    6 === substr_count( $admin_html, 'class="ca-preset"' ) );
$assert( 'Global defaults form and CSS controls are accessible',
    false !== strpos( $admin_html, '[default_type]' ) &&
    false !== strpos( $admin_html, '[default_format]' ) &&
    false !== strpos( $admin_html, '[default_order]' ) &&
    false !== strpos( $admin_html, '[default_limit]' ) &&
    false !== strpos( $admin_html, '[default_show_post_count]' ) &&
    false !== strpos( $admin_html, '[default_select_text]' ) &&
    false !== strpos( $admin_html, '<details class="ca-advanced">' ) &&
    1 === substr_count( $admin_html, '<form ' ) );


$assert( 'Settings screen has no redundant fork or licensing footer',
    false === stripos( $admin_html, 'Fork of Annual Archive' ) &&
    false === stripos( $admin_html, 'distributed under the GPL' ) &&
    0 === preg_match( '/ChronoArchive [0-9]+\.[0-9]+\.[0-9]+-beta[0-9]+\./', $admin_html ) );
$assert( 'Admin textarea closes only once', 1 === substr_count( $admin_html, '</textarea>' ) );
$assert( 'Admin saved CSS cannot inject script', false === stripos( $admin_html, '<script>' ) );
$assert( 'Admin settings form includes WordPress nonce', false !== strpos( $admin_html, '_wpnonce' ) );

// A closed/vulnerable predecessor can still coexist with a new installation.
// It owns the same historical shortcode names, so warn administrators
// explicitly, without silently deactivating or modifying the old plugin.
$original_plugin_activation = get_option( 'active_plugins', array() );
$original_plugin_activation = is_array( $original_plugin_activation ) ? $original_plugin_activation : array();
ob_start();
$plugin_under_test->legacy_plugin_conflict_notice();
$no_legacy_notice = ob_get_clean();
$assert( 'No predecessor warning when Annual Archive is inactive', '' === $no_legacy_notice );

update_option( 'active_plugins', array_merge( $original_plugin_activation, array( 'anual-archive/annual_archive.php' ) ) );
ob_start();
$plugin_under_test->legacy_plugin_conflict_notice();
$legacy_notice = ob_get_clean();
$assert( 'Administrator sees old-plugin shortcode collision warning',
    false !== strpos( $legacy_notice, 'notice-warning' ) &&
    false !== strpos( $legacy_notice, '[archives]' ) &&
    false !== strpos( $legacy_notice, '[arcpromat]' ) &&
    false !== strpos( $legacy_notice, 'deactivate Annual Archive' ) );
wp_set_current_user( 0 );
ob_start();
$plugin_under_test->legacy_plugin_conflict_notice();
$unauthorized_notice = ob_get_clean();
$assert( 'Predecessor conflict notice is restricted to plugin managers', '' === $unauthorized_notice );
wp_set_current_user( 1 );
update_option( 'active_plugins', $original_plugin_activation );

delete_option( 'WP_ChronoArchive_options' );
wp_set_current_user( 0 );
ob_start();
$plugin_under_test->options_page();
$guest_page = ob_get_clean();
$assert( 'Settings page is not shown without capability', '' === $guest_page );
wp_set_current_user( $old_user );

$editor_id = wp_insert_user( array(
    'user_login' => 'ca-ci-contributor',
    'user_pass' => wp_generate_password( 24 ),
    'user_email' => 'contributor@example.test',
    'role' => 'contributor',
) );
$assert( 'Contributor fixture created', ! is_wp_error( $editor_id ) );
if ( ! is_wp_error( $editor_id ) ) {
    wp_set_current_user( $editor_id );
    $contributor_html = do_shortcode(
        '[chronoarchive type="yearly" limit="2" before="<span onclick=0>Test</span>" after="<img src=x onerror=0>"]'
    );
    $assert( 'Contributor shortcode strips scriptable event handlers',
        false === stripos( $contributor_html, 'onclick=' ) &&
        false === stripos( $contributor_html, 'onerror=' ) );
    // Exercise the same allowlist in a contributor context.
    foreach ( array( 'archives', 'arcpromat', 'chronoarchive' ) as $contributor_alias ) {
        $contributor_shortcode = '[' . $contributor_alias . ' tag=\'ul data-ca-probe="marker"\' limit=\'2\']';
        $contributor_output = do_shortcode( $contributor_shortcode );
        $assert( 'Contributor role cannot inject shortcode tag attribute (' . $contributor_alias . ')',
            0 === strpos( trim( $contributor_output ), '<ul>' ) &&
            false !== strpos( $contributor_output, '<a ' ) &&
            false === stripos( $contributor_output, 'data-ca-probe=' ) &&
            false === stripos( $contributor_output, 'marker' ) );
    }
    ob_start();
    $plugin_under_test->options_page();
    $contrib_admin_html = ob_get_clean();
    $assert( 'Contributor cannot access options page', '' === $contrib_admin_html );
    wp_set_current_user( $old_user );
}


// Regressions for the documented Annual Archive XSS advisory *classes*.
// These are additional controls for the fork, NOT proof that the advisory's
// exact original exploit paths have been exhaustively reproduced.
$cve_select = do_shortcode(
    '[chronoarchive type="yearly" format="option" limit="2" select_text="<img src=x onerror=0>"]'
);
$assert( 'CVE class: dropdown text never creates active image HTML',
    1 === substr_count( $cve_select, '<select' ) &&
    false === stripos( $cve_select, '<img' ) &&
    false === stripos( $cve_select, 'onerror=' ) );
$assert( 'CVE class: malicious dropdown keeps accessible text label',
    false !== strpos( $cve_select, 'screen-reader-text' ) &&
    false !== strpos( $cve_select, '<option value="">' ) );

$cve_direct = WP_Plugin_ChronoArchive::wp_get_archives_advanced( array(
    'type'   => 'yearly',
    'limit'  => 2,
    'echo'   => 0,
    'before' => '<span onclick="">Start</span>',
    'after'  => '<a href="javascript:">End</a>',
) );
$assert( 'CVE class: direct API output excludes HTML event handlers',
    is_string( $cve_direct ) && false !== strpos( $cve_direct, '<a ' ) &&
    false === stripos( $cve_direct, 'onclick=' ) );
$assert( 'CVE class: direct API output excludes javascript URL schemes',
    false === stripos( $cve_direct, 'javascript:' ) );

$cve_widget = $widget->update( array(
    'title'       => '"><img src=x onerror=0>',
    'type'        => 'yearly',
    'format'      => 'option',
    'select_text' => '</option><svg onload=0>',
    'before'      => '<span onclick=0>Before</span>',
    'after'       => '<img src=x onerror=0>',
), array() );
ob_start();
$widget->form( $cve_widget );
$cve_form = ob_get_clean();
$assert( 'CVE class: saved widget form escapes HTML injections',
    false === stripos( $cve_form, '<img' ) &&
    false === stripos( $cve_form, '<svg' ) &&
    false === stripos( $cve_form, 'onerror=' ) &&
    false === stripos( $cve_form, 'onload=' ) );
ob_start();
$widget->widget( array(
    'before_widget' => '<aside>', 'after_widget' => '</aside>',
    'before_title' => '<h3>', 'after_title' => '</h3>',
), $cve_widget );
$cve_widget_render = ob_get_clean();
$assert( 'CVE class: saved widget render neutralizes executable tags',
    false !== strpos( $cve_widget_render, '<select' ) &&
    false === stripos( $cve_widget_render, '<img' ) &&
    false === stripos( $cve_widget_render, '<svg' ) &&
    false === stripos( $cve_widget_render, '<script' ) &&
    false === stripos( $cve_widget_render, 'onclick=' ) &&
    false === stripos( $cve_widget_render, 'onerror=' ) );

// Annual Archive 1.6.0 persisted widget options with an unsafe array merge.
// During an upgrade, existing database values can bypass our new update()
// sanitizer. Assert the direct form and public render sinks are still safe.
$legacy_raw_instance = array(
    'title'       => '"><img id="legacy-title-xss" src=x onerror=0>',
    'format'      => 'option',
    'type'        => 'yearly',
    'select_text' => '</option><svg id="legacy-select-xss" onload=0>',
    'before'      => '<script id="legacy-before-xss">/* fixture */</script>',
    'after'       => '<img id="legacy-after-xss" src=x onerror=0>',
    'limit'       => '2',
);
ob_start();
$widget->form( $legacy_raw_instance );
$legacy_form_html = ob_get_clean();
// The harmless *text* "onerror=" may still appear inside an HTML-escaped
// input value; assert no active tags. Treating that text as a live event
// attribute would produce a false positive in string-based scanning.
$assert( 'Annual Archive 1.6.0 raw saved widget never inserts active admin tags',
    false === stripos( $legacy_form_html, '<img' ) &&
    false === stripos( $legacy_form_html, '<svg' ) &&
    false === stripos( $legacy_form_html, '<script' ) );
foreach ( array( 'option', 'html' ) as $legacy_format ) {
    $legacy_raw_instance['format'] = $legacy_format;
    ob_start();
    $widget->widget( array(
        'before_widget' => '<aside>', 'after_widget' => '</aside>',
        'before_title' => '<h3>', 'after_title' => '</h3>',
    ), $legacy_raw_instance );
    $legacy_render_html = ob_get_clean();
    $assert( 'Annual Archive 1.6.0 raw widget values safe in ' . $legacy_format,
        false !== strpos( $legacy_render_html, '<a ' ) ||
        'option' === $legacy_format && false !== strpos( $legacy_render_html, '<select' ) );
    $assert( 'Annual Archive 1.6.0 raw widget has no executable nodes in ' . $legacy_format,
        false === stripos( $legacy_render_html, '<script' ) &&
        false === stripos( $legacy_render_html, '<svg' ) &&
        0 === preg_match( '/<[^>]+\son(?:load|error|click|mouseover)\s*=/i', $legacy_render_html ) &&
        false === stripos( $legacy_render_html, 'href="javascript:' ) );
}

register_post_type( 'ca_qa_public', array( 'public' => true, 'has_archive' => false ) );
$cpt_id = wp_insert_post( array(
    'post_type' => 'ca_qa_public', 'post_status' => 'publish',
    'post_date' => '2020-06-15 12:00:00', 'post_title' => 'CA-CI Public CPT',
), true );
$assert( 'Public CPT fixture created', ! is_wp_error( $cpt_id ) );
if ( ! is_wp_error( $cpt_id ) ) {
    $fixture_ids[] = $cpt_id;
    $cpt_html = do_shortcode( '[chronoarchive type="yearly" post_type="ca_qa_public" use_cpt_archive="1"]' );
    $assert( 'CPT without archive gets safe fallback URL',
        false !== strpos( $cpt_html, 'post_type=ca_qa_public' ) );
}
unregister_post_type( 'ca_qa_public' );

foreach ( $fixture_ids as $id ) {
    wp_delete_post( $id, true );
}

echo "\nWordPress integration: {$passed} passed, {$failed} failed.\n";
exit( $failed ? 1 : 0 );
