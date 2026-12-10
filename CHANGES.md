# Changes

## 1.7.0 (2026-12-10)

- Every page is now drawn from Mustache templates in `templates/`, so themes can override them. PHP pages only gather
  the data and check access (Moodle Marketplace review, issue #10).
- No inline JavaScript left: "select all" on the contacts list and selecting the embed code of a form are AMD modules.
- The deal board and email preview styles moved to `styles.css`.

## 1.6.2 (2026-12-06)

- A won deal no longer adds a manual enrolment for courses the contact is already enrolled in (for example after
  paying for the course).
- Steps added by other plugins can be added from the "Add a step" menu again; their type was cut at the colon.

## 1.6.1 (2026-12-05)

- Moodle user sync no longer fails on MySQL sites whose tables use different collations.

## 1.6.0 (2026-12-05)

- For developers: a contact condition added through the hook contact_conditions can offer choices (such as
  campaigns or forms), each shown as its own menu entry; segments::sql() takes a parameter prefix so a segment can be
  part of another query.
- For developers: other plugins can extend signup forms (hook form_extensions): settings stored in the form's
  options, elements and checks of the public form, fields required only some of the time, and the values kept.

## 1.5.0 (2026-12-03)

- For developers: other plugins can limit which contacts, deals and companies each user sees (hook record_access);
  lists, the deals board, the dashboard, tasks, the CSV export and record pages follow it.

## 1.4.0 (2026-12-02)

- For developers: other plugins can add sections to the contact page and lines to the daily email.
- The daily email also goes to users with nothing but lines from other plugins; its subject counts every line.

## 1.3.0 (2026-12-01)

- For developers: other plugins can extend campaigns (extra settings in the campaign form, emails held back to send
  later, a variant of the content per email, a section on the results page).

## 1.2.0 (2026-11-30)

- For developers: automation steps from other plugins can hold branches of steps; new hooks to add contact
  conditions and email services; other plugins' timeline entries show their own text.
- Steps in branches can be dragged within their branch, and the dry run follows the branch a contact would take.

## 1.1.0 (2026-11-30)

- Wait step: wait until a date and time, so a whole intake goes on together on its start date; contacts who arrive
  later go straight on.
- Enrol step: optional "Access starts" date, so learners can be enrolled when they register and open the course from
  the start date.

## 1.0.0 (2026-11-30)

First stable release.

- Sign-up forms: when an address already belongs to a contact, and on double opt-in forms, consent and list changes
  wait until the person confirms by email; the confirmation page asks for a click, so mail scanners cannot confirm.
- PostgreSQL fixes in the campaign queue and date trigger queries.
- JavaScript built with Moodle's grunt.
- Spacing on Moodle 4.5, which uses Bootstrap 4.
- Tested with PHPUnit on Moodle 4.5, 5.2 and 5.3, and Behat on 5.3; a live email test through SMTP.

## 0.6.0 (2026-11-30)

- Dashboard (now the Leadademy start page): contacts and new ones, form submissions, contacts who became learners,
  emails sent with open and click rates, open and won deals, overdue tasks; recent campaigns, deals closing soon and
  tasks due today.
- Drag and drop: deal cards between stages on the board, and automation steps into a new order (the arrow links stay
  for keyboard use). Two web services back them.
- Custom fields for deals.
- Automation triggers: first login to Moodle, a grade received in a course (graded activities and course totals, also
  on the timeline), a certificate issued by the Certificate tool (tool_certificate).
- Automation step: set a Moodle profile field (city, country, institution, department, phones, address and custom text,
  menu and checkbox fields).
- Behat scenarios for contacts, the dashboard, automations, deals and tasks.

## 0.5.0 (2026-11-30)

- Deals: name, contact, company, owner, value and currency, expected close date and the courses the deal is about. Shown
  as a board (one column per stage, move left or right) or a table, filtered by status and owner; mark won or lost.
- Pipeline with your own stages, probabilities and won/lost stages; a "Sales" pipeline is created on install. Optional
  "enrol when won": the contact is enrolled in the deal's courses. One pipeline in this edition.
- Tasks (to-do, call, email, meeting) for staff, about a contact or a deal, with due dates; My tasks page, overdue
  marking, and a daily message to each person with their tasks due today.
- Contact page: deals and open tasks; log a note, call or meeting on the timeline.
- Automations: deal added, moved to a stage, won and lost as triggers; create a task, create a deal and move a deal as
  steps.
- New capability local/leadademy:managedeals. Default currency setting.
- Automation and task messages now have names in the notification preferences.

## 0.4.0 (2026-11-30)

- Automations: a trigger lets contacts in, then each contact goes through the steps on their own; state is kept in the
  database, so cron gaps and restarts do not lose anyone.
- Triggers: contact added or changed, tag added or removed, joined or left a list, filled in a form, opened or clicked
  an email, unsubscribed, got a Moodle account, enrolled, unenrolled, completed an activity or a course, badge awarded,
  not logged in for N days, N days before or after a date field, and added by staff or another automation.
- Steps: wait (a time, or until a condition with a time-out), condition (leave if not met), send an email, notify the
  owner, send a Moodle message, add or remove a tag or list, set a field, status or owner, create a Moodle account,
  enrol or unenrol (manual enrolment), add to a cohort or group, start another automation.
- Goal: meeting it ends the automation for a contact. Entry once, or every time with a minimum gap.
- Automation emails use the campaign footer, tracking and unsubscribe; they go only to contacts who may get marketing
  email, and at most N per contact per day (setting, default 1). Results per email step.
- Dry run for one contact, and how many a time trigger would let in now. Contacts in each automation, with stop.
- Up to 3 automations active at once. Other plugins can add triggers and actions through a hook.
- New capability local/leadademy:manageautomations (RISK_CONFIG: it can enrol users).

## 0.3.0 (2026-11-30)

- Campaigns: write an email in the editor (or start from a template) with {firstname}, {lastname}, {email}, {company};
  send it to list subscribers, optionally narrowed by a segment; preview, test email, send now or schedule; stop or
  duplicate.
- Sending in batches of 200 by cron, through Moodle's mail settings or a separate SMTP server, with an optional hourly
  limit. People who unsubscribed or were archived after the queue was built are skipped.
- Every email gets a footer with the postal address, a preferences link and an unsubscribe link, and List-Unsubscribe
  headers with one-click unsubscribe (RFC 8058).
- "Only email contacts who agreed" (on by default): campaigns go only to contacts with recorded consent. Imports now
  record consent from the import's consent box.
- Open and click tracking with signed links (can be turned off). Results: sent, opened, clicked, unsubscribed, failed,
  enrolled in a course since, and clicks per link. Sends, opens and clicks appear on the contact's timeline.
- New capability local/leadademy:managecampaigns.
- Staff (site admins and users with a site-wide role) are no longer made contacts by user sync unless "Include staff"
  is on.

## 0.2.0 (2026-11-30)

- Signup forms: choose the fields, lists and tags; double opt-in by email; consent checkbox whose text is kept;
  thank-you text or a redirect; link or iframe embed; hidden honeypot field and a limit of 20 forms per hour per IP.
- A known email only fills in what the contact is missing, so nobody can change someone else's details.
- Consent history per contact (who agreed to what, when, how), shown on the contact page.
- Preference page from a signed link: choose lists or unsubscribe from all; no login.
- Segments: saved filters on contact data (status, tags, lists, company, custom fields, consent, date added) and Moodle
  data (account, enrolled, completed, cohort, inactive for N days), matching all or any, with "is not". The contacts
  list filters by segment.

## 0.1.0 (2026-11-29)

- Contacts with status, owner, company, tags, lists and custom fields.
- Companies, mailing lists (unsubscribes are kept), tags, custom fields for contacts and companies.
- Timeline per contact: CRM changes, notes, and Moodle enrolments, completions and badges.
- Moodle users become contacts (setting), linked by email; name and email changes are copied.
- CSV import (skip or update existing contacts, add to a list and tag) and CSV export of any filtered view.
- Privacy provider.
