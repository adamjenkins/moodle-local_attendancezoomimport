# Changes

## 0.1.0 (2026-12-24)

First release (beta): Zoom participant report upload, matching, review, single-step update of an
Attendance session, optional marking of the remaining learners, remembered Zoom names and an
ignore list per course, retention task, privacy provider.

- If an update cannot go ahead, for example because someone else is saving the same session, the
  review screen comes back with the teacher's choices still made. A choice about a learner whose
  status changed in the meantime is cleared, and the screen says whose.
- Every table can be sorted by clicking a column heading.
- Ignored email addresses are shown in full only to people the site allows to see learners' email
  addresses; others see them masked.
- Course backups that include users (not anonymised) now carry the remembered Zoom names and the
  ignore list. The import history is never included.
