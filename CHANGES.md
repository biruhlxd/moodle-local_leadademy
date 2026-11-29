# Changes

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
