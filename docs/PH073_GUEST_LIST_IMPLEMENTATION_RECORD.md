# PH073 — Guest List implementation record

This record completes the existing Guest List on the Performance Ticketing page. It does not open a new phase and does not add a decision. Authority remains PH073 Decisions 310–313, PH072 Decisions 305–309, and PH074 Decisions 314–317.

Status: deployed to Cloud Studio. Production release `84608155` is commit `1f56c973521129237e930c0642ab926817c4ed1a`, activated 2026-12-02 09:35:53 UTC. No production schema change. No production guest rows were created.

## Original defect

A director could add and remove a guest from Ticketing, and Door could check that guest in, but the page did not manage a party the way the door does.

- The form asked for a total `quantity`. Entering three stored three admissions, not a named guest plus three additional admissions.
- There was no edit action. A wrong name, contact, note, or party size could not be corrected without removing the row.
- Notes were stored and not shown.
- A guest failure was flashed as a ticketing failure.
- Removal did not hold the ticketing configuration, guest, and check-in rows in the same transaction, so a check-in could race a delete.

## Root cause

`guest_list_entries.quantity` was already the canonical total, including the named guest. The Ticketing form sent that column directly, and the controller only created or deleted the row. Check-in already summed `check_ins.quantity` against that total. The missing piece was a party-size input and an update that changes only the unarrived remainder.

## Existing functionality kept

- `GuestListEntry` stays the guest. `quantity` stays the total admissions. There is no second guest model and no cancelled status.
- `PerformanceCapacityService` already sums guest quantity with confirmed tickets and claimed promotional allocations. Unused complimentary and promotional caps do not consume seats. Check-in does not release a seat.
- Complimentary admissions still create no `TicketOrder`, no `Ticket`, and no Stripe identifier. Paid revenue stays on orders whose payment status is `paid`. Manual admissions stay channel `manual`, status `confirmed`, payment `not_applicable`.
- Door still resolves a ticket, guest, or promotional public id for the same performance, and still records each arrival as its own `CheckIn`.
- Routes stay behind `auth` and `studio.director`.

## Implementation

The Ticketing form posts `additional_guests` from 0 to 19. The server stores `quantity = additional_guests + 1`. An existing caller may still post `quantity` from 1 to 20. Sending both is rejected.

`PerformanceAttendanceService::updateGuest` locks the ticketing configuration and the guest, rejects a duplicate email on that performance, and rejects a quantity below the admissions already checked in. An increase is checked as the positive difference only, so the current allocation is not counted twice. `removeGuest` uses the same locks and refuses a guest who already has an arrival. Both actions write the existing ticketing audit.

The guest row shows the party label, total admissions, checked-in count, remaining count, category, email, and notes. After any arrival, the page explains that the allocation cannot be removed or reduced below the checked-in count. Door shows the same party label.

## Architectural compliance

Performance remains the canonical occurrence. Guest List is a Cloud-only ticketing capability of that Performance. Order status, payment status, and check-in stay separate. No Gig or Event aggregate was added. Live Stage does not load these tables, so CCMM parity does not apply.

## Database impact

No migration, no production DDL, and no data change. The existing `guest_list_entries` and `check_ins` tables already store the party total and each arrival. Laravel migrations were not run against the live production Cloud Database (`pr-esbdata-68105.db.on-forge.com` / `defaultdb`). The isolated browser check used a throwaway SQLite file, which was deleted after verification.

## Security

Director routes and form requests still authorise the signed-in director. Guest update and delete use scoped bindings, so a guest id from another performance is not found. Door lookup is filtered by the current performance. Invalid party sizes are rejected by the form request. Duplicate email checks stay inside the locked transaction and are case-insensitive. Guest email is rendered on the director Ticketing and Door pages, not on a public endpoint. Completed check-ins cannot be erased by a later edit or removal.

## Capacity

