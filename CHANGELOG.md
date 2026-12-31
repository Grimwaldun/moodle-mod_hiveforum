# Changelog

All notable changes to Hiveforum are documented in this file.
The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project
adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.3.8] - 2026-12-31

Moodle version: `2026123102`. No database changes.

### Security

- A message with an unknown format is refused. It could break the discussion list, the thread, notifications and the digest.
- A message with more than 50 nested quotes, lists or tags is refused, as is a message that cannot be displayed.
  A message of this kind published earlier is replaced by "[Unreadable message]".
- The limit of 20 mentions applies to the whole post, edits included.
- Separate groups: in "All participants" discussions, mention suggestions are limited to your groups, the staff
  and the people who already wrote in the discussion.
- Deleting a post no longer resets the limit of posts per minute.
- Privacy: deleting the data of a user also removes their name from the mentions written by others.
- The name of the author is escaped in HTML e-mails.

### Fixed

- Mobile: the "New discussion" button is no longer cut off, and the notification panel stays on screen.
- A new discussion keeps its title, type, group and tags when the form is closed.
- An expected refusal (such as the limit of posts per minute) is shown below the editor, no longer in a technical
  error dialogue.
- Going back to the discussion list restores the loaded pages and the scroll position.
- Dark mode: code blocks are dark.
- Keyboard: the focus is no longer lost after replying, editing, deleting, renaming, loading more discussions,
  adding or removing tags, or closing the notification panel.
- Higher contrast for the post tools, tag counters and field borders.
- Accessibility: link to skip to the discussions, a heading for each message, larger author and date links,
  the title error is linked to its field.
- Deleting a message without replies no longer mentions replies.

### Changed

- "Accept answer", "Pin" and "Resolve" are no longer announced as pressed buttons: their label already gives the state.
- The "Followed" badge is hidden when you are subscribed to the whole forum.
- Replies deeper than the third level are no longer indented further.
- The sort menu has an arrow, the discussion title is larger and the search placeholder is shorter.

## [0.3.7] - 2026-12-31

Moodle version: `2026123101`. No change of the database structure; the upgrade recomputes the last active week of the streaks.

### Added

- **Limits against spam**, in the site settings of the plugin. Moderators are not limited, and 0 removes a limit.
  - `mod_hiveforum/maxpostsperminute`: posts per minute and per user, all Hiveforum activities included (default 5).
  - `mod_hiveforum/maxmessagelength`: characters per message, formatting included (default 20,000).
    A longer message published earlier can still be edited, as long as it does not grow.

### Fixed

- Thread page: a reply you had just sent could disappear from the screen after a click on "new replies".
- Discussion list: "Load more" no longer mixes the results of two filters, searches or sorts.
- Notifications: images are displayed, `&` is correct in subjects, and the text is in the language of the recipient.
- "Mark all as read" no longer fails for students of forums with separate groups.
- Group names containing `&` are displayed correctly.
- Subscription management page: the subscription mode is shown in bold, no longer with visible `<strong>` tags.
- Leaving a post being edited (Escape, "Cancel", replying to or editing another post) asks for a confirmation when changes are not saved.
- "Full editor" keeps what was already typed: title, type, group, tags and message.
- Mentions:
  - the full editor shows names, no longer raw codes;
  - two people with the same name can be mentioned in the same message (the second one is shown as "Name (2)" while writing);
  - in a code block, a mention is displayed as a name, no longer as raw HTML;
  - after restoring a course on another site, they point to the restored users. Those of users who are not restored become plain text.
- Streaks: weeks start on Monday, in the timezone of the site, no longer on Thursday.
- The page header and footer styles of some themes (Pimenko) no longer apply to the forum blocks. This 0.3.1 fix was missing from later versions.

### Changed

- "Mark all as read" and the sorts by popularity, replies and reactions are much faster on large forums.
- Open threads check for new replies with a very small request (new web service `mod_hiveforum_count_new_posts`) instead of reloading every message.
- Daily digest: subscriptions are loaded at once and each excerpt is prepared once for all the recipients.
- Long threads: an action only renders the posts concerned, and all the dates share one timer.
- Accessibility: heading levels, keyboard navigation of the discussion type, valid attributes on the message field, and "Cancel" focused first in deletion dialogs.
- CI: the shared workflows are pinned to a commit.

## [0.3.6] - 2026-12-31

Moodle version: `2026123100`. No database changes.

### Added

- `LICENSE` file (GNU GPL v3).

### Changed

- The course index, subscription management page, engagement report header and e-mails are rendered with Mustache templates and the Output API.
- The unread badge, mention links and removed content placeholder also use templates: the PHP code no longer builds HTML.
- The "select all" script of the subscription management page is now an AMD module (`mod_hiveforum/subscribers`).

### Fixed

