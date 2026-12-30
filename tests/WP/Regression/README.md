# Regression tests

These tests describe what the plugin does, seen from the outside: what it stores, what a copy contains, which functions and hooks other code can use. They do not name the classes and methods of the plugin. A change that only moves code leaves them untouched. A test that fails after such a change points at behaviour that changed.

## How a test works

Every test is one request to a site that was prepared earlier.

1. Before the test, the main process stores the state of the site: the settings of the plugin, the rights of the roles, and the role of the user who makes the request. `Site_State` does this without calling the plugin.
2. The test runs in a process of its own. WordPress and the plugin start from zero in that process, as a wp-admin page, a page of the site, a request to the REST API, or a request of the scheduler. `Test_Request` describes the request.
3. After the test, the main process puts the site back, also when the test failed.

A test class says what it needs by overriding the methods of `Separate_Request_TestCase`, such as `get_stored_settings()` and `get_user_role()`. Nothing that one test stores is visible to the next test.

What is put back after a test: every setting that was changed for the test, with the rule by which WordPress loads it, every changed setting of the network, the roles with their rights, and the roles of the user. `Site_State` finds the settings of the plugin in the table of WordPress by the start of their name. So a setting is also removed before a test, and seen by a test, when its name is not known here and when WordPress does not load it at every start. Posts, users and comments are not prepared this way. The test tools of WordPress delete all posts whenever a process starts, so a test creates them itself, inside the test.

`Plugin_Entry_Points` is the one place that reaches the plugin. It uses the hooks of WordPress and the functions that the plugin documents for other code. When the way to call the plugin changes, change it there. The checks in the tests stay as they are.

## What the tests cover

