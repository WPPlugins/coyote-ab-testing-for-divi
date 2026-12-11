=== Coyote A/B Testing for Divi ===
Contributors: wiredcoyotedigital
Tags: ab testing, split testing, a/b testing, divi, conversion
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A/B and split testing for Divi 5. Test sections, rows and modules, see which version wins, then keep it. No outside service, no visitor limits.

== Description ==

Divi 4 had split testing built in. Divi 5 doesn't. Coyote A/B Testing for Divi brings it back, rebuilt for Divi 5 and for cached, fast sites.

Make two versions of a section, row or module in Divi: a different headline, a different button, a different layout. Each visitor sees one version, and the plugin counts which one gets more clicks, form sends or visits to your thank-you page. When there's a clear winner, keep it with one click.

= Not affiliated with Divi or Elegant Themes =

Coyote A/B Testing for Divi is an independent plugin made by Wiredcoyote Digital. It is not affiliated with, endorsed by or sponsored by Elegant Themes, Inc. or the Divi theme. Divi and Elegant Themes are trademarks of Elegant Themes, Inc., used here only to describe which theme this plugin works with.

= How it works =

1. Add a test under Settings > A/B Testing and give it a short ID, such as hero.
2. In Divi, duplicate the section, row or module you want to test and change the copy. On each version, go to Advanced > Attributes > Add Attribute and add an attribute named class, with the class the plugin gives you as its value.
3. Mark the goal, such as the button you want clicked, and start the test.

= What it does =

* **Test anything Divi can build.** Any section, row or module, including global sections and Theme Builder templates. All versions stay visible in the Visual Builder so you can edit them; visitors see one.
* **Unlimited tests, unlimited visitors.** No monthly view quotas and no account to create.
* **Three kinds of goal:** a click on a button or link, a Divi contact form sent successfully, or a visit to a page such as a thank-you page.
* **Works with page caching.** Every version is in the page and a tiny script in the page head picks one before anything is drawn. Cached pages, CDNs and speed plugins keep working, and the original doesn't flash before the chosen version.
* **Results in plain English.** For each version: views, goals, conversion rate, change against the original and its chance of beating the original. A winner is only named once each version has enough data, so an early lucky streak doesn't fool you.
* **Keep the winner.** End the test and everyone sees the version you keep. Then remove the other versions from your pages in one click. The pages no longer need the plugin, and the change can be undone.
* **Preview links** show each version without counting anything.
* **Your own visits don't count.** Logged-in editors and search engine bots see the original and are never counted.

= Privacy =

All data stays in your WordPress database. Results are stored as daily totals per version, never per visitor. One first-party cookie remembers which version a visitor sees. Nothing is sent to any outside service.

If your visitors need to agree to statistics cookies first, switch on the consent setting. It works with consent plugins that support the WP Consent API, such as Complianz and CookieYes. Visitors who haven't agreed see the original and aren't counted.

= Works with any cache, works best with Coyote Speed for Divi =

The plugin clears stored pages automatically in Coyote Speed for Divi, WP Rocket, LiteSpeed Cache, W3 Total Cache, WP Super Cache and SiteGround Optimizer when a test starts or ends. The settings page lists any speed plugin it finds and what, if anything, to check.

With [Coyote Speed for Divi](https://wordpress.org/plugins/coyote-speed-for-divi/) everything is handled for you, including making sure the test script is never delayed.

= Coyote A/B Testing for Divi Pro =

Everything above is free, with no locked features, visitor limits or upgrade nags. For bigger tests and shops there's an optional paid add-on, [Coyote A/B Testing for Divi Pro](https://wiredcoyotedigital.com/coyote-ab-testing-for-divi/). It uses the same settings page and adds:

* Up to five versions per test, and custom traffic splits such as 80/20.
* Whole-page tests: compare two or more entirely different Divi pages.
* Targeting: run a test only for mobile or desktop visitors, new or returning visitors, or visitors from a campaign link.
* Results by device, so you can see when a version wins on mobile but loses on desktop.
* WooCommerce goals: add to cart and completed orders, with the winner decided on revenue per visitor if you choose.
* Scheduled tests, and an automatic winner that ends the test and emails you.
* An estimate of how long a test needs, CSV export, and sending each visitor's version to Google Analytics 4 or Plausible.

== Installation ==

1. Install and activate the plugin.
2. Go to Settings > A/B Testing and add your first test.
3. Follow the steps on screen to add the classes in Divi, then start the test.

== Frequently Asked Questions ==

= Does it work with Divi 4? =

It's built for Divi 5. Tests work in Divi 4 too, using Divi 4's CSS Class field (Advanced > CSS ID & Classes), but removing the losing versions automatically only works with Divi 5 pages. On Divi 4 pages you remove them by hand.

= Will it slow my site down? =

It adds a few lines of CSS and a small inline script to pages, and only while you have tests. Each visitor sends at most two tiny requests per test: one when they first see it and one when they reach the goal.

= How long should a test run? =

Until the results screen names a winner, and ideally for at least a full week so weekdays and weekends are both included. Low-traffic pages can take weeks. If two versions perform about the same, the plugin says so instead of picking one at random.

= Is it bad for SEO? =

No. Every visitor, including search engines, gets the same page address, and search engines see the original. There are no redirects or hidden pages. (Pro's whole-page tests do send visitors to another page, but never search engines, and the other pages point search engines to the original.)

= What does "chance to beat original" mean? =

How likely it is, given the results so far, that a version really does better than the original rather than just getting lucky. The plugin waits until it reaches 95% (you can change this) and each version has a minimum number of views and goals.

= Can I test two whole pages against each other? =

Not with the free plugin: put both designs on the same page as separate sections and test those. The Pro add-on can test whole pages against each other.

== Changelog ==

= 1.0.0 =
* First public release.
