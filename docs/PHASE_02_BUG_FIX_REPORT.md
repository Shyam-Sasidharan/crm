# Phase 2 defect log

Defects confirmed and repaired during the closure work of 26 December 2026. Each was confirmed by a request, a test or a reading of the code before the repair, and is covered by the retest named in the last column. No critical or high defect is open.

| ID | Severity | Defect and cause | Repair | Retest |
|---|---|---|---|---|
| B01 | Critical | An import mapping could name any lead column, so a file could write `organization_id` and move leads to another organization | Fixed list of allowed fields | `test_mapping_cannot_write_protected_fields` |
| B02 | High | The general edit accepted status, priority and similar fields, bypassing their permissions, history and audit | Those fields are refused in a general edit | `test_full_lead_round_trips_and_edit_keeps_dedicated_fields_protected` |
| B03 | High | The duplicate check returned leads hidden from the person, because its phone condition stood outside the visibility rule | Hidden matches are only counted | Scenario 15 |
| B04 | High | Duplicates were created without a warning | 409 answer, dialog, override with permission and reason | Scenarios 15, 16 |
| B05 | High | Adding and editing sources, statuses, interests and reasons failed | Controller rewritten | Scenarios 31 to 33 |
| B06 | High | A lead could not be unassigned | Supported, with history | Scenario 7 |
| B07 | High | Exports ignored the filters | Export uses the list query | Scenarios 28, 29 |
| B08 | High | New organizations had no sources or statuses, so they could not add a lead | Defaults are created with the organization | `test_new_organizations_are_ready_for_leads` |
| B09 | High | Meta campaign details were dropped on import | Stored as attribution and shown on the lead | Scenario 25 |
| B10 | High | Browser tests could run against any address | They stop before signing in unless the live server reports `crm_e2e_testing` | `IsolatedDatabaseTest`, refusal tried by hand |
| B11 | High | No screen for editing, restoring, quick add, paging or import history | Screens built | Scenarios 4, 5, 18, 27, 30 |
| B12 | Medium | Notes could not be edited | Added, for the author or a person who sees all leads | Scenario 14 |
| B13 | Medium | Date filters used UTC days | Organization time zone | `test_filters_combine_and_use_the_organization_timezone` |
| B14 | Medium | Priority sorted alphabetically | Sorted low to urgent | Scenario 18 |
| B15 | Medium | Archived leads could be changed through the API | Refused until restored | `test_archived_leads_cannot_be_changed_until_restored` |
| B16 | Medium | A budget with only a maximum, or only a completion date, was refused in the qualification form, and changing one end was not checked against the stored other end | One shared check on the combined values | `test_priority_qualification_and_contact_outcomes_persist` |
| B17 | Medium | Typed qualification values were lost when another action refreshed the lead | The form follows its own values only | Unit test "keeps typed qualification values" |
| B18 | Medium | Dark mode contrast too low on buttons, badges and menu | Colours corrected | responsive.spec.ts |
| B19 | Medium | Keyboard focus was lost after closing a dialog | Focus returns to the opening button | Keyboard test |
| B20 | Low | The account button had no fixed accessible name after an earlier label change | Hidden text added | phase1.spec.ts |
| B21 | Medium | The benchmark used unrealistic data and did not call the API | Rewritten | benchmark.json |

The 40 backend tests that passed before this work did not cover these cases.
