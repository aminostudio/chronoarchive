<p align="center">
  <img src="./assets/chronoarchive-banner.svg" alt="ChronoArchive — A better view of WordPress history, by Amino Studio." width="100%" />
</p>

<p align="center"><strong>Chronological archives for WordPress, redesigned with care for compatibility, accessibility and security.</strong></p>

<p align="center">
  <a href="https://github.com/aminostudio/chronoarchive/compare/release/2.1.0-rc.1...release/2.1.1-rc.1">Release candidate</a> ·
  <a href="https://github.com/aminostudio/chronoarchive/issues">Issues &amp; roadmap</a> ·
  <a href="https://github.com/aminostudio/chronoarchive/actions">Quality checks</a> ·
  <a href="https://aminostudio.fr/">Amino/STUDIO</a>
</p>

---

### What is ChronoArchive?

**ChronoArchive** is an independently maintained GPL fork of **Annual Archive** by Twinpictures. The project modernizes a familiar WordPress feature: navigating published content across time.

ChronoArchive supports **yearly, monthly, weekly, daily and decade archives**, alongside alphabetical and post-by-post listings. It provides shortcodes, a classic widget, public custom-post-type support where applicable, and keyboard-friendly select navigation.

### Shortcodes

```text
[chronoarchive type="yearly" show_post_count="1"]
[chronoarchive type="decade" order="ASC"]
[chronoarchive type="weekly" limit="10"]
[chronoarchive type="monthly" format="option" select_text="Choose a month"]
[chronoarchive type="alpha" limit="20"]
[chronoarchive type="postbypost" limit="20"]
```

Identify archive content that uses the retired `[archives]` or `[arcpromat]` tags and update ChronoArchive-owned content to `[chronoarchive]`. The [migration guide](docs/WPORG-REVIEW-2.1.1.md) covers saved CSS, widget filters and archived URLs.

> **2.1.1 review candidate.** Follow the [WordPress.org review, migration and acceptance guide](docs/WPORG-REVIEW-2.1.1.md) before distribution. The candidate ZIP is available through the release candidate’s GitHub Actions checks.

### How we're building it

| Area | Approach |
| --- | --- |
| Security | Preserve upstream attribution; review XSS advisories, WordPress permissions and input/output boundaries |
| Compatibility | Test older WordPress/PHP combinations, custom post types and legacy shortcodes |
| Accessibility | Labeled dropdowns, keyboard behavior, semantic output |
| Quality | Automated PHP and JavaScript tests, real WordPress and multisite CI, HTTP archive checks |
| Transparency | Open issues, documented blockers and reviewable pull requests |

The [integrated security review](https://github.com/aminostudio/chronoarchive/pull/10) documents the earlier changes. The [release gates](docs/RELEASE-GATES.md) describe the checks to run before submitting the packaged plugin.

**Current release gates:** [Security audit #2](https://github.com/aminostudio/chronoarchive/issues/2) · [WordPress.org metadata #3](https://github.com/aminostudio/chronoarchive/issues/3) · [SQL and integration #4](https://github.com/aminostudio/chronoarchive/issues/4).

WordPress.org approval follows technical validation and requires a separate submission.

### Provenance and license

ChronoArchive is a **GPL-2.0-or-later** project based on **Annual Archive**, originally by **Twinpictures** and contributors. Inherited credits and third-party license notices are preserved in the [distribution notice](docs/NOTICE.md) and inherited source files.

Maintained by **[Amino/STUDIO](https://aminostudio.fr/)**. See the [security policy](SECURITY.md) for private vulnerability reporting.
