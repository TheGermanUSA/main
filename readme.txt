=== Site Cloner ===
Contributors: sitecloner
Tags: clone, scrape, import, migration, crawler
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 1.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Clone pages, images, menus, layout styles, a mirroring theme, and a mirrored menu plugin from a public website URL.

== Description ==

Site Cloner lets an administrator paste a website URL, choose how many levels of links to follow, import discovered pages, generate a WordPress theme that mirrors the source site, and install a menu plugin that recreates the original navigation design and behavior.

Features:

* Crawl a starting URL with depth 0–5
* Same-domain restriction (recommended)
* No hard limit on the number of pages copied
* Generates and activates a WordPress theme from source header/footer/CSS/logo
* Generates and activates a Site Cloner Menu plugin with source nav classes, dropdowns, and mobile toggle
* Imports published WordPress pages with structural HTML, classes, and inline styles
* Captures stylesheets for the mirrored theme and menu
* Builds WordPress navigation menus from the source site nav
* Sets the start URL as the static front page
* Sideloads images into the Media Library
* Rewrites internal links between imported pages when the job finishes
* Progress UI with cancel support

Only use this plugin on websites you own or are authorized to copy.

== Installation ==

1. Upload the `site-cloner` folder to `/wp-content/plugins/`
2. Activate **Site Cloner** through the Plugins screen
3. Open **Tools → Site Cloner**

== Usage ==

1. Enter the website URL
2. Choose crawl depth:
   * 0 = only the URL entered
   * 1 = that page plus pages linked from it
   * 2+ = continue following links level by level
3. Optionally adjust the same-domain setting
4. Click **Start cloning**
5. Review imported drafts under Pages

== Frequently Asked Questions ==

= Does this create a pixel-perfect copy of the original site? =

It improves layout fidelity by preserving structure/CSS and generating menus, but WordPress theme chrome and JavaScript-driven apps are not fully reproduced.

= Are pages published automatically? =

Yes. Pages are published so menus and the front page work immediately after cloning.

== Changelog ==

= 1.3.0 =
* Generate and activate a Site Cloner Menu plugin mirroring source nav design/behavior
* Capture menu classes, toggles, dropdown CSS, and click/hover interactions

= 1.2.0 =
* Generate and activate a WordPress theme that mirrors the source site
* Capture header/footer chrome, logo, and full CSS into the theme

= 1.1.0 =
* Preserve layout markup, classes, and inline styles
* Capture and scope remote stylesheets
* Generate WordPress menus from source navigation
* Set the cloned start URL as the static front page

= 1.0.0 =
* Initial release
