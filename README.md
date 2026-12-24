# Zoom attendance import (local_attendancezoomimport)

Upload a Zoom meeting participant report (CSV) into an existing session of the
[Attendance activity](https://moodle.org/plugins/mod_attendance) and mark the learners who were in
the meeting, after one review screen and one confirmation.

## What it does

- Adds **Import Zoom attendance** to every Attendance activity's navigation, for anyone who can
  take attendance there (`mod/attendance:takeattendances`).
- Reads the report exactly as Zoom exports it: the meeting summary table and the participant table
  are found by their headings; UTF-8 with or without a BOM, CRLF or LF, quoted names with commas,
  macrons, missing emails and extra columns are all accepted.
- Matches participants to the session's eligible learners only (the same list as Attendance's Take
  attendance page, group-aware), automatically by email, then full name, then a remembered Zoom
  name, then full name without macrons or accents. Reversed names, nicknames, partial names and
  spelling variations are only ever suggestions. Conflicting evidence (an email of one learner with
  the name of another, two learners with the same name) always goes to review.
- Understands real Zoom display names: "Name | Iwi", "Name - Team (Original name)", pronouns and
  nicknames in brackets, and two people sharing one device.
- Shows one review screen: the exceptions first, then one row per learner (several Zoom records
  of one learner give one attendance update), what is recorded now and what will change. Hosts and
  kaiako enrolled in the course are recognised and never marked.
- Applies the Attendance activity's own top-graded status (Present by default), through Attendance's
  own write path, so reports and grades update exactly as after a manual take. Recorded statuses
  (Late, Absent, Excused, ...) are kept unless the user explicitly overrides each one (needs
  `mod/attendance:changeattendances`). Remarks are never changed.
- Optionally, per import and off by default, marks the learners who still have no status (listed
  first) with the activity's "set when unmarked" status, e.g. Absent.
- If an update cannot go ahead (for example, someone else is saving attendance for the same session), nothing is
  changed and the review screen comes back with your choices still made. Only a choice about a learner whose
  recorded status changed in the meantime is cleared, and the screen names that learner.
- Sorts every table by its columns: click a heading, and again to reverse the order. On the review screen this keeps
  the choices you have already made.
- Remembers confirmed Zoom names and an "always ignore" list per course; both are managed on the
  "Remembered Zoom names" page. Only a participant who matches nobody in the course can be ignored,
  and an ignore entry never hides a row that points at an eligible learner: that row goes to review.
- Re-importing the same report changes nothing that is already recorded. A record changed by
  someone else after the review screen was shown is skipped, never overwritten.

## Requirements

- Moodle 5.2 or 5.3.
- mod_attendance: `MOODLE_501_STABLE` (2026042103 or later) on Moodle 5.2, `MOODLE_503_STABLE` on 5.3.

## Settings

Site administration > Plugins > Local plugins > Zoom attendance import: largest report, most
participant rows, how long unfinished imports and the import history are kept.

## Privacy

Participant names and emails from a report are stored only until the import is applied or
cancelled (at most `previewhours`, 24 by default). The import history keeps who imported which
report into which session and each attendance record written, without the report's names or emails.
Remembered Zoom names keep the Zoom display name and the learner it belongs to, and the ignore list
keeps the ignored name or email, until a teacher removes them or the course is deleted. On the
"Remembered Zoom names" page an ignored email address is shown in full only to people the site allows to see learners'
email addresses ("Show user identity"); others see it masked, such as `a***@example.org`.
Nothing is sent to any external service. A privacy provider covers every table.

## Known limits

- Backup, restore and course copy: remembered names and the ignore list are included only when the backup
  includes users and does not anonymise them, and are restored only into a new course or when the restore overwrites
  the course settings. A remembered name whose learner is not restored is left out, and an entry the course already
  has is kept as it is. The import history is never included. The attendance records themselves are, by Attendance.
- Course reset keeps remembered names and the ignore list; it deletes the import history only when
  "Delete all attendance data" is ticked.
- The meeting date is read in the importing user's timezone.

## Licence

GNU GPL v3 or later. Copyright 2026 Adam Jenkins <adam@wisecat.net>.
