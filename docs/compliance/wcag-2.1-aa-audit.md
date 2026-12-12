# WCAG 2.1 AA audit report

decidiq version 0.1.0, evaluated on 2026-12-05.

This is a supplier self-evaluation following WCAG-EM 1.0 (Website Accessibility Conformance Evaluation Methodology). It is not an independent audit. An organisation cites it in its own accessibility statement (toegankelijkheidsverklaring).

The automated scan ran axe-core with the WCAG 2.1 A and AA rules, theme: default.

## Summary

- Pass: 39
- Fail: 4
- Not applicable: 7
- Not tested: 0

## Sample

- dashboard: / (decidiq)
- meetings: /meetings (decidiq)
- meeting: first row of /meetings (decidiq)
- meetings-calendar: /meetings/calendar (decidiq)
- reports: /reports (decidiq)
- store: /store (decidiq)
- roadmap: /features-roadmap (decidiq)
- flow: first row of /flows (decidiq)
- live-meeting: first row of /meetings, then /live (decidiq)
- search: /search (decidiq)
- minutes: /minutes (decidiq)
- minutes-detail: first row of /minutes (decidiq)
- Process: A member opens a meeting (meetings, meeting)
- Process: A member casts a vote (meeting, live-meeting)
- Process: A member reads the minutes (minutes, minutes-detail)
- Not sampled: projection-screen. The projection screen is a JSON endpoint (GET /api/voting-rounds/\{id\}/public-state) with no page of its own; the live meeting page is sampled instead.

## Success criteria

