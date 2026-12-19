# Changes

## 0.3.1 (2026-12-15)

- Fixed: the transfer log of the site administrator stopped with a database error (a comma was missing in the query). The query
  now has a test, with and without transfers.

## 0.3.0 (2026-12-09)

- A site run with VECOS may accept courses sent from VECOS (setting `accept_push`, off by default): the VECOS service account
  (capability `local/vecos:receive`, web service "VECOS sends") asks the site to fetch a version for a teacher whose account is
  linked. The plugin reads it from VECOS with the teacher's own link and restores it as a new course in the chosen category, the
  teacher enrolled as editing teacher. A teacher without a link gets `notlinked`: no account is ever made. Nothing existing changes.

## 0.2.0 (2026-12-06)

- Bring a course created in VECOS (with Léa) into Moodle as a new course, from the VECOS page of any course: one section and one
  Page per lesson, self-check questions in the page with the answer folded. Background task; no personal data; nothing existing
  changes.

## 0.1.0 (2026-12-06)

- Link a Moodle account to a VECOS account with a short code (OAuth 2.0 device authorization grant). No VECOS password enters Moodle.
- Send a course to VECOS in a background task: a structure backup without personal data, then only the files VECOS asks for.
- Bring a VECOS version back as a new course, never over the original.
- Transfer log for the site administrator, privacy provider, command line scripts.
