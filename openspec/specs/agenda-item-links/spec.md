# agenda-item-links Specification

## Purpose
An agenda item links to the places in the same Nextcloud it is discussed from, such as a dashboard, a Deck board or a folder, so everyone opens the same source during the meeting and standing agenda points keep their links every week. Only places in this Nextcloud are accepted, links show as reference previews or plain links to those who may open them, adding a link shares nothing, and no public surface carries a link or its label.

## Requirements

### Requirement: REQ-AIL-001 An agenda item links to places in the same Nextcloud

An AgendaItem SHALL carry zero or more links, each pointing at a place in the same Nextcloud: a Launchpad board or dashboard, a Deck board, a Files folder or file, an app page, an OpenRegister object, or any other page of the instance. Each link SHALL have a label and a target, and MAY ask to open in a new tab. The system SHALL let the editor pick a link with Nextcloud's link picker (the Smart Picker from `@nextcloud/vue`) or paste one. When the editor gives no label, the label SHALL default to the title Nextcloud resolves for the link, and to the link's path when nothing resolves. An item SHALL hold at most 20 links, and a label SHALL be at most 255 characters. The system SHALL store the target as a path relative to the instance's web root, so the link keeps working under every address the instance answers on. A Files address (one copied from the Files address bar, `/apps/files/<view>/<id>`, or one carrying `fileid` or `openfile`) SHALL be stored in the short form `/f/<id>` that Nextcloud's file reference provider recognises, by the client and by the server alike.

#### Scenario: REQ-AIL-001-S1 The secretary picks a dashboard for a standing item

- GIVEN the agenda item "Incidents" on the Monday meeting
- WHEN the secretary opens "Add link", picks the incidents dashboard in the Smart Picker and saves
- THEN the item has one link with the label "Incidents dashboard", the title Nextcloud gave the dashboard
- AND the stored target is the dashboard's path, without the scheme and host

#### Scenario: REQ-AIL-001-S2 A pasted link gets its own label

- GIVEN the agenda item "Project hours"
- WHEN the secretary pastes the address of a Deck board and types the label "Hours board"
- THEN the item has a link labelled "Hours board" to that board

#### Scenario: REQ-AIL-001-S4 A link copied from the Files address bar is stored in its short form

- GIVEN the secretary copies the address of a folder from the Files address bar, `/apps/files/files/28781?dir=/MT`
- WHEN the secretary pastes it without a label and saves
- THEN the stored target is `/f/28781` and the label is the folder's name as Nextcloud resolves it

#### Scenario: REQ-AIL-001-S3 The limit on links

- GIVEN an agenda item that already has 20 links
- WHEN an editor adds another
- THEN the save is refused with 400 by the register's own limit on the `links` property (at most 20 items), and the item keeps its 20 links

### Requirement: REQ-AIL-002 Only places in this Nextcloud are accepted

The system SHALL accept a link only when it points at this Nextcloud: a path under the instance's web root, or an absolute `http` or `https` address whose host and port are one of the instance's own addresses (its `overwrite.cli.url` or a trusted domain) and whose path lies under the web root. The system SHALL refuse every other link with 422 and the message "Only links to places in this Nextcloud can be added. Put other links in the description.", and SHALL store nothing of that change. The check SHALL be made server-side, for a write through decidiq's agenda routes and through OpenRegister's object API alike. An address with a user name or password in it, a protocol-relative address, or any scheme other than `http` and `https` SHALL be refused.

#### Scenario: REQ-AIL-002-S1 A pasted address of this Nextcloud is accepted and normalised

- GIVEN the instance answers on its own address and on an internal one, both trusted domains
- WHEN an editor pastes the internal address of a Files folder
- THEN the link is stored as the folder's path under the web root
- AND it opens on whichever address the viewer uses

#### Scenario: REQ-AIL-002-S2 An address of another site is refused

- GIVEN an agenda item being edited
- WHEN an editor pastes the address of a public website
- THEN the server answers 422 with "Only links to places in this Nextcloud can be added. Put other links in the description." and the item is unchanged

#### Scenario: REQ-AIL-002-S3 The object API cannot bypass the check

- GIVEN an administrator updating the agenda item through OpenRegister's object API
- WHEN the update carries a link to another site or a `javascript:` address
- THEN the save is refused with the same message and the item is unchanged

### Requirement: REQ-AIL-003 Links show as previews and open in the same Nextcloud

The system SHALL render a link as a Nextcloud reference preview (a reference widget) when a reference provider of the instance knows the target, and otherwise as a plain link showing its label. Opening a link SHALL open the target in the same Nextcloud, in the same browser tab, unless the link asks for a new tab. Every link SHALL also offer the viewer an "Open in new tab" action, so the chair can keep the live meeting open next to the dashboard.

#### Scenario: REQ-AIL-003-S1 A dashboard with a provider is previewed

- GIVEN an agenda item linking to a Deck board, and the Deck app provides references
- WHEN a member opens the meeting agenda
- THEN the link shows as the Deck reference preview with the board's title

#### Scenario: REQ-AIL-003-S2 A page without a provider is a plain link

- GIVEN an agenda item linking to an app page that no reference provider knows
- WHEN a member opens the item
- THEN the link shows as its label, and selecting it opens the page in the same tab

#### Scenario: REQ-AIL-003-S3 The chair opens the dashboard next to the live meeting

- GIVEN the chair is running the live meeting at the item "Sales"
- WHEN the chair chooses "Open in new tab" on the item's link to the sales dashboard
- THEN the dashboard opens in a new tab and the live meeting stays open in the first

### Requirement: REQ-AIL-004 Links show wherever members follow the agenda

