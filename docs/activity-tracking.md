# Activity tracking on a single MySQL writer

`ACTIVITY_TRACKING_DRIVER` is independent of the application cache and queue drivers.
Leave the default `redis` on installations with working Redis. There is no automatic
failover or dual write. A temporary outage must not create two competing sets of scores.

## Preflight

Before selecting `mysql`, check the deployed schema on the writer. These statements
return definitions and lock capability only. Run both lock calls in one connection.

```sql
SHOW CREATE TABLE user_activities;
SHOW CREATE TABLE user_interests;
SET @probe = CONCAT('localio_probe_', CONNECTION_ID());
SELECT GET_LOCK(@probe, 0) AS acquired;
SELECT RELEASE_LOCK(@probe) AS released;
```

Both lock results must equal 1. Require one MySQL writer with session affinity and
nonpersistent connections. Both tables must use InnoDB. Require a unique index on
`user_interests(user_id, interest_type, interest_id)` and an index named
`activity_session_window` on `user_activities(session_id, created_at)`. The latter is
explicitly selected to keep duplicate lookups bounded to the recent session window.
Existing migrations alone do not provide this index.

If needed, plan the following schema work separately with a backup, capacity and
locking review. Apply only missing changes. If an equivalent index exists, rename
it instead of creating a redundant one. Resolve any duplicate interest rows before
adding a missing unique key. No automatic migration runs with this change.

```sql
ALTER TABLE user_activities ADD INDEX activity_session_window (session_id, created_at);
ALTER TABLE user_interests ENGINE=InnoDB;
```

If the activity table itself uses a different engine or the unique constraint is
missing, address that separately before proceeding. The application caches the
schema check for five minutes in a single file key per database. An incompatible
schema returns an error without recording. A missing lock capability also prevents
recording. Verify on staging first.

## Cutover and validation

1. Drain old Redis scoring jobs if applicable. Set `ACTIVITY_TRACKING_DRIVER=mysql`
   and rebuild Laravel configuration using the existing deployment workflow.
2. Verify a fresh view gets HTTP 200 with `status=success`, `recorded=true` and
   private, no-store headers. HTTP 200 alone does not prove recording.
3. Replay an identical request within five minutes. Expect `recorded=false` with
   no additional activity row or interest increment. Verify an authenticated click
   and the vendor data for the same business. Check errors and MySQL load.
4. Measure requests per hour and PHP CPU over comparable traffic windows.
   Monitor database growth. Activity records retain their existing retention policy.

MySQL uses the persisted ID values, so numeric and string forms of the same ID
share one duplicate window. The window uses the existing second-resolution
created_at timestamp. Named locks wait up to one second. Contention timeouts return
an error. No server-side retry or background job is added. Existing scoring weights
are retained. Scores accumulate at the column's decimal precision, with a new
accumulation window after 30 days of inactivity. Stored historical interests remain
readable under the existing database read rules. Redis-only unsynced data is not
imported. Switching back to Redis requires reconciling scores first.

## Pause or rollback

`ACTIVITY_TRACKING_DRIVER=off` removes the tracker from newly rendered HTML and
returns a private 503 to residual POSTs. Existing open tabs and previously cached
pages can still send requests until reloaded or expired. This pauses new vendor
views, clicks, engagement, and interest updates. Existing reports and database
interest reads remain available. Use this only as an explicit operational decision.
Rebuild configuration after changing modes. No global cache flush is required.
Changing drivers does not delete stored activity or scores.

