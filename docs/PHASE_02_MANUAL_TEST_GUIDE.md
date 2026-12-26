# Phase 2 manual acceptance checklist

For the owner. Use the isolated test system for anything that adds or changes test data, so that `crm` stays clean. The runbook explains how to start it. In your own CRM at http://localhost:5173, make only changes you want to keep.

- [ ] Sign in and out. The company name and dashboard are right. A page without permission is refused.
- [ ] Add a lead with the full form and with quick add. Edit it. Try the same phone number again and see the duplicate warning.
- [ ] Assign, reassign and unassign. The previous person can no longer open the lead.
- [ ] Change status, priority, score, requirement, budget and dates. Record a contact attempt.
- [ ] Add and edit a note. Archive the lead and restore it.
- [ ] Search, combine filters, reload, go back, sort, change page, clear.
- [ ] Change several leads at once and read the result. Export the selection.
- [ ] Import a CSV and an XLSX file. Review the columns, confirm, and open the history.
- [ ] Import a real Meta Lead Ads download in the test system. Only made-up files were tested so far.
- [ ] Edit a source, status, interest and reason.
- [ ] Compare the lead dashboard and staff figures with leads you know.
- [ ] Use a phone, the keyboard alone, and dark mode.
- [ ] Phase 1 pages still work: settings, profile, users, roles, audit log.
- [ ] Read the requirement matrix, the performance report and the open points in the sign-off.
- [ ] Say explicitly that Phase 2 is approved for continued local development.

Do not run `migrate:fresh`, `migrate:reset` or `db:wipe` against `crm`.