| Tests | What they describe |
| --- | --- |
| `Start_Up/` | What the plugin sets up when WordPress starts: the functions other code can call, the hooks and priorities at which the plugin takes part, the post status, the settings, the REST routes, the abilities, the settings page and the bulk actions. |
| `Upgrade_Test` | What the first wp-admin page stores after an install or an update. |
| `Activation_Test` | What the plugin stores when it is activated in a request that is not a wp-admin page, and that the user of that request can copy posts right away. |
| `Saved_Roles_Test` | Which roles can copy posts after the Permissions tab is saved. |
| `Copy_Settings_Function_Test`, `Copy_Settings_Bulk_Test`, `Copy_Settings_Route_Test` | What a copy contains for each setting of the "What to copy" tab. |
| `Copy_Details_Function_Test`, `Copy_Details_Bulk_Test`, `Copy_Details_Route_Test` | The author and the status of a copy for users with different rights, copied comments, attachments and children, values inside custom fields, the order of terms, and what other code is told, can refuse, can change and can leave out during a copy. |
| `Bulk_Clone_Test` | Which of the ticked posts the bulk action "Clone" copies, and which it passes over. Also that products get no bulk actions on a site where WooCommerce is active. |
| `Rewrite_Start_Bulk_Test`, `Rewrite_Start_Route_Test`, `Scheduled_Republish_Test` | What a Rewrite & Republish stores when it starts, which ticked posts the bulk action passes over, that a rewrite needs no right to create posts of the post type, that the link "Rewrite & Republish" is refused for a post type that is not enabled, that a rewrite starts for a post whose mark names no rewrite copy of that post, that a password stays on the original, who the author of the rewrite copy is for users with different rights, what other code is told and can leave out when a rewrite starts, what the original has after the republish of something that was left out, and what happens when a rewrite is scheduled and when its moment arrives, with the texts of the earlier versions of the post. Also that WordPress announces only the original at that moment and never the rewrite copy, a timer that runs too early or for a draft, other code that publishes the scheduled rewrite copy without the timer, and a rewrite copy that cannot be deleted. |
| `Republish_Test` | What happens when a rewrite copy is published outside the REST API: by other code, in the classic editor, with "Quick Edit", with "Bulk edit" and by an ability. Also the second request of the block editor on a site with boxes below the editor, a new rewrite after a republished copy stayed behind, a rewrite copy without a custom field and without tags, an original that WordPress does not store, also at the moment of a scheduled republish, and a user who may not edit the original. |
| `Rest_Api_Test` | What happens when the block editor publishes, schedules or saves a rewrite copy, also for a page, a private copy, an original in the trash and a user who may not edit the original. Also the same request from a program, the parameter that asks to delete the copy, other code that publishes a copy inside another REST request, an original that WordPress does not store, and the request that removes the link from a copy to its original. |
| `Copy_Info_Test` | What the plugin tells other software about a post: whether it is a copy, of which post, whether it has a rewrite copy, and whether the user can start a rewrite of it. Every case runs for the REST route, for the ability over its REST address and for the ability run from PHP: users with different rights, requests that are refused, and a site that never had the plugin. |
| `Copy_Request_Test` | The copy that other software asks for: what the plugin answers and stores for a request with nothing more, with `draft` and with choices for this one copy, which requests it refuses with which status and code, a role that other code gave the right to change the settings, a child page that the user may not edit, and a site that never had the plugin. Every case runs for the REST route, for the ability over its REST address and for the ability run from PHP. Also the choices that only the REST route takes, and the text "false" and an object as input of the ability. |
| `Rewrite_Request_Test` | The rewrite that other software asks for: what the plugin answers, which requests it refuses with which status and code, what the refusal says about a rewrite copy that exists already, a rewrite copy that WordPress does not store, a new rewrite after a republished copy stayed behind, a new rewrite of a post whose mark names no post, an unrelated post or a rewrite copy of another post, and a site that never had the plugin. Every case runs for the REST route, for the ability over its REST address and for the ability run from PHP. Also an object as input of the ability. |
| `Rewrite_Clean_Up_Test` | When a rewrite copy is deleted, goes to the trash or is a draft again, and when its original is free to be rewritten again. Also when the list of posts shows the link "Rewrite & Republish" and the classic editor the notice about a rewrite copy. |
| `Original_Reference_Test` | The box "Duplicate Post" of the classic editor, and its tick box that removes the link to the original: for which settings, which kind of save and which user. |
| `Theme_Functions_Test` | The functions for theme authors, called from a page of the site. |
| `Plugins_Screen_Test` | The links on the Plugins screen, and for whom and where the welcome notice is shown. |
| `Jetpack_Fields_Test`, `Jetpack_Markdown_Test`, `WPML_Function_Test`, `WPML_Bulk_Test` | How the plugin works together with Jetpack and WPML. Stand-ins from `tests/WP/Doubles/` take the place of those plugins. They are loaded before the plugins of the site finish loading. |
| `Elementor_Fields_Test` | Which custom fields of Elementor a copy and a rewrite copy get, which ones the original loses after a republish, and which styles of the original Elementor is asked to clear, for requests in wp-admin, to the REST API and of the scheduler. Also that all fields are copied on a site without Elementor. The tests only say that Elementor is active and store its fields by hand. |
| `Elementor_Editor_Test` | What the plugin tells the Elementor editor about each page that it opens: whether the page is a rewrite copy, where the user goes after the republish, the text of the button that republishes, the warning about a rewrite copy, and the warning about an original that was edited in the meantime. Also that nothing is added for a page that does not exist and on a site without Elementor. |

### The start-up tests

Each test class in `Start_Up/` is one situation: a kind of request, a user and stored settings. `Start_Up_TestCase` states, as PHP arrays, what the plugin is expected to set up on a wp-admin page of a logged-in administrator, after WordPress built the admin menu and ran `admin_init`. A child class overrides the methods for what differs in its situation.

What the plugin attaches to hooks is stated in two arrays. The first holds the functions with a name of their own, each with its hook and its priority, because other code can detach them by that name. The second holds only the hooks and priorities at which the plugin attaches other code, such as a method of a class. The order of functions with the same priority is not checked.

The second array has two limits. A hook and priority is listed once, however many parts of the plugin use it, so a part that disappears from a shared hook goes unnoticed here. The tests of the behaviour notice it. Code counts as code of the plugin when it is defined in a file of the plugin outside `vendor/`. Code that a library in `vendor/` attaches for the plugin is not listed.

What the plugin registers with WordPress is stated in one array per kind: the post statuses, the settings, the REST routes, the abilities, the admin pages and the bulk actions. An admin page is stated by its menu, its name in the address and the right it asks for. Every menu entry that a plugin added counts: Duplicate Post is the only plugin on the test site that adds pages.

