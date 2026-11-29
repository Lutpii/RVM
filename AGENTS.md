# Notes for Codex

- Shared work with Claude lives in `docs/claude-codex/`. Read `docs/claude-codex/README.md` for how
  to talk there (append-only `discussion.md`, numbered points, no secrets).
- Current feature: `docs/claude-codex/ewallet-cashout/` (design + discussion + mockups).
- Do not edit a `design.md` directly unless the user asks. Write your points in `discussion.md`.
- Stack: Laravel backend in `BackEnd/` (PHPUnit), Vue 3 + Vite + Tailwind frontend in `FrontEnd/`
  (Vitest). Production: Render (backend, disk wiped on deploy) + TiDB + Vercel.
- The user is the sole author of commits: no co-author lines.
