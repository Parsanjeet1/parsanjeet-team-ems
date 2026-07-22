PARSANJEET TEAM EMS — TWO BUG FIXES
==================================================================

Only the two things you reported were changed. Nothing else was
touched. Verified with 129 automated tests running the real page in
a headless browser (35 new + 94 existing regression tests) — all green.

------------------------------------------------------------
1) ADMIN NO LONGER HAS ATTENDANCE OF THEIR OWN
------------------------------------------------------------
You're right — the boss shouldn't be punching a clock. Removed
everywhere, cleanly:

  • The sidebar punch bar is GONE for admin (employees keep it).
  • Punch In / Punch Out are blocked for admin even if triggered
    another way — they get a friendly "Attendance is for the team"
    message instead.
  • The Attendance page for admin is now purely a TEAM view:
      - The employee picker lists ONLY employees — the admin no
        longer appears in it at all.
      - It defaults to the first employee, never to the admin.
      - The admin's own punch card no longer shows on the page.
      - Header now reads "Team attendance — viewing <name>".
  • The admin cannot open or save an attendance record against
    themself (blocked even if the form is tampered with).
  • 📗 Download calendar for admin now exports EMPLOYEES ONLY —
    the admin is excluded from both the Summary sheet and the
    per-person sheets.
  • If there are no employees yet, the page shows a clean
    "No team members yet" state instead of breaking.
  • The Attendance nav item stays for admin — they can still
    review and download everyone's attendance, exactly as you asked.

Employees are completely unaffected: punch bar, punch in/out,
manual entry, leave, calendar and their own export all work as before.

------------------------------------------------------------
2) SIDEBAR MENU NOW SCROLLS (the stuck menu bug)
------------------------------------------------------------
Found the cause: the sidebar was `height:100vh` with `display:flex`
but had NO overflow handling anywhere. With the admin's 12 menu
items (~480px) plus the logo, attendance bar and profile box, the
menu totals ~735px — taller than a normal laptop screen. The items
couldn't shrink, so they simply spilled off-screen with no way to
reach them.

Fixed properly with the correct flex-column scroll pattern:
  • The sidebar now contains its overflow.
  • The MENU LIST itself is the scroll region (flex:1 1 auto +
    min-height:0 + overflow-y:auto). The `min-height:0` is the
    critical part — without it a flex child refuses to shrink and
    scrolling silently never works.
  • The logo, attendance bar and profile box stay pinned, so only
    the menu scrolls between them.
  • Added a slim, unobtrusive scrollbar styled for the dark
    sidebar (and thin scrollbars on Firefox).
  • The leftover spacer no longer competes for the space.

Result: every menu item is reachable on any screen size, the menu
scrolls smoothly, and the profile box stays put at the bottom.
Works the same on the mobile slide-out sidebar.

------------------------------------------------------------
EVERYTHING ELSE UNCHANGED
------------------------------------------------------------
HR Performance (scorecards, ratings, rewards, 5-sheet Excel), the
Goal Planner and its permissions, profile photos, 1-hour Daily Task
Update, the overdue fix, Top Priorities from Tasks, Add Task with
type + top priority, voice modes, recurring tasks, lunch/tea breaks,
secure ai.php backend, live sync, chat, analytics, Excel export and
reviews — all intact and re-tested for regressions.

------------------------------------------------------------
UPLOAD
------------------------------------------------------------
Upload the whole folder (keep data/ inside), or just replace
index.html to keep your existing data.

TEST CHECKLIST
  1. Log in as ADMIN → the sidebar has NO punch bar.
  2. Admin → Attendance → the picker shows only employees, no punch
     card, header says "Team attendance".
  3. Admin → 📗 Download calendar → the admin is not in the workbook.
  4. Shrink the browser window → the sidebar menu scrolls smoothly
     and every item is reachable; the profile box stays at the bottom.
  5. Log in as an EMPLOYEE → punch bar is back, punch in/out works,
     manual entry and leave still work.

Version: parsanjeet-team-ems-v5.1-sidebar-scroll-admin-att