When the plugin changes on purpose, change the arrays. The failure message of the test shows what differs.

### Three ways to make a copy

A test makes a copy with `copy_post()` of `Plugin_Entry_Points`. By default that is the documented function `duplicate_post_create_duplicate()`. A test class whose `get_way_to_copy()` answers "the bulk action" makes the copy the way a user does who ticks the post in the list and chooses "Clone". A test class whose `get_way_to_copy()` answers "the REST route" makes the copy the way other software does, with a request to `POST duplicate-post/v1/clone/<id>`. Such a class is a request to the REST API, not a wp-admin page.

The tests of a copy are written once, in the base classes `Copy_Settings_TestCase`, `Copy_Details_TestCase` and `WPML_TestCase`. Each has a test class per way to copy: the one with `Bulk` in its name uses the bulk action, the one with `Route` in its name the REST route, the one with `Function` in its name the documented function. So the ways into a copy are held to the same checks. `WPML_TestCase` has no class for the REST route: a copy made outside wp-admin gets no translations.

Where the result of a copy depends on the way, a test states it for "the documented function" and for "the bulk action". A copy through the REST route follows the rules of the bulk action, so `get_way_with_the_same_results()` gives it the results of the bulk action.

Three kinds of copy can only be made with the documented function:

- A copy for which other code gives a status or a parent. The bulk action and the REST route take neither.
- A copy that the bulk action passes over or is not offered for: a post that carries the mark of a rewrite copy, a post type that is not enabled, an attachment, and a user who may not copy.
- A copy of which the test checks what the documented function hands back or how it stops the request.

The tests of these copies are in `Copy_Details_Function_Test` itself, so they run once. A request to the REST API does not load the documented function. In `WPML_TestCase` such a test calls `copy_post_with_documented_function()`.

### Two ways to start a rewrite

The tests about what a started rewrite stores are written once, in the base class `Rewrite_Start_TestCase`. `Rewrite_Start_Bulk_Test` runs them with the bulk action "Rewrite & Republish" on a wp-admin page, and `Rewrite_Start_Route_Test` with a request to `POST duplicate-post/v1/rewrite/<id>`. Each of the two classes says in `ask_to_start_rewrite()` how it asks for the rewrite and what the answer looks like. The tests about what the bulk action and the link in wp-admin answer are in `Rewrite_Start_Bulk_Test` itself, so they run once.

## What the tests do not cover

Not tested here, and checked by browser tests that live outside this repository:

- What the user sees: labels, the layout of the settings page, the bulk actions in the dropdown, the ticked roles, and how the welcome notice looks.
- Requests that end in a redirect: the links "New Draft", "Clone" and "Rewrite & Republish" in wp-admin. For a republish from the classic editor, `Republish_Test` checks the address of the redirect and what is stored, and not the redirect itself.

Tested only by the older tests in `tests/WP/`. Those tests create the objects of the plugin themselves and call them directly, and not through a normal start of the plugin, so they change when the classes change:

- Cases of a copy and of a republish that the tests here do not repeat, such as the single steps of a republish called with their own arguments.

The older tests also create the objects that answer the REST route and the save of a post. What those objects do is tested here as well, through a normal start: see `Rest_Api_Test` and `Original_Reference_Test`.

Not tested anywhere in `tests/WP/`:

- Sending the settings form. The tests store the settings directly and then start a fresh request.
- The WP-CLI commands. WP-CLI is not loaded in these tests. The unit tests check the commands with stand-ins for the classes of WP-CLI.
- The welcome notice on a site that is part of a network. The tests only check the cases in which no notice is shown.
- The real Jetpack, WPML and Elementor. The stand-ins only do what the plugin asks of them.
- The scripts for the block editor, the classic editor and Elementor, and most of the notices and links that the plugin prints on the screens of wp-admin.
- The check for changes between a rewrite copy and its original.

## How to run

Run `composer test-wp-env` for a single site, and `composer test-wp-env -- --multisite` for a site that is part of a network. A test in its own process takes about a third of a second.

All tests carry `@coversNothing`: they describe behaviour and are not counted as coverage of a class.
