# NTA platform installation and configuration

This release keeps presentation in the New Tribes Assembly theme and installs four separate plugins: **NTA Streams & Events**, **NTA Membership**, **NTA Feedback**, and **NTA Learning**. Learning is native; no Tutor LMS or paid LMS is installed. Existing stream post IDs, titles, thumbnails, Carbon Fields metadata, API key, channel and meeting settings are retained. Carbon Fields remains the site's existing field-library dependency, currently bootstrapped by the theme; these plugin packages contain the field definitions, not a second copy of the library.

## Deploying from the theme repository

The theme and all four plugin packages are versioned in this one repository. Cloudways pulls it into the theme directory. For production, run the installer once in **linked mode**, from the WordPress root:

```sh
wp eval-file wp-content/themes/new-tribes-assembly/deployment/install-platform.php link
wp rewrite flush
# When Breeze is active:
wp breeze purge --cache=all
wp eval-file wp-content/themes/new-tribes-assembly/deployment/check-platform.php
```

Linked mode connects `wp-content/plugins/nta-streams`, `nta-membership`, `nta-feedback` and `nta-learning` to their `deployment/plugins/` directories in the theme checkout. It also links the cache-guard MU plugin to its versioned file. Subsequent successful deployments to the **same theme directory** update both theme and plugin code together; there is no stale second copy to synchronise. A GitHub push alone still requires the configured Cloudways Git deployment/pull to occur. This installer does not create a GitHub webhook or change Cloudways deployment settings.

Existing installed directories/files are preserved under `wp-content/upgrade/nta-platform-TIMESTAMP-RANDOM/` before linking. The installer rejects an existing symlink to a different source. Re-running linked mode is safe; running without `link` after linking keeps the correct links rather than copying a file onto itself. PHP/server permissions must allow the initial link setup. WordPress must retain symlink support, and the theme checkout path must remain available; do not delete/rename this checkout or switch to an unrelated theme repository while these plugins are linked. Deployment tools must preserve the `wp-content/plugins` links. Run `wp eval-file tests/platform-links.php` locally to verify link installation, backup preservation, repeated runs and immediate propagation of package edits.

Without the `link` argument, the installer retains its original copy mode for hosts without symlink support. Copy mode requires running the installer again after each plugin update or adding it to the hosting deployment hook.

When Breeze is active, the installer merges dynamic page/API exclusions and excludes the stream, chat and platform scripts from optimisation/delay, preserving unrelated settings and regenerating its cache configuration. Purge Breeze/Varnish after deployment. Upstream CDN rules still require the same dynamic-route exclusions.

The installer activates the plugins, creates missing Streams, Sign in, My account, Learning, Support, responder Sign in and Contact pages, installs the cache guard, and retires the obsolete Streams-to-Meetings redirect. Existing content, accounts, settings and credentials are preserved. It never refreshes or resets the database. Future releases that introduce new page provisioning or migrations may still require their documented installer step; linking updates code, not arbitrary database changes.

Before deployment, back up the database, installed plugin directories and MU plugins. Roll back the theme and plugin packages together. Do not reactivate the old redirect while expecting `/streams/` to remain accessible. Clear cached 301 redirects and purge the old Streams/Meetings responses after deployment.

## Credentials (server configuration only)

Add real values in `wp-config.php` before its stop-editing line. Do not commit them or paste them into chat:

```php
define('NTA_GOOGLE_CLIENT_ID', 'YOUR_WEB_APPLICATION_CLIENT_ID');
define('NTA_GOOGLE_CLIENT_SECRET', 'YOUR_CLIENT_SECRET');
define('NTA_TWILIO_SID', 'YOUR_ACCOUNT_SID');
define('NTA_TWILIO_TOKEN', 'YOUR_AUTH_TOKEN');
define('NTA_TWILIO_VERIFY_SERVICE', 'YOUR_VERIFY_SERVICE_SID');
```

### Google

Create an OAuth **Web application** client, configure the consent screen and authorized domain, and add this exact production redirect URI:

`https://www.newtribesassembly.org/wp-admin/admin-post.php?action=nta_google_callback`

For a separate local client, add:

`https://ewtribes-wordpress.test/wp-admin/admin-post.php?action=nta_google_callback`

The actual callback follows the site's configured admin URL. A non-www or proxy configuration must match that exact generated URL. Use only `openid email profile`; the YouTube Data API key is a different credential. Publish the consent configuration or add test users while testing. The integration uses a browser-bound, single-use state, PKCE and server-side authorization-code exchange; Google profile data is fetched directly with that exchange's access token. No refresh/access token is saved.

