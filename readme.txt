=== Tako Folders ===
Contributors: takowebdesign
Tags: folders, media library, media folders, organize, drag and drop
Requires at least: 6.4
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 0.1.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Organize the Media Library, posts, pages and custom post types into folders with a drag-and-drop folder sidebar.

== Description ==

Tako Folders adds a folder sidebar to the Media Library and to the Posts, Pages and custom post type list screens.

* Create, rename, nest and delete folders.
* Drag files, posts or pages onto a folder to move them. Select several items first to move them together.
* Drag a folder onto another folder to nest it, or onto "All" to move it to the top level.
* Click a folder to see only its items. "No folder" shows everything that is not sorted yet.
* Works in Media Library grid and list mode.
* Folder filter in the media modal (block editor, featured image, ACF/ACPT image fields and so on).
* Files uploaded while a folder is selected go straight into that folder.
* Download selected files or a whole folder (with subfolders) as a ZIP.
* "Move to folder" bulk action for keyboard users and large selections.
* Separate folder trees for media, posts, pages and each custom post type.
* Choose which content types use folders under Settings → Tako Folders.

Folders are stored as private WordPress taxonomies, so nothing is moved on disk and URLs never change. Deleting a folder never deletes its contents.

== Frequently Asked Questions ==

= Does moving a file into a folder change its URL? =

No. Folders are only for organizing in the admin. Files stay where WordPress put them.

= What happens when I delete a folder? =

Its items move to "No folder" and its subfolders move up one level. Nothing is deleted.

= What happens when I uninstall the plugin? =

By default your folders are kept, in case you reinstall. Tick "Delete all folders and settings when the plugin is deleted" under Settings → Tako Folders to remove them on uninstall.

= How do updates work? =

Updates come from GitHub releases and install automatically by default. Turn that off under Settings → Tako Folders. Define `TAKO_FOLDERS_DISABLE_UPDATES` as `true` in wp-config.php to turn update checks off.

== Developer notes ==

Filters:

* `tako_folders_post_types` – post types that get folders.
* `tako_folders_capability` – capability required to manage folders of a post type.
* `tako_folders_update_repo` – GitHub repository (owner/name) used for updates.

Action:

* `tako_folders_items_moved( $ids, $folder_id, $post_type )` – after items are moved.

REST API (namespace `tako-folders/v1`, requires authentication):

* `GET /folders/{post_type}`
* `POST /folders/{post_type}` (name, parent)
* `POST /folders/{post_type}/{id}` (name, parent)
* `DELETE /folders/{post_type}/{id}`
* `POST /folders/{post_type}/assign` (folder, ids)

== Changelog ==

= 0.1.3 =
* Bulk download media as a ZIP: "Download as ZIP" bulk action (list view), "Download" button in grid bulk select, and "Download folder" in the folder sidebar (includes subfolders).

= 0.1.2 =
* "Check for updates" link on the Plugins screen.

= 0.1.1 =
* Only Editors and Administrators can manage folders (filter: tako_folders_capability).
* Updates install automatically (can be turned off under Settings → Tako Folders).
* Updates work from a plain GitHub release; a zip asset is optional.

= 0.1.0 =
* First version.
