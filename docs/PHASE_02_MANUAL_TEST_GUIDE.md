# Phase 2 manual test guide

1. Start Laravel from `backend` on port 8000 and Vite from `frontend` on port 5173.
2. Sign in as an authorized administrator and open `/leads`.
3. Create a lead with source, email, phone, company, and initial note; refresh and verify persistence.
4. Search by lead number, name, email, phone, and company.
5. Open details, assign the lead, change priority/status, record a contact outcome, add a note, and verify history.
6. Try a duplicate email/phone and verify the duplicate response.
7. Archive and restore the lead; confirm it leaves and returns to active results.
8. Export filtered leads and verify only authorized records are present.
9. Test with a Sales Executive and confirm assigned-only visibility.
10. Test at 360, 768, 1024, 1440, and 1920 px.

Do not run destructive migration commands against `crm`.
