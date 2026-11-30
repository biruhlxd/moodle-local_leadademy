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

## Getting started

1. In the settings, enter the sender name and address, your postal address (shown in every email) and, if you want,
   your own SMTP server.
2. Add contacts by hand, by CSV import, from Moodle users, or with a sign-up form (Forms tab: link to it or embed it).
3. Make a list, then send a campaign to it (Campaigns tab), or build an automation (Automations tab): pick a trigger,
   add steps, try it with the dry run and press Activate. Automations and campaigns run on Moodle's cron.
4. Track sales on the Deals tab and follow-ups on the Tasks tab; the Dashboard sums up the last 30 days.

## For developers

Other plugins can add automation triggers and steps through the `\local_leadademy\hook\automation_types` hook
(register a callback in your plugin's `db/hooks.php`):

- `add_trigger('local_example:invoiced', 'Invoice sent')` adds a trigger to the menu. Let contacts in with
  `\local_leadademy\automation\engine::trigger($contactid, 'local_example:invoiced')`.
- `add_action($action)` adds a step: extend `\local_leadademy\automation\action` (type, name, optional form fields,
  description and `execute($contact, $config)`).
- A step can hold other steps: return branch names from `get_branches()` and pick one in `choose_branch()`. Contacts
  go through that branch's steps, then on to the step after it. The builder shows each branch under its step.

Other hooks:

- `\local_leadademy\hook\contact_conditions`: `add_condition($type, $name, $group, $sql)` adds a condition to
  segments, condition steps and goals. `$sql($value, $prefix)` returns `[sql, params]` about the contact table (`c`).
- `\local_leadademy\hook\transports`: `add_transport($transport)` adds an email service to the "Send through"
  setting: extend `\local_leadademy\campaign\transport` (type, name, `is_ready()`, `send($message)`).
- `\local_leadademy\hook\limits`: `set_max_pipelines()`; `automation_types::set_max_active()` changes how many
  automations can be active.

Timeline entries of type `component:name` (for example from `\local_leadademy\activity::add()`) show the string
`activity_<name>` of that component, and can trigger automations like any other entry.

## Licence

GNU GPL v3 or later.
