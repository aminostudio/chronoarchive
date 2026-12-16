=== ChronoArchive ===
Contributors: aminostudiofr
Tags: archives, shortcode, widget, date archives, custom post types
Requires at least: 6.5
Tested up to: 7.2
Stable tag: 2.1.1
Requires PHP: 7.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Create WordPress archive lists by year, month, week, day, decade or post title. Shortcodes, dropdowns, a visual builder and a classic widget.

== Description ==

**Every story has a timeline.**

ChronoArchive helps readers explore the history of a WordPress site. Create flexible archive navigation for blogs, online publications, editorial collections and other content-rich websites, using a shortcode or a classic widget.

Choose how to organize your content, configure the presentation, and place the archive wherever a WordPress shortcode is supported. The settings page includes a visual shortcode builder, so you can create your archive without writing PHP.

= Seven archive modes =

* Yearly: browse published posts by year.
* Monthly: navigate by month.
* Weekly: explore calendar weeks, including weeks spanning two years.
* Daily: browse publication dates.
* Decade: group years into explicit ranges, such as 2020–2029.
* Alphabetical: browse individual posts by title.
* Post by post: list individual posts in publication-date order.

= Flexible presentation =

* Display archive links or a dropdown selector.
* Configure sort direction, entry limits and post counts.
* Set a custom dropdown placeholder.
* Select supported public custom post types.
* Configure site-wide defaults or override them for each shortcode.
* Use the classic WordPress widget with its own settings.
* Insert shortcodes in the WordPress Shortcode block.

= Shortcode builder =

Open **Settings → ChronoArchive** to configure your defaults and build a shortcode using the visual generator. Six ready-to-use examples, copy controls and an attribute reference help you get started.

The builder produces explicit shortcode attributes, so your copied configuration remains independent of subsequent changes to global defaults.

= Quick examples =

A yearly archive with post counts:

`[chronoarchive type="yearly" show_post_count="1"]`

A chronological list of decades:

`[chronoarchive type="decade" order="ASC"]`

The ten most recent weekly archives:

`[chronoarchive type="weekly" limit="10"]`

A monthly dropdown:

`[chronoarchive type="monthly" format="option" select_text="Choose a month"]`

An alphabetical list:

`[chronoarchive type="alpha" limit="20"]`

= Built for WordPress =

ChronoArchive uses native WordPress query APIs and works with published content from supported public post types. Grouped archives are calculated from paginated queries, with caching and input validation.

Version 2.1.1 has been tested with WordPress 7.2, including archive navigation, shortcode and widget rendering, browser tests and multisite checks. Site-specific themes, custom filters and very large content collections should be tested before deployment.

ChronoArchive is free and open source, maintained by [Amino Studio](https://aminostudio.fr/).

= Documentation and support =

* [WordPress.org support forum](https://wordpress.org/support/plugin/chronoarchive/): questions and troubleshooting.
* [Source code and issue tracker](https://github.com/aminostudio/chronoarchive): development and technical documentation.
* [Migration guide](https://github.com/aminostudio/chronoarchive/blob/main/docs/WPORG-REVIEW-2.1.1.md): legacy shortcodes, settings, hooks and archive URLs.
* [Release history](https://github.com/aminostudio/chronoarchive/blob/main/CHANGELOG.md): technical changes.

= Credits =

ChronoArchive is independently developed and maintained by Amino Studio. It originated from Annual Archive by Twinpictures and its contributors. Original copyright and GPL license notices are preserved in LICENSE and docs/NOTICE.md.

== Installation ==

1. In WordPress, go to **Plugins → Add New**, search for ChronoArchive and install it. Alternatively, upload the plugin ZIP.
2. Activate ChronoArchive.
3. Go to **Settings → ChronoArchive** to configure defaults and generate a shortcode.
4. Insert the shortcode in a Shortcode block, or add the classic widget where your theme supports it.
5. Check the archive links and dropdown navigation on your site.

Back up your site before replacing an older archive plugin.

== Frequently Asked Questions ==

= Do I need to write code? =

No PHP is required for standard use. Choose your settings in the shortcode builder, copy the shortcode and insert it in your page or post.

= What archive types are available? =

The type attribute accepts yearly, monthly, weekly, daily, decade, alpha and postbypost.

= Can I use the block editor? =

Yes. Insert the shortcode using the core WordPress Shortcode block. ChronoArchive also provides a classic widget; it does not currently include a dedicated Gutenberg block.

= Can I use custom post types? =

Yes, for supported public post types, using the post_type attribute or the builder. Test their permalinks and archive configuration in your theme.

= Can I customize the appearance? =

ChronoArchive displays archive links and dropdowns within your theme. Use WordPress Additional CSS or your theme's styling features to customize their appearance. The plugin does not include an arbitrary CSS editor.

= How do I migrate from an older version or Annual Archive? =

Back up your site and identify shortcodes belonging to the old archive plugin. Replace ChronoArchive-owned [archives] or [arcpromat] tags with [chronoarchive], retaining the attributes. Leave shortcodes belonging to other plugins unchanged. The plugin does not automatically rewrite saved content.

Existing classic widgets remain supported. Review the migration guide before replacing an older installation.

= What happens to previously saved custom CSS? =

Old values remain recoverable in the original database option, but are no longer applied by the plugin. Review them before moving them to WordPress Additional CSS.

= Do custom filters and saved archive URLs need migration? =

Migrate old plugin-specific widget_* hooks to chronoarchive_widget_* equivalents. WordPress's native widget_title filter is unchanged.

For manually saved archive links, replace chrono_week with chronoarchive_week and decade with chronoarchive_decade, preserving the rest of the URL.

Legacy getarchives_where and getarchives_join callbacks are not executed. When callbacks are registered on either legacy hook, ChronoArchive returns no results to preserve possible content restrictions. Developers should migrate to scoped posts_where, posts_join or pre_get_posts hooks, checking the chronoarchive_origin query flag and safely parameterizing any custom SQL.

= Does ChronoArchive work on multisite? =

Multisite permissions and site-specific settings are included in the automated test suite. Test your network configuration and any custom filters before deploying.

= How can I report a security issue? =

Contact Amino Studio privately through https://aminostudio.fr/ instead of posting vulnerability details in a public forum. See SECURITY.md in the project repository.

== Screenshots ==

1. Settings dashboard: configure global defaults and access the shortcode tools in one place.
2. Live shortcode builder: generate a weekly archive dropdown with post counts and copy the shortcode.
3. Ready-made shortcode presets and supported attribute reference.
4. Live demonstration of all seven archive modes and dropdown navigation, rendered with real WordPress content. The purple presentation uses site-specific CSS; ChronoArchive inherits your theme's styling.

== Changelog ==

= 2.1.1 =

* First release distributed through WordPress.org, tested with WordPress 7.2.
* Seven archive modes, shortcode builder, dropdowns and classic widget.
* Removed the legacy CSS editor and CSS output; previous values remain recoverable.
* Retired shared shortcode aliases while preserving the dedicated [chronoarchive] shortcode and classic widgets.
* Prefixed plugin-specific hooks, settings, query parameters and cache identifiers.
* Updated resource URL handling to use WordPress APIs.
* Maintained original licensing and attribution.

Earlier development versions and technical history are documented in the project repository.

== Upgrade Notice ==

= 2.1.1 =

Back up your site before replacing an older version. Migrate legacy shortcodes, widget hooks and saved archive URLs as described in the migration guide. Review any previously saved CSS before moving it to WordPress Additional CSS.
