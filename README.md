# Leadademy

A CRM inside Moodle: one list of everyone the site deals with (leads, subscribers, customers and learners), the
companies they work for, and a timeline per contact that mixes CRM entries with what the person does in Moodle
(enrolments, completions, grades, badges, certificates).

## Features

- **Contacts and companies** with tags, custom fields, owners, CSV import and export, and a timeline of notes, calls,
  meetings, emails and Moodle activity. Moodle users can become contacts automatically.
- **Lists and segments**: mailing lists people join and leave, and segments built from conditions (tags, lists, fields,
  enrolments, completions, cohorts, inactivity).
- **Sign-up forms** to link or embed, with double opt-in, consent records and a preference page where people manage
  their lists or unsubscribe.
- **Email campaigns** to lists and segments, sent in batches through Moodle's mail or your own SMTP server, with
  templates, open and click tracking, one-click unsubscribe and results per campaign.
- **Automations**: a trigger (contact, email, deal or Moodle events such as enrolment, completion, grades or first
  login; inactivity; a date field) followed by waits, conditions and actions: send an email or message, change tags,
  lists or fields, create an account, enrol, add to a cohort or group, create tasks and deals. Up to 3 active at once.
- **Deals and tasks**: a pipeline with your own stages on a drag-and-drop board, deals linked to courses (optionally
  enrolling the contact when won), and follow-up tasks with a daily digest.
- **Dashboard** with the last 30 days in figures.

## Install

- Requires Moodle 4.5 or later.
- Install into `local/leadademy`.
- Staff with `local/leadademy:view` see **Leadademy** in the primary navigation.
- Site administration > Plugins > Local plugins > Leadademy > Settings: who becomes a contact, the sender, postal
  address, consent and tracking.

## Licence

GNU GPL v3 or later.