An existing account is not silently merged by matching email. Sign in to the original account, then connect Google from My account. Existing WordPress users without a linked phone can use the standard WordPress login/reset flow first. Google-created accounts can verify a WhatsApp number and set a phone-login password from My account.

### Twilio Verify

Create a Twilio Verify service, enable SMS delivery for the countries you serve, fund the account as required, and configure Verify fraud/rate controls. Save its Service SID and account credentials above. Trial accounts may limit recipients. Signup sends an SMS code, verifies ownership, creates a subscriber account and signs the user in. Phone recovery requires a fresh code and invalidates previous sessions. Google members can verify/link a number. A phone-only account has no invented email address; add Google to obtain a verified email for email feedback.

Without these credentials, new phone signup/recovery and Google signup remain visibly unavailable. Existing verified phone members can still sign in. The church's WhatsApp chat link itself needs no WhatsApp API credentials. SMS verification is separate from WhatsApp message sending.

## Header navigation

The header renders the menu chosen under **Header Settings → Header menu**, falling back to WordPress's Primary location. Manage its actual entries under **Appearance → Menus**. Streams, Learning and Sign in are real page-linked menu items, not injected HTML. Rename, reorder, nest or remove them using the normal menu editor.

Expand a menu item to see **Member navigation**: visibility (everyone, signed-out visitors or signed-in members), optional signed-in label, and optional signed-in destination page. The normal Navigation Label/destination are used for guests. The initial Sign in entry is linked to the Sign in page, with My account and the My account page configured for signed-in members. These values are editable; membership code only applies the saved rules.

The installer migrates the previously injected links once into the selected menu. It records completion and never restores removed items on subsequent installs. If no header/Primary menu exists, it reports the required backend setup instead of fabricating links. The header action is separately managed under Header Settings → Header action style. Choose Member account icon, Text button, or Hidden. For the account icon, select the real Sign-in destination and Signed-in account destination pages and edit their accessible labels. It remains visible beside the mobile menu button. Text button mode uses the existing button label/URL fields. The installer configures the account icon once; subsequent runs preserve administrator edits.

## Separate admin and member sign-in

Members sign in at `/sign-in/` and use `/account/`. Subscribers cannot enter the WordPress dashboard and do not see the WordPress toolbar. Staff (users with `manage_options` or `edit_posts`) use `/wp-login.php` and `/wp-admin/`. Member phone/Google authentication cannot log in a staff account, and member recovery cannot reset a staff password. An admin session is ignored on public pages: the frontend shows Sign in until a separate member signs in, then My account. No Dashboard link or WordPress toolbar is rendered in the public member experience.

WordPress login rejects member password authentication with a link to the public sign-in form. Standard staff login, logout and password recovery remain available. Frontend admin-post handlers and AJAX are exempt from the member dashboard redirect so signup, Google callbacks and feedback-related actions keep working. A separate signed, HttpOnly, SameSite member cookie (with a distinct hash and the WordPress logged-in prefix recognized by Breeze/Varnish) provides independent admin/member sessions in the same browser. WordPress session tokens still validate member cookies and revoke them on password recovery. Member login/logout does not replace or clear staff cookies, and WordPress admin logout does not clear the member cookie. Public member requests (including NTA REST routes and membership handlers) resolve only the member cookie; admin pages and WordPress core REST routes retain normal staff authentication. The underlying WordPress user store remains shared so feedback and learning use the same member ID. Existing member sessions from the earlier shared-cookie implementation must sign in once again.

## Feedback delivery

Open **Settings → Feedback settings**. Enter the actual church WhatsApp number in full international format without Nigeria's leading local zero, and the church feedback inbox. No sample number is activated automatically.

Configure authenticated outgoing mail for the church domain at the hosting/mail layer (SMTP or an equivalent mail service), with the appropriate domain records. The plugin uses WordPress's configured sender, never impersonates the visitor's email, and sets their verified email as Reply-To. Test both the church notification and member acknowledgment. `email_accepted` means the mail transport accepted the request, not proven inbox delivery. Failed sends remain recorded for administrator follow-up.

Feedback is offered during a detected live broadcast, including a dismissible prompt after 90 seconds, once per event per browser tab. Viewing streams does not require login. Drafts are kept in the current tab's session storage for up to two hours while signing in. A saved feedback record captures the server's event/video IDs, title, event date, submission timestamp, member ID/name, available verified contacts, follow-up choice and delivery status. Drafts from a different event are rejected rather than silently attached to the new event.

