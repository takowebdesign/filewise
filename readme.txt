=== Filewise ===
Contributors: takowebdesign
Tags: media library, folders, media folders, organize, drag and drop
Requires at least: 6.4
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 0.2.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Organize your Media Library into folders with a drag-and-drop folder sidebar.

== Description ==

Filewise adds a folder sidebar to your Media Library so you can find files fast.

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

Filewise Pro adds folders for posts, pages and custom post types, and ZIP download of selected files or whole folders.

== Frequently Asked Questions ==

= Does moving a file into a folder change its URL? =

No. Folders are only for organizing in the admin. Files stay where WordPress put them.

= What happens when I delete a folder? =

Its items move to "No folder" and its subfolders move up one level. Nothing is deleted.

= What happens when I uninstall the plugin? =

By default your folders are kept, in case you reinstall. Tick "Delete all folders and settings when the plugin is deleted" under Settings → Filewise to remove them on uninstall.

= How do updates work? =

Updates come from GitHub releases and install automatically by default. Turn that off under Settings → Filewise. Define `FILEWISE_DISABLE_UPDATES` as `true` in wp-config.php to turn update checks off.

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
