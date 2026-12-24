# Phase 2 permissions

Added permissions: `leads.view`, `leads.view_all`, `leads.create`, `leads.update`, `leads.assign`, `leads.change_status`, `leads.change_priority`, `leads.qualify`, `leads.notes`, `leads.contact_outcomes`, `leads.archive`, `leads.bulk`, `leads.import`, `leads.export`, `leads.override_duplicates`, and `leads.configuration`.

Permissions are seeded idempotently. Organization Admin and Super Admin receive the management set. Sales Executive receives assigned lead capture/update/note/contact permissions. Sales Manager receives management permissions. Other roles receive no lead privileges unless explicitly assigned.
