# Changes

## 0.1.1 (2026-12-15)

- Fixed: the transfer log of the site administrator stopped with a database error (a comma was missing in the query). The query
  now has a test, with and without transfers.

## 0.1.0 (2026-12-06)

- Link a Moodle account to a VECOS account with a short code (OAuth 2.0 device authorization grant). No VECOS password enters Moodle.
- Send a course to VECOS in a background task: a structure backup without personal data, then only the files VECOS asks for.
- Bring a VECOS version back as a new course, never over the original.
- Transfer log for the site administrator, privacy provider, command line scripts.
