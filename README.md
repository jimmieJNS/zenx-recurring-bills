# zenX Recurring Bills for Zen Books

Encapsulated Zen Cart plugin (admin only). Recurring bill templates that
generate ordinary open Zen Books bills ahead of their due date.

- Fixed or variable/estimated amounts (electric flagged for actual amount)
- Weekly, every 2 weeks, monthly, quarterly, yearly
- Create-ahead window, autopay on/off + method, bank account, category,
  reference prefix, memo
- Idempotent generation (unique template + due date) on admin page load
  or by button; no cron, no money movement, no auto-payment recording
- Pause/edit/delete templates; generated bills are kept
- Recurring tab link + badge injected into Zen Books; audit log entries

Requires Zen Books (JnsChecks) tables. GPL-2.0. See INSTRUCTIONS.md.
