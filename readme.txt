=== Quintaphon Featured Image Autopilot ===
Contributors: quintaphon
Donate link: https://buymeacoffee.com/quintaphon
Tags: featured image, thumbnail, bulk, default image, media
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Set, replace and remove featured images in bulk, give posts an image automatically when they are saved, and manage images right from your post lists.

== Description ==

Quintaphon Featured Image Autopilot takes care of the featured images on your site.

* **Dashboard**: see how many published posts, pages and custom post types have a featured image, and jump straight to the ones that are missing one.
* **Bulk Manager**: a five step wizard that sets one image on many posts, replaces old images with a new one, removes an image, spreads a set of images at random, removes all images or cleans up references to deleted images. Narrow the run by post type, category or tag, preview every change, then apply it in small batches that stay fast on large sites.
* **Automated Presets**: rules that give a post its featured image the moment it is saved, by category, tag, author, post type or custom taxonomy, with the first image in the content as an optional first choice.
* **Columns & Preferences**: a Featured image column in your post, page and custom type lists to set, change or remove images without opening a post, a "Featured image for" column in the media library, a "Without featured image" view on every list and a minimum role setting.

Everything is free. No ads, no upsells, no remote calls.

== Installation ==

1. Upload the `quintaphon-featured-image-autopilot` folder to `/wp-content/plugins/`, or install the ZIP from Plugins > Add New > Upload Plugin.
2. Activate the plugin.
3. Open **Featured Images** in the admin menu.

== Frequently Asked Questions ==

= Does it change images on my posts when I activate it? =

No. Images only change when you run a bulk task, use the image column, or add Automated Presets rules (which act when a post is saved).

= Which rule wins when several match? =

The first image in the content (when switched on) comes first, then custom taxonomy rules, tag rules, category rules, author rules and finally post type rules. The order of the list does not matter.

= Can I undo a bulk run? =

Not automatically. Bulk changes write straight to the database, so make a backup before large runs.

= My media is stored on S3 or R2. Is the orphan cleanup safe? =

Yes. It only looks at the media library records, never at files on disk.

= Who can use the plugin? =

Pick Administrator, Editor or Author as the minimum role on Columns & Preferences. That page itself is for administrators only. Automated Presets run for every save, whoever makes it.

= I used version 1. Are my settings kept? =

Yes. On first run, version 2.0 copies your settings, rules and per-user page size into its own storage. The old data is left in place until you delete the plugin.

== Screenshots ==

1. Dashboard: featured image coverage and the posts that are missing one.
2. Bulk Manager: pick a task such as set, replace, remove or random images.
3. Bulk Manager: review every change before it runs.
4. Automated Presets: rules that give posts an image when they are saved.
5. Post lists: the Featured image column to set or change images in place.
6. Columns & Preferences: list columns and the minimum role.

== Changelog ==

= 2.3.0 =
* New name: Quintaphon Featured Image Autopilot. Settings, rules and preferences carry over.

= 2.2.0 =
* New name: Featured Image Manager by Quintaphon. Settings, rules and preferences carry over.
* The admin menu item is now called Featured Images.

= 2.1.0 =
* New name: Thumbsmith. Settings, rules and preferences carry over.
* The admin menu item now sits with the other plugins instead of at the top.
* Removed the notice shown after activation.

= 2.0.1 =
* The plugin is now licensed under the GNU General Public License, version 2 or later, ready for the WordPress.org plugin directory.

= 2.0 =
* Rebuilt from scratch with a new code base, new storage and a new admin design.
* Bulk Manager now works with every public post type that supports featured images, skips posts you are not allowed to edit and reports them.
* Orphan cleanup checks media library records only, so offloaded media is safe.
* Automated Presets keep rules whose term, author or post type was removed and mark them as missing.
* Author rules can target every user who can edit posts, with a search box.
* Sorting by the image column keeps posts without an image, listed last.
* Settings, rules and per-user preferences from version 1 are imported automatically.
