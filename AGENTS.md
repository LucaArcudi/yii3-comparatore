# Project Instructions for Codex

This Yii3 application is built on the project template and includes the
Energy module, CI/CD, database migrations, monitoring, deployment scripts,
and production runbooks. These rules define how Codex works on this repository.

## Operating Rules

- Requests are made directly in the Codex conversation. A GitHub issue or a
  separate analysis document is not required.
- For a new task, check `git status --short --branch`, run
  `git fetch origin main` and create a dedicated branch with
  `git switch --no-track -c <branch> origin/main`. Verify with `git branch -vv`
  that the new branch has no upstream. Use `origin/main` only as the base.
- Continue related work on its existing branch. Preserve local changes and
  leave publishing and upstream setup to the owner. The owner's first push
  can set the matching remote branch with `git push -u origin <branch>`.
  Never push directly to `main` or force-push.
- Keep changes small, focused, and reviewable.
- Do not delegate work to other agents unless the owner explicitly asks for
  it.
- Read the existing code before editing and follow local patterns.
- Prefer existing Yii3 services, shared widgets, module domain classes, and
  DI conventions over new architecture.
- Do not modify production secrets, deploy credentials, or environment files
  containing real values.
- Do not run destructive database, filesystem, or Git commands without explicit
  approval.
- Do not weaken CI, static analysis, security scans, or test coverage to make a
  change pass.

## Before Proposing or Implementing a Domain

- Read the closest existing feature before designing the solution. Use
  `src/Mes/Task/` as the reference. Trace the relevant action through its
  policy, input or filter, data access, view and tests. Check the actual
  schema, permissions, module routes and DI definitions.
- Identify the owning module, the domain to extend, what must survive a
  request and what can be derived. In a plan, name the existing examples
  you will follow and the concrete reason for any departure.
- Deliver small, testable increments. When a feature needs persistent data,
  include MySQL tables, typed entities and data access in the first increment.
  Avoid temporary file or in-memory stores that would have to be replaced.
  Compute derived results on demand unless the use case requires a record.

## Project Structure

A module groups related business domains. `Core` contains users, RBAC,
notifications, audit logs and error pages. `Mes` is the reference business
module and `Task` is a domain inside it. Keep each domain in one vertical slice
under `src/<Module>/<Domain>/`. Extend the closest domain when it owns the
behavior. A new table, screen or command alone does not require a new module.

Module layout (e.g. `src/Core/`, `src/Mes/`):

- Place data classes in `src/<Module>/<Domain>/`. Follow the naming in
  `src/Mes/Task/`, such as `TaskEntity.php` and `TaskReader.php`.
- Use one invokable class per web action under
  `src/<Module>/<Domain>/Actions/`. Actions that render views set
  `withViewPath('@src/<Module>/<Domain>/views')` on the view renderer.
- Views belong under `src/<Module>/<Domain>/views/`.
- Put domain commands in `src/<Module>/<Domain>/Commands/` and register them
  in `config/console/commands.php` as for `user:create`.
- Routes belong in `src/<Module>/routes.php` (array of `Route`/`Group`),
  DI definitions in `src/<Module>/di.php`; both are auto-discovered by
  `config/common/routes.php` and `config/common/di/modules.php`.

Shared infrastructure (`src/Shared/`):

- Data primitives under `src/Shared/Data/` (`BaseEntity`, `InputValue`,
  `AccessPolicyInterface`, ownership scopes).
- Cross-module services under `src/Shared/Services/` (authorization, mail,
  web action support).
- HTTP middleware under `src/Shared/Middleware/`.
- Params objects under `src/Shared/Params/`, console command skeletons under
  `src/Shared/Commands/`, layouts/translations/emails under `src/Shared/resources/`.
- Reusable UI belongs under `src/Shared/Widgets/`.
- Navigation is declared in `src/Shared/Navigation/NavigationProvider.php`.
- Dashboard components are declared in `src/Shared/Dashboard/`.
- Runtime visibility for menu items and dashboard components must go through a
  `policyClass` whose `canAccess()` method is the single source of truth.

## Domain Implementation

Follow the responsibilities in `src/Mes/Task/`. Implement only the parts
needed for the requested operations. A read-only screen needs no write form.