WhatsApp uses `https://api.whatsapp.com/send?phone=…&text=…`. The member must press **Send**. Records say `prepared_for_whatsapp`; opening the link does not prove receipt. A basic WhatsApp Business automatic greeting can be configured separately. Per-message acknowledgments/receipt webhooks would require a later WhatsApp Business Platform integration. The website never sends a WhatsApp message automatically.

## Streams, events and playlists

Streams is the central player. Meetings retains its regular meeting list plus upcoming events. Each stream has a public `/events/<slug>/` detail page with status and a link to Streams. Details say Live now only when the selected event's broadcast is confirmed. A running event takes precedence over future events. Otherwise the nearest future event is selected; with none the hero is omitted.

Set both start and end using the selected timezone. Optional Weekly/Daily repeat schedules reuse the title and artwork and automatically select the next occurrence after the end. Set Repeat every and optionally Repeat until in the stream editor; Weekly follows the weekday of the first start date. Existing one-off events are not changed automatically. See STREAMS.md for occurrence isolation and repeat validation. Legacy events without an end temporarily use a 12-hour window and show an admin reminder. Invalid windows are omitted and flagged in the editor. Extend the end for an overrunning gathering. The website does not stop OBS or YouTube when the event ends.

A completed YouTube video is remembered per event; discovery can find a replacement during the same event window. An ended session alone returns to Starting soon with zero countdown and refresh control. Auto-discovery begins at the event start. Retained video overrides continue to be checked; an ended override allows channel discovery for replacement sessions. Public embeddable broadcasts are required for discovery. Manual refresh has a shared one-minute cooldown and discovery retains a shared daily budget. Lookup failure does not cut off an existing player before the scheduled end.

Create curated entries under **Streams → Playlists** with title, artwork, description and YouTube playlist ID/URL. Each playlist has a page with an embedded playlist plus an API-backed video list. Selecting a video changes that player without navigation. Lists load 50 at a time with Load more; the playlist embed still works if list retrieval fails. YouTube's restrictions on private/unavailable videos still apply.

## Native learning

**Courses** owns courses, lessons and learning paths. Create a course and published lessons. Each lesson selects its course and position. Enable ordered completion on the course when required. A lesson can contain a multiple-choice quiz: enter a question, one choice per line, and the correct choice number (starting at 1). Configure its pass mark. Members submit all answers; scores are calculated on the server and correct answers are not sent to the frontend. Passing saves completion; failed attempts do not unlock the next lesson. Lessons without a quiz have Mark as complete.

Learning paths contain courses in order and enforce preceding-course completion even at direct lesson/course URLs. Courses can also declare prerequisites. Avoid circular requirements or placing the same course into conflicting paths. A course with no published lessons is not considered complete. Course descriptions and lesson titles are public; lesson bodies, quiz submission and progress require authenticated, authorized access. All members can access unlocked published courses; no paid enrollment or separate LMS account is required. My account links to Learning.

Native scope in this release: courses, ordered lessons, ordered paths, course prerequisites, one multiple-choice quiz per lesson, pass marks, repeated attempts, lesson completion, course percentage and member progress. Certificates, payments, assignments, timed exams, instructor grading, SCORM, reporting exports and course imports are not part of this release.

## Cache configuration

In Breeze and any Varnish/CDN rule, exclude:

- `/streams/`, `/meetings/`, `/sign-in/`, `/account/`, `/learn/`
- `/events/*`, `/courses/*`, `/lessons/*`, `/learning-paths/*`
- `/wp-json/nta/v1/stream*`, `/wp-json/nta/v1/feedback*`, `/wp-json/nta/v1/learning/*`
- Query-string REST equivalents through `?rest_route=`
- All authenticated member responses and standard WordPress login/admin-post routes.

Exclude `assets/streams.js` and `assets/platform.js` from delayed execution. The installed MU guard sets no-cache for protected paths; early full-page/CDN caches still need their own exclusions. Ordinary browser asset caching is independent from the member login cookie. Member remembered sessions last 90 days; logout, expired/removed cookies or a security reset ends them. Administrative session lifetime is unchanged.

## Validation and release checks

Run locally:

```sh
wp eval-file tests/platform-integration.php
node --check assets/streams.js
node --check assets/platform.js
git diff --check
```

For independent-session regression checks, run these in order and always run cleanup even if Python reports a failure:

```sh
wp eval-file tests/member-session-fixtures.php
python3 tests/member-sessions.py
wp eval-file tests/cleanup-member-session-fixtures.php
```

These local-only fixtures verify an admin and member coexisting in one cookie jar, visitor rendering despite an admin cookie, member REST nonce validation, and independent logout in both directions. Fixture credentials are generated into a temporary file with owner-only permissions and removed by cleanup.

