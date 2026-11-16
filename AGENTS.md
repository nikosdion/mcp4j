# AGENTS.md — pkg_mcp4j

A Joomla 4+ extension package implementing a **remote, HTTP-based MCP server**
that runs *inside* a Joomla site, as opposed to the sibling project
`../joomla-mcp-php`, which is a local stdio MCP server
that coding assistants run and which talks *out* to a remote Joomla site's JSON
API. This package is for the opposite direction: making a Joomla site itself
reachable as an MCP server by hosted/web chatbots (Claude.ai, ChatGPT, etc.)
that can only speak HTTP, not stdio, and that the site owner cannot run a
persistent process for (target audience is commercial/shared hosting).

## Where to look

- Architecture (HTTP transport and why, `com_mcp4j` + `plg_webservices_mcp4j`, API-token auth with no OAuth server, tool framework layers, testing): [`.claude/memory/architecture-overview.md`](.claude/memory/architecture-overview.md).
- MCP session state vs Joomla's ephemeral API session: [`.claude/memory/mcp-session-handling.md`](.claude/memory/mcp-session-handling.md) — read it before touching anything session-related.
- See `README.md` for the user-facing feature list, connection instructions, security model, and the "Differences from joomla-mcp-php" section.

## Security audits

Before any security audit, security review, or `audit-*` skill run — and before reporting any
finding from one — you MUST read `.claude/memory/security-audit-triage.md` — the actors that are out
of scope, finding classes already ruled invalid, controls already in place, and how to
classify hardening versus vulnerabilities.

## Always-on rules

- The operator's global Joomla conventions apply in full: DI-container DB access instead of `getDbo()`/`getDatabase()`, the `insertObject()`/`updateObject()`/`bind()` by-reference pitfalls, and `addfieldprefix` for custom XML form fields. Grep for `getDbo` before reporting any DB-touching work finished.
- Every write tool must call `AbstractTool::requireAuthorised()` (or `requireEditAllowed()`) itself — models do not check ACL on save.
- Tool output must never leak secrets: shape every returned record through an explicit field whitelist.
- Tool name/description/parameters/annotations must match the original `joomla-mcp-php` verbatim (`tests/parity/compare-tool-surface.php` enforces it).
- Details and the other pitfalls: [`.claude/memory/coding-conventions.md`](.claude/memory/coding-conventions.md).

## Git: commit and tag outside the sandbox

Commits and tags are always signed, with a key held in 1Password. The 1Password signing agent is reached
over a local socket that agent sandboxes do not expose, so a sandboxed `git commit` or `git tag` **always**
fails (e.g. `error: 1Password: Could not connect to socket. Is the agent running?`).

Run every `git commit` and `git tag` **outside the sandbox from the first attempt** — in Claude Code with
`dangerouslyDisableSandbox: true`, in other harnesses with their equivalent unsandboxed / escalated
execution. Do not try the sandboxed form first, do not diagnose the failure, and never work around it
with `--no-gpg-sign`, `-c commit.gpgsign=false` or unsigned tags.

## Project memory

Project memory lives in `.claude/memory/`, committed with the code, so that it is shared across machines
and across agentic harnesses (Claude Code, Codex, Qwen Code, Kimi Code, Junie, …). Read the matching file before starting that kind of work.

| File | Read it when… |
|------|---------------|
| [`architecture-overview.md`](.claude/memory/architecture-overview.md) | Before you change the component/plugin structure, the MCP transport or auth, `src/Mcp/`, `src/Bridge/`, `src/Tool/`, `src/Mapper/` or `src/Shared/`, or add a tool category |
| [`coding-conventions.md`](.claude/memory/coding-conventions.md) | Before you write or port an MCP tool, or touch ACL checks, list/filter state, output shaping or by-reference model calls |
| [`mcp-session-handling.md`](.claude/memory/mcp-session-handling.md) | Before you touch MCP session handling, or anything about how `Mcp-Session-Id` relates to Joomla's own session |
| [`security-audit-triage.md`](.claude/memory/security-audit-triage.md) | Before you run a security audit/review or an `audit-*` skill, or report a finding from one |

### Recording new memories

This is the **default and only** place for project memory. Do not write memories for this project to a
harness's private memory store (such as Claude Code's auto-memory under `~/.claude/projects/`); write
them here instead:

- Add to the existing topic file when one fits; otherwise create a new kebab-case `.md` file named after
  the topic, and add a row for it to the table above with a concrete trigger.
- Plain Markdown, no frontmatter. State the rule, then **Why:** (the reason or incident behind it) and
  **How to apply:**. Link related files with relative Markdown links.
- Don't record what the code, Git history or an existing `AGENTS.md` already says — update that
  `AGENTS.md` instead when the rule belongs there. Remove or correct entries that turn out wrong.
- These files are committed: no secrets, credentials, customer data or personal details.