- **Entity** holds typed state and business rules. Follow `TaskEntity` and
  extend `BaseEntity` for records with audit fields. Keep SQL and persistence
  methods out of entities. Do not introduce Yii2-style ActiveRecord models.
- **Input** normalizes and validates incoming data, then maps it to an entity.
  For forms, follow `TaskInput::fill()`, its `yiisoft/validator` rules and
  `toTask()`. Match lengths, ranges and nullability to the schema.
- **Repository** loads entities for changes and persists them via
  `yiisoft/db`. Map PHP `camelCase` properties to SQL `snake_case` columns
  explicitly. Follow `TaskRepository` for creation and update metadata and
  `EntityLogRepository` for CRUD audit logs. Use a transaction for writes
  that must succeed together.
- **Filter** validates list parameters. **Reader** builds parameterized
  queries for lists and details. Follow `TaskReader::getIndex()` and
  `getView()`. Select the required columns. For lists, use `QueryDataReader`
  with allowed sort fields and database pagination.
- **Policy** checks permissions through `AuthorizationService`. Enforce the
  relevant check in each protected action, including direct detail URLs.
  Where ownership matters, apply a **Scope** like `TaskScope` to both list
  and detail queries for `VIEW_ALL` and `VIEW_OWN`.
- **Presenter** formats values for the UI. Reuse shared `Grid`, `Detail`,
  `FilterModal` and form widgets. Reuse `Translate::t()` for UI text and
  `WebActionService` for navigation and responses. Preserve filters, sorting
  and pagination on return. Include only the requested display modes.
- Keep actions and commands thin. Put multi-step business operations in a
  clearly named class in the owning domain. Keep queries out of views and
  business rules out of templates. Use strict types, constructor injection
  and explicit names. Prefer short methods a maintainer can follow from
  input to result. Avoid generic wrappers, extra layers and interfaces with
  no concrete use. Move code to `src/Shared/` when multiple domains need it.

### Energy in this application

- `Energy` is one module. `Catalog`, `Offer` and `ImportLog` are domains.
  `Inspection` compares editions and `MarketPrice` owns the PUN history.
  `Tariff` imports the daily electricity parameters with `energy:import-tariffs`.
  Use the selected edition in an offer and the newer edition for both sides
  of an impact simulation. Keep supplier amounts separate from published
  rates. When the Portal omits PD or PPE, use the ARERA workbook for the
  edition’s quarter. Keep the source per parameter, retry incomplete dates
  and never carry prices across quarters. See the Energy guide for offline imports.
  Keep versions and prices under `src/Energy/Offer/`. Use
  `src/Energy/Catalog/CatalogImporter.php` as the reference for operations
  spanning domains. Keep `energy:import` incremental and safe to rerun, with
  a log for each attempt. Use the same command for daily host cron jobs.
- Read [the Energy guide](docs/energy-import.md) before changing history.
  Match offers by `COD_OFFERTA` as a string, retain decimal precision and
  distinguish catalog presence from commercial validity. A version includes
  its opening edition and excludes its closing edition. Calculate comparisons
  from stored versions on demand. Do not persist comparison results.