The system SHALL show an item's links on the meeting's agenda, on the live meeting view next to the item being discussed, on the agenda item page, and on the agenda and minutes as members of the body read them in the app. In the live meeting view the links of the current item SHALL be visible to the chair and to every member following the meeting, without leaving the view. Documents generated for members (the meeting pack, the minutes document) SHALL list each link by its label with its address.

#### Scenario: REQ-AIL-004-S1 Members open the dashboard during the discussion

- GIVEN the live meeting has reached the item "Incidents", which links to the incidents dashboard
- WHEN a member following the meeting looks at the current item
- THEN the item shows its link to the incidents dashboard, ready to open

#### Scenario: REQ-AIL-004-S2 The minutes keep the links for members

- GIVEN the meeting discussed "Finance" with a link to the finance dashboard
- WHEN a member reads the minutes of the meeting in the app
- THEN the item "Finance" in the minutes shows the link

### Requirement: REQ-AIL-005 A link grants no access to its target

A link SHALL NOT grant, share or widen access to its target. The system SHALL resolve each link as the viewer, through Nextcloud's reference resolution and the target's own access checks, and SHALL NOT resolve it in system context or as the editor who added it. A resolution SHALL NOT be reused from the browser's cache for another user, and the links of a page SHALL be resolved in one request, not one per link. When the viewer cannot open the target, the system SHALL show the link's label with the mark "No access" and no preview. When the system cannot tell whether the viewer may open the target, it SHALL show the plain link and leave the decision to the target.

#### Scenario: REQ-AIL-005-S1 A member without access sees the label only

- GIVEN the item "Finance" links to the finance dashboard, shared only with the finance group
- WHEN a member outside that group opens the meeting agenda
- THEN the link shows as "Finance dashboard" marked "No access", without a preview
- AND nothing about the dashboard is shared with that member

#### Scenario: REQ-AIL-005-S3 Another user in the same browser gets their own answer

- GIVEN the secretary viewed an item linking to a folder only she can read, and signs out
- WHEN a member signs in in the same browser and opens the item
- THEN the link shows "No access" for the member, never the folder's name the secretary saw

#### Scenario: REQ-AIL-005-S2 Adding a link shares nothing

- GIVEN the secretary adds a link to a Files folder the other members cannot read
- WHEN the item is saved
- THEN the folder's shares are unchanged

### Requirement: REQ-AIL-006 Links never reach the public

The system SHALL leave an item's links out of every public surface: the public agenda, the portal, the published minutes, the publication record, the catalogue publication, the open data (ORI) API and every document made for publication. The label SHALL be left out together with the target. Leaving links out SHALL NOT keep an otherwise public item off the public agenda.

#### Scenario: REQ-AIL-006-S1 The published agenda leaves links out

- GIVEN a public meeting whose item "Budget follow-up" links to an internal finance dashboard
- WHEN the clerk publishes the agenda
- THEN the item is on the public agenda, and neither the link's address nor its label is in the stored payload, the publication record or the catalogue publication

#### Scenario: REQ-AIL-006-S2 The open data API leaves links out

- GIVEN the same item
- WHEN an anonymous client reads it through the ORI API or the portal
- THEN the response has no `links` and no link label

### Requirement: REQ-AIL-007 Standing agenda items carry their links

An item of an agenda template SHALL be able to carry links, with the same rules as an agenda item. When a series' standing agenda is copied onto a generated meeting (REQ-MSR-006), and when items are copied from an earlier meeting or a template (REQ-ATC-001, REQ-ATC-002), each copied item SHALL keep its links. A changed standing agenda SHALL reach the draft and scheduled meetings of the series with its links, as REQ-MSR-006 says for the items themselves.

#### Scenario: REQ-AIL-007-S1 Every weekly meeting starts with its dashboard links

- GIVEN the standing agenda of a weekly series has "Incidents" linking to the incidents dashboard and "Sales" linking to the sales dashboard
- WHEN the series generates next Monday's meeting
- THEN that meeting's items "Incidents" and "Sales" carry the same links

#### Scenario: REQ-AIL-007-S2 A link added to the standing agenda reaches the coming meetings

- GIVEN the secretary adds a link to the hours board on the standing item "Project hours"
- WHEN the change is saved
- THEN every draft or scheduled meeting of the series has the link on "Project hours", and opened, closed and adjourned meetings are unchanged

### Requirement: REQ-AIL-008 Whoever may edit the item may change its links

The system SHALL let exactly those users add, change and remove an item's links who may edit the item at that moment: before the meeting opens the item's submitter and the chair and secretary of the body (REQ-BLD-008), while it is open the chair and secretary (REQ-LIV-005). The check SHALL be the item's own edit check, made server-side before anything is stored. Any other user SHALL get 403 and nothing SHALL be stored.

#### Scenario: REQ-AIL-008-S1 The submitter adds a link before the meeting

- GIVEN a member submitted the item "Office lease renewal" and the meeting is scheduled
- WHEN that member adds a link to the lease folder
- THEN the link is saved

#### Scenario: REQ-AIL-008-S2 Another member cannot change the links

- GIVEN a member who is neither the item's submitter nor chair or secretary
- WHEN they try to add or remove a link on the item
- THEN the server answers 403 and the links are unchanged

#### Scenario: REQ-AIL-008-S4 A reader sees the links without editing controls

- GIVEN a member who may not edit the agenda item
- WHEN they open the item's page
- THEN the links are listed without the add, rename and remove controls

#### Scenario: REQ-AIL-008-S3 The chair adds a link during the meeting

- GIVEN the meeting is open and the discussion of "Sales" needs the sales dashboard
- WHEN the chair adds the link from the live meeting view
- THEN the link is saved and shows for every member following the meeting
