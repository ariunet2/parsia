# Parsia Pro orchestration

Start `codex.cmd` from the repository root in the VS Code integrated terminal. Open `codex.cmd agents` in another terminal for Agent Command Center and use `codex.cmd resume` for saved sessions. The workspace must be trusted for project config. Use the actual host thread cap if lower than six. Consider eight only after validating capacity and the native cap in a new project session.

## Task card

    ID:
    Objective:
    Priority:
    Assigned role:
    Model / reasoning:
    Dependencies:
    Allowed scope:
    Exclusive file ownership:
    Acceptance criteria:
    Tests:
    Risk:
    Status:
    Commit hash:
    Final result:

Use queued, ready, running, blocked, review and done. Reject cycles and unknown dependencies before dispatch. Ready tasks have accepted prerequisites and available file ownership. A blocker propagates to dependents. Release file ownership after verified handoff.

## Operating checks

Before parallel batches sample free RAM with `Get-CimInstance Win32_OperatingSystem`, CPU load with `Get-CimInstance Win32_Processor`, workspace disk with `Get-PSDrive C`, test activity with `Get-Process php,node -ErrorAction SilentlyContinue`, and worktrees with `git worktree list`. Check active Codex quota when visible and DB connection budget on the isolated test server. Lower the next batch for resource pressure or integration overlap. Serialize DB suites if isolation or connection capacity is uncertain.

Verify a disposable isolated database before any destructive test helper. Assign separate ports and isolated cache, queue, session and temp paths. Share compatible dependencies and avoid duplicate dev servers. Keep shared schema operations serial.

Use [architecture](architecture.md), [decisions](decisions.md) and [checkpoint](checkpoint.md) for durable project context. Store local, untracked task cards and short resume notes under `.vscode/parsia-agent-state/`. Record model changes, test outcomes and commit hashes. Exclude credentials and transcripts. Use native compaction for long sessions.

The CLI supports `codex.cmd app-server --strict-config --print-startup-config`. Check the live model picker before a model escalation. Cached catalog presence alone cannot establish entitlement.
