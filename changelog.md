# Changelog

## 0.1.0 (2026-12-24)

- First release (beta): Zoom participant report upload, matching, review and single-step update of an
  Attendance session; optional marking of the remaining learners; remembered Zoom names and an
  ignore list per course; retention task; privacy provider.
- `output\review_page` takes the posted decisions of a failed apply and shows them again, checked against the
  proposal rebuilt from the current log.
- Sortable columns: `core_table\flexible_table` on the remembered names page, in the browser on the review screen.
- `alias_manager::display_value()` masks ignored email addresses for users who may not see the email identity field.
- Course backup and restore of remembered names and the ignore list, only with user data and never anonymised.
- `composer.json` and `.gitattributes`.
