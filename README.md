# VECOS for Moodle (local_vecos)

Send a Moodle course to [VECOS](https://start.vecos.us) without downloading and uploading a backup file, and bring the version you
prepared in VECOS back into Moodle as a new course.

VECOS turns a course into immersive learning situations. Until now, a teacher had to make a course backup in Moodle, download it and
upload it to VECOS. With this plugin, the teacher does it from the course itself.

## Features

- **Link my VECOS account.** Each teacher links their own VECOS account once, by confirming a short code on VECOS (OAuth 2.0 device
  authorization grant, RFC 8628). No VECOS password ever enters Moodle. The plugin keeps only the refresh token, encrypted with
  Moodle's encryption API. A teacher can unlink at any time.
- **Send to VECOS.** In a background task, Moodle makes a backup of the course without any personal data (no users, enrolments,
  grades, logs, comments or badges) and sends only its structure (the course, sections and activity descriptions). VECOS then asks
  for the files it needs, and only those are sent. Each sending makes a new import in VECOS; nothing is merged.
- **Bring my version back.** The version prepared in VECOS is restored as a **new** course in a category the teacher chooses. The
  original course is never changed. Texts keep their formatting when possible; what cannot be placed automatically is listed for the
  teacher.
- **Courses created in VECOS.** A course written in VECOS (with its assistant, Léa) comes into Moodle as a **new** course in a
  category the teacher chooses: one section and one Page per lesson, self-check questions in the page with the answer folded. VECOS
  makes the backup without any personal data; nothing existing changes.
- **Transfer log** for the site administrator.

- **Courses sent from VECOS (off by default).** On a site run with VECOS, the setting *Accept courses sent from VECOS* lets the VECOS
  service account (capability `local/vecos:receive`, web service *VECOS sends*) ask for a version of a linked teacher. The plugin
  fetches it with the teacher's own link and makes a new course where the teacher is editing teacher. Other sites keep the usual
  direction: Moodle pulls, VECOS never asks.

## Requirements

- Moodle 4.5 (LTS) or later. Tested with Moodle 4.5 and 5.3, on PostgreSQL and MySQL.
- A VECOS account for each teacher who uses the plugin.
- Moodle cron must run: sendings and restores are background (ad hoc) tasks.
- The Moodle server must be able to reach the VECOS address (HTTPS, by default `https://start.vecos.us`).

## Installation

1. Install the plugin from the ZIP package (*Site administration > Plugins > Install plugins*), or copy the `vecos` folder into
   `local/vecos` and visit *Site administration > Notifications*.
2. Optional: check the settings in *Site administration > Plugins > Local plugins > VECOS for Moodle* (the VECOS address and the
   global switch).

No other step is needed: there is no API key to set. Each teacher links their own account from their course.

## Use

In a course, open *More > VECOS* (or the *VECOS* entry of the course navigation):

1. *Link my VECOS account*, then confirm the code on VECOS.
2. *Send to VECOS*. The page updates by itself; when the sending is done, *Open in VECOS* opens the course there.
3. Once a version is ready in VECOS, choose it under *Bring my version back*, choose a category, then *Bring back as a new course*.
4. To bring in a course created in VECOS, choose it under *Courses created in VECOS*, choose a category, then *Bring back as a new
   course*.

## Capabilities

- `local/vecos:send` (course): link an account, send the course, bring a version back and bring in courses created in VECOS. Given by default to editing teachers and
  managers.
- Bringing a version back, or a course created in VECOS, also needs `moodle/course:create` and `moodle/restore:restorecourse` in the target category. Editing
  teachers usually do not have them: ask a manager, or give them in a category.

## Personal data

Stored in Moodle:

- `local_vecos_link`: for each teacher who linked an account, the VECOS account identifier and display name, and the encrypted
  refresh token.
- `local_vecos_transfer`: the log of sendings and restores (course, teacher, status, dates).

Sent to VECOS, on behalf of the linked VECOS account: the course structure and the teacher's files, the address of the Moodle site
and the course id. **No personal data of students or other users is sent.** The privacy API is implemented (export and deletion).

## Command line

```
php local/vecos/cli/link.php --username=<username>
php local/vecos/cli/send.php --username=<username> --course=<id>
php local/vecos/cli/send.php --username=<username> --course=<id> --restore=<VECOS course>/<version> --category=<id>
```

## Reporting a problem

Bug tracker: https://start.vecos.us/moodle/anomalies (public, no account needed). Please do not paste passwords, tokens or
student data in a report. A security issue is never published: tick *This is a security issue* in the form and leave your email
address, the VECOS team answers privately.

## License

2026 Valutec. This plugin is free software: you can redistribute it and/or modify it under the terms of the GNU General Public
License as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later version. See
the LICENSE file.
