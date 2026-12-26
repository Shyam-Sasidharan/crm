# Phase 2 accessibility report

Tested on 26 December 2026 with axe-core in Chromium, on real pages with synthetic data. No rule was switched off, and the tests fail on any serious or critical finding.

| Scope | Widths | Result |
|---|---|---|
| Main dashboard, lead list, form, lead dashboard, configuration, import (administrator) | 1440 | No serious or critical finding |
| List, mine, unassigned, archived, form, edit, details, dashboard, configuration, import (manager) | 360, 390, 768, 1024, 1440, 1920 | No serious or critical finding, no sideways scrolling, no console error |
| Quick add and archive dialogs, and details, list and dashboard in dark mode | 390, 1440 | No serious or critical finding |
| Keyboard only: open a dialog, stay inside it, return to the button, search, select a row, open a lead | 1440 | Works, with visible focus |

## Found and fixed in this pass

- Dark mode: primary buttons, badges, menu items and the red button had too little contrast.
- Closing a dialog did not return the keyboard focus to the button that opened it.
- The account button lost its accessible name after its label was removed for a mismatch. It now contains the visible name followed by hidden text.

## Not covered

- A check by a person with a screen reader.
- Safari, Firefox and real phones.
- These automated results are not a WCAG certification.

Screenshots of five pages at each width are in [evidence/phase2](evidence/phase2/).
