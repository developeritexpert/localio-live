# AI database separation, Phase 1

This is a manual runbook. No automatic migration, synchronization or rollback is included.

## Local test gate

Obtain approval before starting any database or writing tests. Start a new MySQL 8 instance in a private directory matching /tmp/localio-ai-XXXXXXXXXX (ten random alphanumeric characters, mode 0700). Use no system option files, a freshly initialized data subdirectory, private mysql.sock, PID and log, networking disabled and MySQL X disabled. Never reuse an existing server. The disposable administrator provisions exactly localio_phase1_main_test and localio_phase1_ai_test plus phase1_test@localhost with no password inside the private socket boundary. Grant only SELECT, INSERT, UPDATE, DELETE, CREATE and REFERENCES on these two schemas. Use no global grants for the test account.

Run php tests/ai_database_checks.php --disposable DIRECTORY only after verification. It creates fixture tables in both empty schemas. It uses Capsule, one default mysql connection and an independent PDO client exclusively to simulate contention. No app boot, deployment configuration, real provider, mailer, scheduler or existing queue storage is required. Run each suite on fresh resources. Shut down only the private instance and dispose of only its verified temporary directory.

Also run tests/batch_export_checks.php and tests/import_resource_checks.php separately with AI_DB_DATABASE absent using their private SQLite fixtures. Keep outbound traffic blocked. Cover these additional acceptance cases in the isolated sandbox before any release.

- Use isolated configuration/cache paths with an empty environment directory and fake credentials. Compare uncached and cached database.ai_database for absent, empty and split values. Verify effective default mysql, empty table prefix and distinct exact target name. Test malformed values and missing grants. Never use the project's live cache paths.
- Exercise the real manual create/export, JSON and ZIP paths with synthetic batches, duplicate results and competing submissions. Verify ownership, prompt IDs, both SVG upload routes, progress, deletes, review moderation linkage and repeat prevention. Fake provider responses, mail and notifications. Never run pending production tasks. Confirm the main-only decoy ID fails validation in split mode.
- Compare query counts and SQL timings for identical inputs. Force failures during result application and inspect both schemas. MyISAM and caught field errors can leave partial writes even with a successful transaction.

## Cutover prerequisites

1. Confirm target capacity, same server, grants, actual engine types, triggers, incoming and outgoing constraints, table definitions, charset/collation and migration ledger. Verify existing historical migrations are complete and no pending deploy migration targets the wrong schema. Keep historical files unchanged. New installs build the main schema in legacy mode first. Future schema changes need explicit target-aware metadata checks. Laravel 10 schema inspection uses the default database.
2. Deploy compatible code first with AI_DB_DATABASE absent. Keep this release for recovery. Prevent overlapping automated deployments. The workflow runs forced migrations before optimization. No migration is needed for this code.
3. Establish an approved write-free window. Block admin writes, polling, deletes, imports, moderation, web callbacks, CLI and external writers. Drain active processing and prevent new starts. Preserve file-backed pending tasks, uploaded archives, remote batch IDs and review mappings. Confirm no writer is active. Avoid unrelated growth within the reported 33 MB remaining space.
4. Take consistent off-server backups of both tables, main data and associated state. Account for nontransactional tables with a coordinated write freeze or appropriate locks. Prove restoration on separate capacity first. Do not stage a second copy in the main database.

## Copy and verify

Copy complete definitions and rows directly to the empty target, jobs before queue. Verify dump destination, references and ON DELETE SET NULL. Preserve primary keys, all payloads, timestamps and next auto-increment values. Compare definitions, constraints, row counts, chunked full-row digests ordered by primary key, orphan checks and known batch-to-review links. No ID-only delta. Restart the frozen copy if any writes raced it.

Only after verification set AI_DB_DATABASE to the approved target and rebuild configuration using the normal release process. Use plain ASCII letters, digits and underscores, 1-64 characters. Avoid Laravel environment literals like null, empty, true and false. Verify the effective cached value and resolved model tables in web and CLI processes, including any long-lived workers. No request-time connectivity fallback exists. Missing configuration selects legacy mode, so gate every deployment on the expected target. Check reads while writes remain frozen. Resume writers gradually only after approval. Reconcile the first commits, pending tasks and review mappings. Monitor both quotas. Retaining the originals does not reclaim space. Removal requires separate approval and a verified recovery plan.

## Rollback

Before any target writes, keep writers frozen, verify original data is authoritative, restore legacy configuration, rebuild cached config and verify every process before reopening. After any target writes, retain split routing and the last compatible release. Never switch to stale originals or an unqualified older binary. For consolidation freeze all writers, back up both current databases and pending state, prove adequate restore capacity with safety margin, restore the complete authoritative tables on separate capacity first, reconcile inserts, updates, deletes and related records, and verify before switching. Obtain extra capacity if necessary. Never drop originals to make room as an initial recovery step.
