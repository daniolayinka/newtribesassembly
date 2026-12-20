# Streams and events — current implementation

Streams and Meetings are now separate. Business logic lives in **NTA Streams & Events**; theme templates provide the player and page layouts. See [PLATFORM.md](PLATFORM.md) for installation, credentials, cache exclusions, membership, feedback and native learning.

- `/streams/` is the central player and upcoming-event/playlist hub.
- `/meetings/` contains the regular meeting schedule plus upcoming events.
- `/events/<slug>/` contains each event's details and current status, linking to Streams.
- `/playlists/<slug>/` provides a playlist player and paginated video list without page changes when selecting a video.

Each event has a title, featured image, timezone, start and end. A currently active event wins; otherwise the nearest future event is selected. The hero is omitted when neither exists. Legacy events without an end use a temporary 12-hour window; edit these before reuse.

Within an event window, an ended YouTube video returns to Starting soon with zero countdown and a refresh button. It does not end the event. A new live video can replace the ended session on the same channel. At the scheduled end, the currently watching browser shows the ended state; the next request can select a later upcoming event. Event detail pages retain their ended message. Extend the scheduled end if needed; website timing does not control OBS or stop YouTube broadcasts.

Automatic discovery requires the existing YouTube Data API key and channel configuration under Meeting Settings. The default channel is `https://www.youtube.com/@NewtribesAssembly`. Discovery also runs for the nearest upcoming event before its advertised start. A confirmed live broadcast takes priority over the countdown immediately on the next successful detection check. Upcoming, offline or unconfirmed videos keep the countdown; if an early broadcast is interrupted, that occurrence waits for a replacement at zero rather than restarting its countdown. The overlay says “Broadcast interrupted” with “We’re checking for the next live stream. Use the refresh button to check again.” and keeps the Check for live stream button available. This distinction persists across reloads for the same occurrence; an event that has never broadcast still says Starting soon. The scheduled end still bounds the event. A specific video override remains optional. Public, embeddable streams can be discovered automatically; a specific override can support an unlisted stream.

The browser polls every 30 seconds while visible and every 60 seconds in the background. Status lookups are shared for 45 seconds, discovery results for three minutes. Manual refresh has a shared one-minute cooldown. A daily shared search ceiling prevents repeated visitors from exhausting channel-discovery quota. Transition timing depends on these caches and YouTube's API; it is not instantaneous. Existing playback is preserved through temporary API failures before the event end.

Do not commit API keys. The browser sees only event information and video IDs. Keep Streams, event pages and `/wp-json/nta/v1/stream*` dynamic in Breeze/Varnish/CDN rules. Running the platform installer retires the old Streams → Meetings redirect and installs the expanded cache guard.

Local automated checks mock YouTube and external mail; real OBS restart detection still needs verification during a public broadcast. See the platform guide for the complete validation boundary.

## Hero presentation and countdown

Poster artwork uses the shared `--nta-artwork-ratio: 1512 / 563` token in the home slider, stream hero, event cards and event detail artwork. Width follows the available container and height scales proportionally at every breakpoint, with `object-fit: contain` to preserve the entire image. Existing artwork with a different ratio is contained with background space. Live video retains its 16:9 player inside the bounded desktop (560px) / mobile (400px) frame with fullscreen enabled; a video is never stretched into the artwork ratio.

At 760px and below, homepage slide copy and stream controls flow below the artwork so they cannot cover it. Home slider navigation also has its own row. Card copy always remains below the image; these ratios do not apply to portrait photographs.
The status, full start weekday/date/time/timezone, labelled Days/Hours/Minutes/Seconds countdown, refresh control and Browse messages action form one compact overlay. On desktop it appears on hover or keyboard focus; touch/coarse-pointer devices keep it visible. On phones it stays visible in its own row below the poster. During live playback the overlay is hidden entirely; the player controls and floating chat remain available. View meeting details remains removed.

Countdown duration is calibrated to server time and advanced with a monotonic browser clock. It never becomes negative. The editor's saved start and selected timezone remain the source of truth; the frontend does not infer a weekday from the event title or change the schedule. `node tests/stream-countdown.cjs` checks day/hour boundaries and zero behaviour.

## Recurring gatherings

In **Streams → Edit Stream → Stream schedule**, select **Repeat schedule → Weekly** or **Daily**. **Repeat every** sets the interval (1–52 weeks/days); **Repeat until** optionally limits the last occurrence's start date. The first start and end define the local weekday, time and duration. For Sunday gatherings, choose a Sunday as the first start date. The existing one-off events remain one-off until you enable repeat.

The site computes the current or nearest next occurrence without rewriting the original dates, creating duplicate posts or relying on WP-Cron. At one occurrence's scheduled end it counts down to the next. An earlier separate event still takes priority, and active events take priority over future ones. The title/artwork are reused and can be changed at any time. One current/next card per recurring series is listed, and the series uses the same public event URL.

A specific video override applies only to the first occurrence. Leave it blank for normal channel detection across repeats. Completed/previous-occurrence video IDs are excluded from later discovery even if a previous video remains live. Each occurrence has an identity based on post ID and start timestamp; feedback records retain that identity and date, and old drafts cannot silently attach to a later occurrence. Calendar arithmetic preserves local times across daylight-saving changes. Overlapping repeat windows, invalid repeat-until dates and stop dates before the first start are hidden and flagged in the editor.

Run `wp eval-file tests/stream-recurrence.php` for scheduling checks, plus `wp eval-file tests/platform-integration.php` for mocked YouTube/feedback checks.
