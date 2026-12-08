# KYAMCH TMS — Development handoff

This documentation package is for a coding agent (Codex, Gemini CLI, Claude Code or equivalent). It specifies a lightweight Laravel internal task management application. It contains specifications, not implemented software.

## Usage

1. Extract this package into the root of the intended project repository so `AGENTS.md` and `docs/` are at the project root. Do not overwrite unrelated existing files without reviewing differences.
2. Open the repository in the coding agent and grant the normal workspace permissions necessary for development. Keep production credentials and access separate.
3. Paste `DEVELOPMENT_PROMPT.md` into the agent. The agent must read the complete specification before implementing.
4. Review its actual code, test evidence and any deviations before authorized deployment.

## Contents

- `AGENTS.md` — persistent instructions and guardrails.
- `DEVELOPMENT_PROMPT.md` — copy/paste execution prompt.
- `docs/01_PRODUCT_SPEC.md` — SRS and scope.
- `docs/02_WORKFLOW_AND_RULES.md` — DFD, state machine, validation and recurrence.
- `docs/03_DATABASE_AND_ARCHITECTURE.md` — ERD, schema and architecture.
- `docs/04_IMPLEMENTATION_PLAN.md` — implementation phases and deployment handoff.
- `docs/05_ACCEPTANCE_TESTS.md` — release verification cases.

Revision 1.1: every active role is assignable, common self-claim Task Queue, no location management, minimum-eight-character password policy without composition restrictions. Baseline choices: three roles, one shared status per task, existing complaint form intake recorded by reception, no public portal, internal Laravel web application, recurring schedule generation, CSV export and in-app notifications. No source repository was inspected, no actual software was built, and no runtime/version compatibility or deployment has been verified. The agent must verify these when implementing. Mermaid diagrams are text-based and can be rendered by compatible Markdown viewers (e.g. GitHub).