- Users in several groups: the engagement report of a group no longer counts their posts and reactions from other groups.
- Subscription management page: the number of followed discussions is limited to the selected group.
- The course index only counts the discussions the user can see.
- Privacy export now includes the subscription times, the last active week of the streak, and the last modification of discussions.
- Missing language string for the `mod/hiveforum:managesubscriptions` capability.
- Missing Moodle boilerplate headers and copyright tags.

### Removed

- Unused files that were still shipped: the `reactions` AMD module, `locallib.php`, and the `edit_form` and `reply_form` templates.

## [0.3.5] - 2026-12-27

Moodle version: `2026122700`. No database changes. Security release: upgrading is recommended.

### Security

- Data sent to the React pages is fully escaped. A message containing a numeric HTML entity could overwrite other data and run a script, or leave the page empty.
- Files attached to messages are always downloaded, never displayed on the site's domain, like in the standard forum.
- Files attached to a discussion follow its group: with separate groups, other groups can no longer open them.
- Authors can no longer delete a message (or discussion) once somebody else has replied. Moderators still can.
- Restoring a course without its groups no longer shows group discussions to all participants.
- Students can no longer accept their own reply as the answer to their question. They can still mark it as resolved.
- A mention only links to a profile when the name is really the name of that user.
- Unsent drafts are kept per user, so they are not shown to the next user of a shared computer. Drafts saved by earlier versions are discarded.

## [0.3.4] - 2026-12-24

Moodle version: `2026122400`. No database changes.

### Added

- **Editing time limit**: authors can edit or delete their own posts, and rename their discussions,
  only during a set time after publishing.
  - New site setting `mod_hiveforum/maxeditingtime` (default 30 minutes), like the standard forum.
  - An accepted answer can no longer be changed by its author, whatever the time.
  - Moderators are not limited.
  - The Edit and Delete buttons disappear when the time is up. The server refuses late changes with a clear message (`editingtimeexpired`, `postlockedaccepted`).
  - Post web service data includes the new `editableuntil` field.

### Changed

- @mentions show as "@Name" in the editor instead of the raw `@[Name](user:id)` token. The token is still what is stored and sent. Editing the name turns the mention back into plain text.

### Fixed

- Discussion excerpts (list, accepted answer banner, digest) replace code blocks with "…" instead of flattening the code onto one line. Excerpts are formatted in the forum's context.
- The daily digest is written in each recipient's language instead of the language of the cron.
- The daily digest no longer loses posts when the task fails half-way. The end of the period is saved only once the digests are sent, and one failing recipient no longer blocks the others.

### Removed

- Unused files left over from 0.1.0: `amd/` (reactions module), `locallib.php`, and the `edit_form` and `reply_form` templates.

## [0.3.3] - 2026-12-22

Moodle version: `2026122201`.

### Added

- GitHub Actions workflow: tests and code style on development branches, and a weekly security scan.

### Security

- Discussion and forum names are escaped in the views without JavaScript (`noscript_forum` and `noscript_thread` templates).

### Fixed

- Stylesheet warnings: fluid sizes use media queries instead of `clamp()` / `min()`. The remaining `!important` rules are documented.

## [0.3.2] - 2026-12-14

Moodle version: `2026121401`.

### Fixed

- Moodle code checker warnings (docblocks, line lengths) in events, web services, backup and the business logic classes.

## [0.3.1] - 2026-12-14

Moodle version: `2026121400`.

### Added

- English README, Ko-fi support section, and issue templates (bug report, feature request).
- Author in the header of every file, and a `.gitignore`.

## [0.3.0] - 2026-10-28

Moodle version: `2026102800`. Requires Moodle 5.3. Upgrade from 0.2.0 is supported.

### Added

- **Separate and visible groups** (`FEATURE_GROUPS`).
  - Active group selector on the list, the report and the subscriptions page.
  - The target group is chosen when starting a discussion, and the discussion then shows a group badge.
  - "All participants" is reserved for users with `moodle/site:accessallgroups`.
  - In separate groups mode, users only see their own group and discussions addressed to everyone.
  - In visible groups mode, everyone can read everything but only reply in their own group.
  - Group rules apply to the list, counters, search, statistics, tags, thread, web services, notifications, mentions and digests.
- **Subscriptions** modelled on `mod_forum`.
  - Optional, auto, forced and disabled modes, with a site-wide default set by the administrator.
  - Users can subscribe to the whole forum and still follow or ignore an individual discussion.
- **"Notifications" menu** on the list: subscribe to the forum, then choose one notification per post or one daily digest.
- **Daily digest**: scheduled task `send_digests` (5 pm), message provider `digest`.
- **"Subscriptions" page** (`subscribers.php`) for teachers and managers.
  - It shows each participant's subscription status, digest preference and number of followed discussions.
  - Bulk actions: subscribe or unsubscribe the selected users, or everyone.
  - New capability `mod/hiveforum:managesubscriptions`.
- **Turning notifications off**.
  - Site-wide: setting `mod_hiveforum/enablenotifications`.
  - Per activity: "Send notifications" setting.