A named guest plus three additional admissions stores quantity 4 and reduces remaining capacity by 4. Editing that party down releases the difference. Removing an unused allocation releases its whole quantity. A further allocation that would pass venue capacity or the complimentary allocation is rejected. Guests are not added to paid tickets, manual admissions, or promotional claims.

PostgreSQL takes `lockForUpdate` on the ticketing configuration row before the capacity recount. SQLite drops `FOR UPDATE`, so the SQLite suite cannot show the row lock. The PostgreSQL evidence is in the assurance section below.

## Door

The same performance's Door page lists the guest with the party label and the arrived and remaining counts. Two of four can be checked in, then the remaining two. A later check-in of the same guest code is refused and the arrived count stays at four. The Ticketing page then shows four checked in and none still to arrive, and it no longer offers removal.

## Automated tests

`StudioPerformanceTicketingTest` after this change: 31 tests, 507 assertions, passed. That includes the previous ticketing coverage plus party create/edit/remove, capacity and check-in protection, performance isolation, unauthorised rejection, invalid input, and complimentary treatment.

Full `server` suite, run against SQLite memory before the temporary local verification route was removed: 521 tests, 452 passed, 19 failed. Those 19 do not touch guest routes:

- `StudioLibraryChartPermissionsTest::test_normalize_command_sets_traversable_directory_permissions`
- `PortalAuthenticationTest` onboarding and username tests (`test_onboarding_submit_does_not_require_human_verification`, `test_onboarding_completes_and_persists_through_login_cycle`, `test_onboarding_requires_valid_invite`, `test_onboarding_creates_person_user_and_links_them`, `test_username_is_lowercase_normalized_on_registration`, `test_username_login_is_case_insensitive`, `test_duplicate_usernames_differing_only_by_case_are_rejected`, `test_password_is_hashed_and_raw_password_is_never_stored`, `test_person_does_not_store_login_credentials`, `test_primary_and_additional_instruments_are_persisted`, `test_shared_invite_can_create_multiple_acceptances`, `test_onboarding_completion_redirects_to_login_not_studio`, `test_instrument_reference_catalog_exists_without_seeders`, `test_onboarding_username_check_rejects_get_requests`, `test_onboarding_username_check_route_is_not_invite_token_show`)
- `PortalStudioHomeTest::test_studio_hero_renders_primary_actions`
- `StudioShowsTest::test_no_delete_route_exists_for_shows`
- `VerifyPortalSchemaTest::test_verify_portal_schema_passes_after_migrations`

No baseline full-suite run was captured before the guest-list edit. These failures are outside ticketing and were not weakened. The ticketing file was re-run after the verification route was removed and still passed.

## Browser verification

Verified on `http://127.0.0.1:8765` with `APP_ENV=local` and a throwaway SQLite database. Production configuration was not used. The performance was "Guest List Verification" at "Verification Venue" on 20 December 2026, venue capacity 30, complimentary allocation 20. Names and the contact address were fictional.

- A named guest with three additional admissions persisted after reload as "Plus three · 4 admissions". Capacity read venue 30, paid 0, manual 0, guest/complimentary 4, promo 0, total allocated 4, checked in 0, not yet arrived 4, remaining 26. Orders stayed empty.
- A second unused guest with one additional admission raised guest/complimentary to 6 and remaining capacity to 24. Editing that guest to no additional admissions left 1 admission, guest/complimentary 5, remaining 25. Removing that guest restored guest/complimentary 4 and remaining 26. The first guest stayed at 4.
- Door listed the first guest. Checking in 2 left 2. Checking in the remaining 2 showed 4 of 4 arrived. Submitting the same guest code again showed "Already checked in" and left the counts at 4 and 0.
- Ticketing then showed checked in 4, not yet arrived 0, paid tickets 0, no orders, and the note that recorded arrivals cannot be removed or reduced below 4.
- At a 390 by 844 viewport the guest list, party line, and edit fields remained readable.

