# Changelog

Changes to `semitexa/testing` that a consuming application can notice. Sections are
`## <version> — <date>` (newest first); `## Unreleased` collects changes until the
next release tag. This file is machine-read by `update:changelog` and the OS
"What's new" surface — keep entries short and operator-facing.

It begins after 2026.12.30.0435; what earlier releases changed is in their tags and pull requests.

## 2026.12.31.2212 — 2026-12-31

### Changed
- On SQLite `RefreshesTables` also works on the file `bin/semitexa test:run` gives the tests (`DB_TEST_SQLITE_PATH`, by default `var/database/semitexa_test.sqlite`; `DB_<NAME>_TEST_SQLITE_PATH` for a named connection). The site's own file is refused as before.

## 2026.12.31.0130 — 2026-12-31

### Added
- `ai:ask mechanisms` can name `createWithDependencies()` (`--id=testing.container-managed`), with an example: it builds a service, handler, listener or command for a unit test with the substitutes you give it, so the class needs no method or constructor made for its test.