- Before changing Energy, consult the current [SII retail transmission
  specification and XSDs](https://siiportale.acquirenteunico.it/processi/trasversali/mercato-retail)
  and the [Portale Offerte calculation rules](https://www.ilportaleofferte.it/portaleOfferte/it/calcolo-bolletta-gas-luce-formula-energia-stima-consumi.page).
  Check their effective dates against the edition. Record the version, section
  and any simulation assumptions in [the Energy guide](docs/energy-import.md).
- Use XML codes, units, bands and periods for calculations. Show supplier
  descriptions as escaped text. Never infer a price, an index or discount
  eligibility from keywords, brand names or a dictionary of supplier phrases.
  Require explicit choices for optional charges and custom discount conditions.
  Report unsupported or ambiguous data. Keep the same calculation in the
  offer detail and comparison. Test both against representative XML, including
  renamed items, optional charges, duplicate entries and access to PUN history.
  Check the impact on the local catalog in a read-only transaction. Always run
  database tests with isolated MySQL via `make test`.
- Use the shared `Grid` for Energy lists, including prices and history.
  Omit the Task card/grid tabs. Follow `src/Energy/Offer/Actions/` for
  read-only access. Lists require `_ACCESS` and details also require
  `_VIEW_ALL`. Imported offers have no per-user ownership.

## Development Rules

- Use `yiisoft/db-migration` for schema changes. Pair an idempotent SQL
  file in `database/migrations/` with a `SqlSnapshotMigration` subclass in
  `src/Migrations/`. Follow module-prefixed table names such as `mes_task`.
  Define keys, constraints and indexes around actual reads and writes.
  Leave `initdb.d` unchanged for schema evolution, including when following
  `docs/runbooks/nuovo-dominio-crud.md`.
- Include required RBAC groups, permissions and intended role assignments in
  the migration chain. Test allowed and denied access through the menu and
  direct routes. Exercise database changes against isolated, migrated MySQL.
- Add or update tests for every functional change.
- Add a regression test when fixing a bug, when practical.
- After each database test, roll back any active test transaction and call
  `close()` on every MySQL connection the test opened, including those used
  for concurrency checks. Put the `close()` calls in a `finally` block so they
  run even if the test or rollback fails. A rollback leaves the connection open.
- Update documentation and `CHANGELOG.md` when behavior, commands, workflows,
  deployment, or visible user functionality changes.
- Keep `psalm-baseline.xml` stable. Remove obsolete entries when code cleanup
  makes them unnecessary; do not add new entries to hide fresh issues unless
  explicitly approved.

## Frontend Assets

- The ArchitectUI bundles under `src/Shared/resources/architectui/assets/`
  are build outputs: never edit them by hand. Any change goes through the
  rebuild procedure in `docs/assets/REBUILD.md`.
- `app.js`, `app-overrides.css`, and `app-theme.css` in that directory are
  hand-written application files: they are the only asset files you may
  edit, and no rebuild may overwrite them.
- After every rebuild, update the lockfiles in `docs/assets/` (with their
  SHA-256 in `docs/assets/README.md`), `THIRD-PARTY-NOTICES.md`, the
  exclusion list in `docs/assets/REBUILD.md`, and the Trivy `file-patterns`
  entry in `trivy.yaml` if the lockfile name changed.
- Never add a frontend dependency whose license does not allow
  redistribution inside this public template (see the pe7-icon precedent in
  `docs/assets/REBUILD.md`).
- Never declare a license you have not read in the package's own LICENSE
  file.

## Verification

Run the most relevant checks before finishing. Prefer the narrowest useful set
first, then broaden when the change touches shared behavior.

```bash
vendor/bin/codecept run Unit
vendor/bin/psalm --no-cache --threads=1 --output-format=console
vendor/bin/php-cs-fixer fix --dry-run --diff --using-cache=no --sequential
```

When Docker is available, use the project `make` targets as the final check:

```bash
make cs-fix
make psalm
make test
```

If a check cannot run because of the local environment, report the exact reason
and the command that failed.

## Staging and Owner Review

- **Only the owner commits and pushes.** Never commit, amend, push, publish
  a branch, open or update a PR, merge, trigger a deployment or perform
  production operations.
- After verification, stage only your changes with explicit
  `git add -- <path>` commands. Isolate your hunks in mixed files. Preserve
  the owner's staged and unstaged work. Never use `git add .`, `git add -u`
  or `git add -A`. Keep generated or unrelated files out of the change.
- Review `git diff --cached`, run `git diff --cached --check` and confirm
  `git status --short --branch`. Leave the task branch checked out and the
  changes visible under **Staged Changes** in VS Code Source Control.
- Draft a concise imperative commit message. Prefill Source Control when
  simple, using a local Git template limited to the task branch. Preserve
  existing templates and drafts. Avoid global settings and hooks. If prefill
  is impractical, provide the message in chat and leave the changes staged.
- Report the branch, staged changes, checks, residual risks and proposed
  message. Include this trailer in the draft for Codex-authored work.

```text
Co-Authored-By: Codex <noreply@openai.com>
```

- When asked to draft a PR summary, include what changed, why, tests run,
  residual risks and any manual verification steps.

## Safety Boundaries

- Do not perform production operations unless the user explicitly asks and the
  documented runbook allows it.
- Deploy logic lives in versioned scripts under `scripts/`; do not pipe complex
  remote deploy logic through heredocs.
- If CI fails, inspect the failing job and fix the root cause.
- If a task needs external credentials or unavailable infrastructure, stop with
  a concrete blocker and the safest next step.
