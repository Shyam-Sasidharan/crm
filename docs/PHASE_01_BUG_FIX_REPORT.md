# Phase 1 bug-fix report

| Defect | Resolution | Verification |
|---|---|---|
| Laravel `db:show` queried missing MariaDB `performance_schema.session_status` | MySQL connection override uses MariaDB-compatible status source; inspection command scopes schema | `db:show --counts` succeeds |
| Dashboard crashed through Radix `Slot` child handling | Fixed `Button asChild` to pass one child | Frontend regression + browser smoke |
| Role relationship resolved against Sanctum provider-less guard | Explicit CRM `User` model relationship | RBAC tests |
| Global roles could duplicate because nullable scope keys compare distinct | Stored `COALESCE(organization_id,0)` scope key and unique index | Duplicate-role regression test |
| Avatar upload returned “image required” | Removed global JSON content type; upload sends FormData | Avatar integration test |
| Avatar limit was 2 MB | Increased server validation to 5120 KB (5 MB) | Upload validation test |
| Authenticated shell showed Laravel/app setting | Branding derives organization name; misleading Settings control removed | Frontend typecheck/build and browser smoke |
| General user update could bypass status permission | Dedicated status authorization and final-admin safeguards | User-management tests |

