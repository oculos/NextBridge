# Changelog

## [Unreleased]

### Added

- Files handed over from Nextcloud Files by the companion app NextBridge Files (`nextbridge_files`, "E-mail file" / "E-mail link"), through `localStorage` (`nextbridge.pending`, at most two minutes old): Roundcube goes straight to a new message, with the file names as subject, and attaches the files (downloaded from WebDAV) or inserts public share links.
- "Open in Nextcloud" in the attachment menu (inside Nextcloud, for the file types in `nextbridge_open_types`, office formats by default): the attachment is saved into a folder of the user's Nextcloud files (`nextbridge_open_folder`, default "Mail attachments", created when missing) and opened in a new tab through Nextcloud Files, i.e. by the app that opens that kind of file there, such as the office editor. Every open saves a new copy, "name (2).ext" when the name is taken; nothing is overwritten. Option `nextbridge_open_on_click` (default `false`) opens such attachments in Nextcloud when they are clicked; "Download" still downloads. Users can change the folder and the click option in Settings > Displaying Messages, unless they are in `dont_override`.
- Share options dialog for those links: password (generated, editable), expiration date, label, note to recipient, hide download. It follows the server's sharing policy (enforced password or expiry, default and maximum expiry) through the bridge app's `/api/share-config`, and creates the links through its `/api/share`, like the bridge's own dialog. Without the bridge app, plain links are created through Nextcloud's sharing API. Links show "valid until …" when they expire.
- Invitation banner in the message view (inside Nextcloud): title, time in the browser's time zone, place, organizer and recurrence of a calendar invitation, with Accept / Maybe / Decline buttons. Accept and Maybe put the event with the user's PARTSTAT into a Nextcloud calendar; all three send a METHOD:REPLY to the organizer through Roundcube's SMTP (new action `plugin.nextbridge-itip-reply`, helper class `nextbridge_itip`). Cancellations offer "Update calendar"; replies to the user's own invitations show the answer.
- The calendar picker preselects the calendar used last.
- The banner remembers what was done with an invitation (the answer sent, "In your Nextcloud calendar") as IMAP keywords on the message (`$NBACCEPTED`, `$NBTENTATIVE`, `$NBDECLINED`, `$NBINCALENDAR`), so it is still shown after a reload, on other devices and after replication.
- Replies carry DTSTART/DTEND/DURATION, LOCATION, the VTIMEZONE components and X-MICROSOFT-CDO-OWNERAPPTID, like Outlook's and Google's, for more reliable matching by Exchange.
- New localized labels for the banner (en_US, de_DE, fr_FR, pt_BR).
- The banner has its own calendar list (with the calendar's color), preselecting Nextcloud's default calendar (`schedule-default-calendar-URL` of the CalDAV inbox), else the calendar used last. Accept, Maybe and Add to calendar save there without a dialog; the dialog stays as fallback. The list is hidden once the event is in a calendar.
- Option `nextbridge_itip_nextcloud_reply` (default `false`): answers to invitations are saved through Nextcloud's CalDAV server instead of the bridge, so Nextcloud's scheduling sends its own reply to the organizer (Nextcloud's styled mail). Declined invitations are kept in the calendar as declined, as Nextcloud Mail does. An existing event with the same UID is updated in place. When Nextcloud sends nothing (no `SCHEDULE-STATUS` 1.x on the organizer, e.g. the invited address is not one of the user's Nextcloud addresses), NextBridge sends the reply itself through Roundcube's SMTP. The saved event carries `SCHEDULE-FORCE-SEND=REPLY` on the organizer, so Nextcloud also replies when the answer did not change (an updated invitation).
- Optional note for the organizer in the banner, for all three answers. It goes into the reply's text and as `COMMENT` into its calendar part (Outlook shows it as the attendee's note). Nextcloud's reply cannot carry a note, so with a note NextBridge saves the event with `Schedule-Reply: F` and sends the reply itself.
- An invitation already answered shows it on top of the banner as a colored label ("You accepted this invitation", "Saved in your Nextcloud calendar"); the banner takes the answer's color, and the buttons are offered as "Change your answer".

### Changed

- The upload of a file to the message being composed is now one helper (`nextbridge_upload_to_compose`), used by "Attach from Nextcloud" too. Inserting HTML into a plain-text message keeps line breaks.

### Fixed

- The banner of a METHOD:REPLY said "Reply to your invitation" for every reply, also the user's own replies (Sent folder) and replies to other people's invitations. It now shows "Your answer to an invitation" with the user's answer, "Reply to your invitation", or "Reply to an invitation".

- Inside Nextcloud, messages could not be dragged to folders when the frame was 1024 px wide or less at page load: Elastic takes that for a touch device. With a mouse or trackpad NextBridge switches dragging back on (its script is now also loaded in the main mail view).

- Exchange invitations were not found again in the calendar: their long UID is folded over two lines, and the bridge reads only the first line. NextBridge now unfolds the event before it hands it to the bridge.

- "Nextcloud file bridge not available" right after a page load: the bridge app injects the bridge only on the frame's load event (after every image has arrived). When the bridge is missing, NextBridge now asks for the injection at once, and if that does not help (the bridge app listens for the frame's load event only if the frame was still loading when Nextcloud started, so after a navigation such as opening compose nobody injects the client) it installs its own client speaking the same postMessage protocol.

## [1.1.0] - 2026-02-09

### Changed

- Refactor duplicated patterns into shared helpers (`nextbridge_get_filename_from_dom`, `nextbridge_download_and_save`)
- Externalize all hardcoded UI messages to localization files (en_US, fr_FR, de_DE, pt_BR)

### Security

- Escape share link URL before HTML insertion to prevent XSS
- Validate calendar color format before style attribute injection
- Wrap raw bridge error messages in localized labels

### Added

- Composer installation support via `roundcube/plugin-installer`
- Roundcube metadata (`min-version`, `persistent-files`) in `composer.json`
- New localized label: `sharelinkerror`

### Fixed

- Incorrect repository URL for `mail_roundcube` in README

## [1.0.0] - 2026-02-05

### Added

- 🌊 First wave
