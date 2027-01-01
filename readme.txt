=== Tako Filewise – Media Library Folders ===
Contributors: takowebdesign
Tags: media library, folders, media folders, organize, drag and drop
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.3.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Organize your Media Library into folders with a drag-and-drop folder sidebar.

== Description ==

Tako Filewise adds a folder sidebar to your Media Library so you can find files fast.

* Unlimited folders and subfolders.
* Drag files onto a folder to move them. Select several first to move them together.
* Drag a folder onto another folder to nest it, or onto "All media" to move it to the top level.
* Click a folder to see only its files. "No folder" shows everything that is not sorted yet.
* Works in Media Library grid and list view.
* Folder filter in the media window (block editor, featured image, custom fields and so on).
* Files uploaded while a folder is selected go straight into that folder.
* "Move to folder" bulk action for keyboard users and large selections.

Folders are stored as a private WordPress taxonomy, so nothing is moved on disk and file URLs never change. Deleting a folder never deletes its files.

= Filewise Pro =

Tako Filewise is complete and free for organizing your Media Library. The optional [Filewise Pro](https://plugins.takowebdesign.fi/) add-on adds folders for posts, pages and custom post types (including ACPT post types), and ZIP download of selected files or whole folders. Nothing in this plugin is locked or limited.

= Privacy and the optional opt-in =

After activation Tako Filewise asks if you want to share some data to help improve the plugin. This is optional: click "Skip" and Tako Filewise works exactly the same.

If you click "Allow & Continue", the plugin connects to [Freemius](https://freemius.com/) (the service Tako WebDesign uses for plugin analytics and licensing) and sends your name, email address, site URL, WordPress, PHP and plugin versions, site language and the list of active plugins and themes. You can opt out later from the plugin's "Opt Out" link on the Plugins screen. See the [Freemius privacy policy](https://freemius.com/privacy/) and [terms](https://freemius.com/terms/).

Nothing is sent before you choose. Your media files and folder names are never sent.

== Installation ==

1. Install Tako Filewise from Plugins → Add New, or upload the `tako-filewise` folder to `/wp-content/plugins/`.
2. Activate it. Choose "Allow & Continue" or "Skip" on the welcome screen.
3. Open Media → Library. The folder sidebar is on the left. Click "New folder" to start.

Settings are under Settings → Tako Filewise.

== Screenshots ==

1. The folder sidebar in the Media Library grid view, with nested folders.
2. List view inside a folder. Select files and drag them onto another folder.
3. Folder filter in the media window of the block editor.
4. Settings → Tako Filewise.

== Frequently Asked Questions ==

= Does moving a file into a folder change its URL? =

No. Folders are only for organizing in the admin. Files stay where WordPress put them.

= What happens when I delete a folder? =

Its items move to "No folder" and its subfolders move up one level. Nothing is deleted.

= What happens when I uninstall the plugin? =

By default your folders are kept, in case you reinstall. Tick "Delete all folders and settings when the plugin is deleted" under Settings → Tako Filewise to remove them on uninstall.

= Who can manage folders? =

Editors and Administrators (the `edit_others_posts` capability). Developers can change this with the `filewise_capability` filter.

= Does it work with page builders and the block editor? =

Yes. Anything that uses the WordPress media window gets the folder filter.

= How do updates work? =

Updates come from GitHub releases and install automatically by default. Turn that off under Settings → Tako Filewise. Define `FILEWISE_DISABLE_UPDATES` as `true` in wp-config.php to turn update checks off.

== Upgrade Notice ==

= 0.3.0 =
Adds an optional, skippable data-sharing opt-in. Tested with WordPress 7.2.

== Developer notes ==

Filters:

* `filewise_available_post_types` – content types that can get folders (used by Filewise Pro).
* `filewise_post_types` – post types that get folders.
* `filewise_capability` – capability required to manage folders of a post type.
* `filewise_update_repo` – GitHub repository (owner/name) used for updates.

Action:

* `filewise_items_moved( $ids, $folder_id, $post_type )` – after items are moved.

JavaScript filter (wp.hooks):

* `filewise.folderActions` – add buttons to folder rows.

REST API (namespace `filewise/v1`, requires authentication):

* `GET /folders/{post_type}`
* `POST /folders/{post_type}` (name, parent)
* `POST /folders/{post_type}/{id}` (name, parent)
* `DELETE /folders/{post_type}/{id}`
* `POST /folders/{post_type}/assign` (folder, ids)

== Changelog ==

= 0.3.1 =
* The plugin is now called Tako Filewise. Folders, settings and hooks are unchanged.
* Safe to install next to an older Filewise copy: only one of them runs.

= 0.3.0 =
* Optional, skippable opt-in to share usage data (via Freemius). Nothing is sent unless you allow it.
* "Get Pro" link on the Plugins screen and a link to Filewise Pro on the settings page.
* Uninstall clean-up now runs through the uninstall hook.
* Tested with WordPress 7.2.

= 0.2.1 =
* New Filewise icon on the Updates screen and the settings page.

= 0.2.0 =
* Renamed from Tako Folders to Filewise. Existing folders and settings are taken over automatically.
* Folders for posts, pages and custom post types, and ZIP download, moved to Filewise Pro.

= 0.1.3 =
* Bulk download media as a ZIP: "Download as ZIP" bulk action (list view), "Download" button in grid bulk select, and "Download folder" in the folder sidebar (includes subfolders).

= 0.1.2 =
* "Check for updates" link on the Plugins screen.

= 0.1.1 =
* Only Editors and Administrators can manage folders (filter: filewise_capability).
* Updates install automatically (can be turned off under Settings → Filewise).
* Updates work from a plain GitHub release; a zip asset is optional.

= 0.1.0 =
* First version.