The integration suite is restricted to `.test` environments and creates/removes its own fixtures. It mocks external YouTube and mail calls. It checks event boundaries/replacement streams, playlist pagination, member linkage, prerequisite gates, quiz outcomes, feedback ownership/context, duplicate protection, and notification invocation. Actual Google consent, paid SMS delivery, real OBS transitions and inbox delivery require configured providers and separate live verification. This release is installed locally; production installation, cache exclusions and provider credentials must be verified separately from a GitHub push.

## Stream chat and responder workspace (November 2026)

New live-stream feedback now opens a private conversation. WhatsApp settings and historical handoff records are retained for history; new chat does not use a phone provider. Visitors write first, then authenticate with Google (first option) or email/password. Email signup creates a subscriber and an isolated, 90-day member session. The tab preserves its unsent draft and submits it automatically after authentication, only if the same event occurrence is still live. Existing conversations remain available after the event ends; new enquiries go through `/contact/`, which uses the same draft-first authentication and private support inbox without claiming a live event. The same account is used for learning.

- Member conversations: `/account/?conversation=ID`, or the stream chat dialog while watching.
- Responder sign-in: `/support/sign-in/`.
- Responder inbox: `/support/`. Responders have the `nta_respond_feedback` capability, no post editing/admin privileges, and must have verified email. All active responders can read the inbox; assignment identifies responsibility rather than restricting visibility. They can filter, reply, assign and resolve conversations.
- WordPress administrator: **Users → Support responders**. Invite by name/email, resend the setup link, disable/enable access, or remove responder permission while retaining their member account/history. Staff accounts cannot be converted into responders. Disabling or removing responder access invalidates their sessions.
- Email verification never signs in the visitor who opens the link. New email members can deliver their first chat immediately, but verified email is required for reply email notifications and recording learning progress. Responder invitation/password reset links are single-use WordPress reset keys. Google proves email ownership and can match an existing non-staff account, including an invited responder.
- Messages store server-derived event title, occurrence, scheduled date/time/timezone, video ID, member ID, name, email and submission timestamp. Replies have author, timestamp and support-role provenance. Members may only read/reply to their own conversations. New threads are rejected outside a confirmed live stream; existing threads can continue afterwards.
- Browser polling refreshes conversations every eight seconds while visible. This is asynchronous support, not guaranteed instant availability. No WebSocket service is required initially. Mail acceptance is recorded for replies; it does not prove inbox delivery.

### Required configuration

1. Google Cloud: create a **Web application OAuth client** (separate from the YouTube API key). Configure the callback URL shown by `nta_member_google_callback_url()`; locally this is `https://ewtribes-wordpress.test/wp-admin/admin-post.php?action=nta_google_callback`. Configure the production callback separately.
2. Set `NTA_GOOGLE_CLIENT_ID` and `NTA_GOOGLE_CLIENT_SECRET` in the environment/`wp-config.php`. Never commit credentials. Google stays disabled until both are present.
3. Configure authenticated transactional mail transport with a verified church sender/domain. Verification, password recovery, responder invitations and reply notifications use `wp_mail`. Configure SPF/DKIM/DMARC with the selected mail provider and test actual inbox delivery on production. Local automated tests intercept reserved `example.invalid` addresses and do not verify real delivery.
4. In WordPress, invite the real responders under **Users → Support responders**. No real responder accounts are seeded automatically.
5. Exclude `/support/*`, `/account/*`, `/contact/*`, `/sign-in/*` and `/wp-json/nta/v1/feedback*` from Breeze, Varnish and CDN page caching, and bypass all `wordpress_logged_in_*` cookies. The supplied MU guard covers WordPress/Breeze; upstream caches still need matching exclusions. Exclude `assets/chat.js` from JS delay/defer aggregation that prevents startup.
6. From the theme checkout, run `wp eval-file deployment/install-platform.php link` once to connect the plugin packages, then `wp rewrite flush`. Subsequent deployments at that same path update linked plugin code automatically.

### Verification

- `wp eval-file tests/platform-integration.php`: stream, privacy, responder, reply/idempotency, notification and LMS integration checks; external providers mocked.
- `wp eval-file tests/chat-http-fixtures.php`, then `python3 tests/email-membership.py`, then **always** `wp eval-file tests/cleanup-chat-http.php`: disposable local `.test` HTTP tests for signup, verification, reset, responder login and conversation privacy. The fixture temporarily installs a mail interceptor only for reserved `example.invalid` recipients. Do not run fixtures on production.
- Google OAuth and production email delivery need a real provider test after credentials are configured.
