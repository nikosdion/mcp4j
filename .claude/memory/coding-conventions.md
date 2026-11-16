# Coding conventions and tool-porting pitfalls

Moved from `AGENTS.md`.

## Conventions

This is a Joomla extension, so the operator's global Joomla conventions (from the global Claude instructions)
apply in full — most importantly:
`Factory::getContainer()->get(DatabaseInterface::class)` instead of
`getDbo()`/`getDatabase()`, `insertObject()`/`updateObject()`/`bind()`
by-reference pitfalls, and `addfieldprefix` for any custom XML form field
types. Grep for `getDbo` before reporting any DB-touching work finished.

The full rule set the port was built against lives in `.plans/00-conventions.md` (gitignored, so it isn't
linked here as a path future contributors can rely on existing — restate the essentials instead). The
ones most likely to bite in any future change to this codebase:

- **Models do not check ACL on save.** Every write tool must call `AbstractTool::requireAuthorised()` (or
  `requireEditAllowed()` for owner-or-permission checks) itself, matching what the equivalent backend
  controller enforces — `AdminModel::save()` happily lets a Registered user edit anything otherwise.
- **`ignore_request => true` means `populateState()` never runs.** `list.limit` silently defaults to `0`
  (= all rows) and every `filter.*` state key is unset unless the tool sets it explicitly — read the
  target model's `getListQuery()`/`populateState()` before trusting a default.
- **Output must never leak secrets.** Direct model access returns raw rows — `password`, `otpKey`, API
  tokens, `params` with secrets and all. Every tool that returns a record shapes it through an explicit
  field whitelist (a Mapper's `*_FIELDS` constant via `AbstractTool::shape()`/`listItems()`), never a bare
  `ItemNormalizer::toArray()` passthrough.
- **`AdminModel::delete(&$pks)`/`publish(&$pks)` take their array by reference** — assign to a variable
  first (`$pks = [$id]; $model->delete($pks);`), never pass a literal `[$id]`, and re-check `$pks`
  afterwards (the model may have pruned ids it refused).
- **`JPATH_COMPONENT`/`JPATH_COMPONENT_ADMINISTRATOR` point at `com_mcp4j`**, not at whichever
  component's model a tool is calling — `AbstractTool` already works around this for form loading; be
  aware of it if a new tool touches code that reads those constants directly.
- Interface fidelity: when porting or touching a tool, its name/description/parameters/annotations must
  match the original `joomla-mcp-php` project's `src/Server/<Category>/<Class>.php` verbatim, apart from
  the two narrow, explicitly-permitted exceptions (moving an optional parameter after a required one;
  a parameter type that's a documented bug in the original) — see `tests/parity/compare-tool-surface.php`
  for the enforced, exhaustive list.