The temporary local login route used only for that session was removed before commit. The SQLite file and seed script were deleted.

## Final assurance

Compared in clean worktrees, with the same PHPUnit SQLite memory configuration:

| Commit | Tests | Passed | Assertion failures | Errors | Skipped |
|--------|------:|-------:|-------------------:|-------:|--------:|
| `4c602b3` | 517 | 443 | 23 | 50 | 1 |
| `3c4954b` | 521 | 449 | 22 | 49 | 1 |

The four added tests are the guest-list tests, and all four passed. No guest-list test fails at `3c4954b`. The earlier report of 521 tests, 452 passed and 19 failed left 50 uncounted. Those 50 are the errors plus the one skipped test (`CcmmFreshMigrateTest`, which requires PostgreSQL). 452 + 19 + 50 = 521. The clean worktree counts differ by a few filesystem-dependent tests. Isolated re-runs of those tests pass at both commits. They are not in the guest-list diff.

PostgreSQL 16.4 was started only on `127.0.0.1:54329`, database `guest_assure`. The production host was not used. Two operating-system processes, each with its own connection, overlapped on all 20 trials of each race:

- Two new guest allocations for the last seat: one succeeded, seats held stayed at 1.
- A guest allocation against a confirmed paid public order that locks `performance_ticketing_configurations` the same way the website payment confirmation does: one succeeded, seats held stayed at 1.
- Two existing guests each increasing by one admission, with one seat left: one succeeded, seats held stayed at 3.
- Removal against a Door check-in, and a quantity reduction against a check-in of the whole party: the arrived count never exceeded the stored quantity, and a removed guest left no check-in.

The first PostgreSQL run found a defect. `lockForUpdate()` on `SUM(quantity)` is rejected by PostgreSQL (`FOR UPDATE is not allowed with aggregate functions`). SQLite drops `FOR UPDATE`, so the suite did not see it. Guest edit, guest removal, and party check-in therefore failed on PostgreSQL. The correction reads and locks the check-in rows, then sums them in PHP. The same races then passed, and `StudioPerformanceTicketingTest` passed again: 31 tests, 507 assertions.

Committed Decision 311 is the authority for schema parity: ticketing tables are not shared ESB entities, Live Stage does not load them, and CCMM parity does not apply. PH074 is present only as uncommitted working-tree text. The implementation record depends on that uncommitted decision for the production-database rule. Those governance edits were not committed.

## Production verification

Pushing `1f56c97` to `main` deployed through the existing Forge workflow. Release `84608155` is that commit. The previous release remains `84604680` (`3c4954b`).

Before and after activation, the production `migrations` table was 109 rows with sha256 `abf9fc661a680f59a1ed22e6007cd2f129a3c85df2a28a74fb173d626a610ac4`. `migrate:status` reported no pending migrations. The deploy invokes `cloud:stabilise --mark-migrations` and `migrate --force`; neither wrote a row. The untracked Phase 2 migration is not in the release. `guest_list_entries` stayed at 0.

`https://band.edandtheshadowboys.com/` returned 200 and included the login form. No production log error was recorded at activation. For an existing performance with ticketing enabled, the Ticketing page returned 200 and included the guest list, the additional-guests field, and the add-guest form. Door returned 200 and included the check-in form. No guest was added and no arrival was recorded.

## Outstanding

- Adding a guest issues one complimentary ticket per admission and emails the same view and download links used for any other ticket. The public ticket page supplies the phone layout, branding, and scannable code. Those tickets are not paid revenue and are not counted twice against capacity.
- The untracked Phase 2 migration remains outside this change and must not be executed against production.
- Decision 315 wording is awaiting approval and is not part of this release.

## Deployment and rollback

Rollback, if authorised, is to point `current` at release `84604680` (`3c4954b`) without running `esbconsole-release-build.sh`. That release does not contain the PostgreSQL lock correction. There is no guest-list schema change to reverse.