- **`@user` mentions**.
  - Autocomplete in the editor, usable with the keyboard or the mouse, limited to people who can see the discussion.
  - Each mention is rendered as a link to the user's profile.
  - The mentioned person gets a single notification, even when subscriptions are disabled.
- **Completion rules**: discussions started, replies, posts and accepted answers, each with a minimum count.
- **Engagement report** (`report.php`, capability `mod/hiveforum:viewreports`).
  - Filter by period (7, 30 or 90 days, or all time) and by group.
  - Key figures and a chart of posts per week.
  - Per-participant table, sortable and downloadable (CSV, Excel, ODS…).
- **"Unanswered" filter**, and **sort orders** "Most reactions", "Most 👍" and "Most replies".
- **"Students can start" setting**: discussions and questions, discussions only, questions only, or nothing. Teachers always keep full rights.
- "Engagement report" and "Subscriptions" links in the activity navigation.
- Web services `mod_hiveforum_search_users` and `mod_hiveforum_set_preferences`.
- New tables:
  - `hiveforum_forum_subs` (forum subscriptions);
  - `hiveforum_digests` (digest preference);
  - `hiveforum_mentions` (mentions already notified).
- PHPUnit tests: group isolation, subscriptions, mentions, digests, completion, report, posting restrictions, sort orders and filters.

### Changed

- Following a discussion now depends on the forum's subscription mode. Following can be forced, and a chip says so.
- New discussion and reply notifications go to forum subscribers as well as discussion followers. Authors, mentioned users and digest subscribers are skipped to avoid duplicates.
- Read and reply rights are checked against the discussion's group in `discuss.php`, `post.php` and in every web service that acts on a discussion.
- Backup and restore:
  - new activity fields;
  - the discussion's group, mapped to the new group on restore;
  - forum subscriptions, digest preferences and mentions.
- Privacy API: export (under a "Preferences" subcontext) and deletion of the new data.
- Deleting or resetting the activity also removes the new data.

## [0.2.0] - 2026-10-23

Moodle version: `2026102300`. Full rewrite for Moodle 5.3. Upgrade from 0.1.0 is supported, with data migration.

### Added

- **React + TypeScript interface** built on the Moodle 5.3 ESM stack (`js/esm`, `core/react_autoinit`, `@moodlehq/design-system`).
  - Compiled modules are shipped, with `.dev.js` builds for developer mode.
- **New design**: "honey" accent colour, cards, avatars, badges, Moodle dark mode support, responsive layout.
  - A server-side `<noscript>` rendering is provided when JavaScript is disabled.
- **Discussion list**.
  - Filters (all, unread, followed, open questions, mine) with counters.
  - Instant search in titles and content.
  - Clickable popular tags.
  - Sort orders (activity, newest, most active).
  - "Show more" and "Mark all as read".
  - URL kept in sync, so the state survives reloading, the back button and shared links.
- **New discussion** in an inline panel.
  - Discussion or Question type, title and tags.
  - Markdown editor with automatic draft saving.
  - Link to the full editor (TinyMCE and files).
- **Discussion thread**.
  - Collapsible nested replies.
  - Inline reply under any post.
  - Inline editing and deletion with confirmation.
  - Permalinks (`#p123`).
- **Questions**: accept an answer (only one at a time), shortcut to the accepted answer, mark as resolved or reopen.
- **Live updates**: new replies are checked every 30 seconds while the tab is visible, with an "N new replies" banner.
- **Discussion following**: Moodle notifications (popup, email, mobile app) sent by an ad hoc task.
- **Moderation**: pin a discussion, edit or delete any post, rename and retag a discussion.
- "Teacher" badge and 🔥 streak of consecutive weeks with contributions.
- **11 AJAX web services** (`core_external`).
- Events, Privacy API, and backup and restore with user data.
- PHPUnit tests: API, web services, Privacy, backup and restore.
- **Accessibility**: keyboard navigation, `aria-pressed` and `aria-live`, visible focus, `prefers-reduced-motion`.

### Changed

- Moodle 5.1+ `public/` directory layout. Requires Moodle 5.3.
- All business logic lives in `classes/local` (`forum`, `api`, `exporter`), which replaces `locallib.php`.
- All permission checks live in a single class.
- Optimised queries: no more N+1 queries.

### Removed

- The 0.1.0 AMD modules, replaced by the React components.

## [0.1.0] - 2026-07-29

Moodle version: `2026072900`. Initial alpha release, for Moodle 4.0 and later.

### Added

- "Hiveforum" activity: discussions, replies, tags and unread tracking.
- Reactions through an AJAX web service.
- Weekly contribution streaks.
- English and French language strings.

[0.3.4]: #034---2026-12-24
[0.3.3]: #033---2026-12-22
[0.3.2]: #032---2026-12-14
[0.3.1]: #031---2026-12-14
[0.3.0]: #030---2026-10-28
[0.2.0]: #020---2026-10-23
[0.1.0]: #010---2026-07-29