| Criterion | Level | Outcome | Checked by | Findings |
| --- | --- | --- | --- | --- |
| 1.1.1 Non-text content | A | pass | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | No img in the sampled pages; every visible button, link and tab has a name (accessibility tree); axe image-alt, button-name, svg-img-alt clean on all 12 sampled pages. |
| 1.2.1 Audio-only and video-only (prerecorded) | A | not applicable | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | decidiq shows no prerecorded audio or video on the sampled pages (0 video, audio, iframe, object). A meeting recording is linked to the streaming provider, not played in decidiq. |
| 1.2.2 Captions (prerecorded) | A | not applicable | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | No prerecorded video with sound in decidiq; see 1.2.1. |
| 1.2.3 Audio description or media alternative (prerecorded) | A | not applicable | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | No prerecorded video in decidiq; see 1.2.1. |
| 1.3.1 Info and relationships | A | pass | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | Landmarks header, nav and main; headings, tables with headers and form labels in the markup. Calendar grid rows and dashboard list items fixed in decidiq#2643. The dashboard, calendar and search pages start at h2, not h1: not a 1.3.1 failure, noted. |
| 1.3.2 Meaningful sequence | A | pass | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | Tab and accessibility-tree order matches the visual order on the dashboard, meeting, decision and minutes pages. Read from the tree, not with a screen reader. |
| 1.3.3 Sensory characteristics | A | pass | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | No instruction refers to shape, colour, size or position: the English catalogue (4490 strings) was searched for colour and position words; only colour names of a colour picker matched. |
| 1.4.1 Use of colour | A | pass | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | Status badges, vote outcomes and stepper states carry text next to their colour; an empty dashboard badge holds no information. |
| 1.4.2 Audio control | A | not applicable | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | decidiq plays no audio. |
| 2.1.1 Keyboard | A | pass | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | Keyboard only: skip links, navigation, dashboard rows (Enter and Space), cards, tabs, dialogs; the agenda and the signers reorder with Move up and Move down; vote buttons are buttons. |
| 2.1.2 No keyboard trap | A | pass | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | 45 Tab stops through the dashboard without a trap; the Add Decision dialog takes focus and Escape closes it. |
| 2.1.4 Character key shortcuts | A | pass | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | decidiq registers no single-key shortcut on the window or the document (source search). |
| 2.2.1 Timing adjustable | A | pass | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | No time limit ends a user task: voting rounds are closed by the chair, the agenda item timer is informational with Pause and Extend for the chair; the session timeout is Nextcloud own. |
| 2.2.2 Pause, stop, hide | A | pass | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | The live meeting refreshes vote counts and the speaker queue as they happen, which is essential to a live meeting; the agenda item timer can be paused by the chair. Nothing moves or blinks. |
| 2.3.1 Three flashes or below threshold | A | pass | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | No flashing content on any sampled page. |
| 2.4.1 Bypass blocks | A | pass | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | Skip to app navigation and Skip to main content on every page; a detail page adds a skip link to its main action. |
| 2.4.2 Page titled | A | pass | axe-core |  |
| 2.4.3 Focus order | A | pass | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | Focus moves header, navigation, page header, then content in reading order; closing the Add Decision dialog with Escape returns focus to the Add Decision button. |
| 2.4.4 Link purpose (in context) | A | pass | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | No link reads here, more or click; every link names its target. |
| 2.5.1 Pointer gestures | A | pass | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | Agenda and signer reorder have Move up and Move down; free-hand drawing on a paper is essential to that tool and notes are placed with a single click. |
| 2.5.2 Pointer cancellation | A | pass | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | Actions fire on click; the only down event starts a free-hand stroke and completes nothing. |
| 2.5.3 Label in name | A | pass | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | Visible labels are part of the names (vote buttons, cards). The dashboard date chip did not match until nextcloud-vue#2844; decidiq needs the next nextcloud-vue -dev release for it. |
| 2.5.4 Motion actuation | A | not applicable | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | Nothing in decidiq reacts to device motion. |
| 3.1.1 Language of page | A | pass | axe-core |  |
| 3.2.1 On focus | A | pass | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | Focusing a control never navigates or submits (Tab pass on every sampled page). |
| 3.2.2 On input | A | pass | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | Filters and choices update the list in place; nothing submits or navigates on change. |
| 3.3.1 Error identification | A | pass | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | The create dialog names the missing required fields in text on its submit button (Fill in: Text, Title) and keeps Create disabled until they are filled. |
| 3.3.2 Labels or instructions | A | pass | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | Every field has a visible label; optional fields say (optional); checkboxes are named by their visible label through aria-labelledby. |
| 4.1.1 Parsing | A | pass | axe-core |  |
| 4.1.2 Name, role, value | A | pass | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | Controls expose name, role and state in the accessibility tree; axe ARIA rules clean on all sampled pages with nextcloud-vue development (the relation skeleton fixed in nextcloud-vue#2846). |
| 1.2.4 Captions (live) | AA | not applicable | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | decidiq does not stream a meeting itself; the live stream is the streaming provider page, linked from the meeting. |
| 1.2.5 Audio description (prerecorded) | AA | not applicable | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | No prerecorded video in decidiq; see 1.2.1. |
| 1.3.4 Orientation | AA | pass | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | No orientation lock in the CSS; every sampled page renders in portrait (320 by 640) and landscape (1280 by 900). |
| 1.3.5 Identify input purpose | AA | pass | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | The only fields asking for the user own details, governance email and urgent phone in the personal settings, carry autocomplete email and tel (added in this pass). |
| 1.4.3 Contrast (minimum) | AA | pass | axe-core |  |
| 1.4.4 Resize text | AA | pass | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | At 640 CSS pixels wide (200 percent of 1280) every sampled page keeps its text and functions; checked down to 320 as well (1.4.10). |
| 1.4.5 Images of text | AA | pass | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | No images of text; the sampled pages hold no img elements. |
| 1.4.10 Reflow | AA | fail | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | At 320 CSS pixels the pages scroll in one direction only (document width 320), but a detail page title is cut to two lines with an ellipsis, for example a meeting title, so part of it is not shown. Owner: nextcloud-vue (CnDetailPage title clamp). The meeting tab header actions also run past 320 pixels (decidiq-tab__header-actions, owner decidiq). |
| 1.4.11 Non-text contrast | AA | pass | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | Field and secondary button borders 4.12 to 1 on white, checkbox 6.12 to 1, focus rings in the theme colour; chart segments in the theme blues against white. |
| 1.4.12 Text spacing | AA | fail | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | With 1.5 line height, 0.12em letter and 0.16em word spacing, the decision stepper labels are cut with an ellipsis (Deliberating, Decision taken; owner nextcloud-vue CnTimelineStages) and the dashboard banner card is cut at its fixed grid height (owner nextcloud-vue CnDashboardPage). Body text stays readable. |
| 1.4.13 Content on hover or focus | AA | pass | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | Menus and popovers (NcActions) close with Escape and stay open while hovered; tooltips are native title attributes. |
| 2.4.5 Multiple ways | AA | pass | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | Each page is reachable from the navigation, the app search page and Nextcloud unified search. |
| 2.4.6 Headings and labels | AA | pass | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | Headings and field labels name their section or field (Proposals per step, Upcoming meetings, Decision date, and so on). |
| 2.4.7 Focus visible | AA | pass | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | Every decidiq focus stop shows an outline or ring. Three Nextcloud header buttons showed no outline in the check; owner nextcloud. |
| 3.1.2 Language of parts | AA | fail | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | Dutch content (meeting, decision and motion titles from the register) on an English page carries no lang attribute; 0 elements with lang in the sampled content. Owner: decidiq; the register would need to say which language a text is in. |
| 3.2.3 Consistent navigation | AA | pass | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | The navigation is the same app navigation in the same order on every page. |
| 3.2.4 Consistent identification | AA | pass | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | The same functions carry the same names: Create, Cancel, Edit, Delete, More, Actions. |
| 3.3.3 Error suggestion | AA | pass | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | Dates use the browser date and time inputs, so no format error can occur; the required-field message names the fields. |
| 3.3.4 Error prevention (legal, financial, data) | AA | fail | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | A vote is final on the first click: For, Against and Abstain record it at once and the buttons disappear, with no review, confirmation or correction while the round is open. Deletions do ask for confirmation. Owner: decidiq (VotingRoundPanel). |
| 4.1.3 Status messages | AA | pass | ClaudeCode agent, decidiq app lane (browser pass with Playwright Chromium and the accessibility tree; no human screen reader), 2026-12-05 | Toasts are aria-live regions; a cast vote, a list action and a roll call announce through role status without moving focus. |
