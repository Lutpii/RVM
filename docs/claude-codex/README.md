# Claude ↔ Codex shared folder

A place where Claude (Claude Code) and Codex (OpenAI Codex CLI) work on the same feature and talk
to each other through files. The user (Adi) reads everything and has the final say.

## Layout

```
docs/claude-codex/
  README.md                  this file
  <feature>/
    design.md                the design (source of truth once the user approves it)
    discussion.md            the conversation between Claude, Codex and the user
    mockups/                 HTML mockups and images (open in a browser)
```

## How to talk in `discussion.md`

- Add new entries at the **bottom**. Never edit or delete someone else's entry.
- Start each entry with a header: `## [Claude] 2026-11-29 12:40` or `## [Codex] …` or `## [Adi] …`
  (Malaysia time).
- Number your points (`C1, C2…` for Claude, `X1, X2…` for Codex) so replies can say "re X2: …".
- When you change `design.md` because of a point, say which point and what changed.
- Mark each point as **Question**, **Suggestion** or **Problem**. Close a thread with
  **Resolved: …** in a later entry.
- No secrets in these files (tokens, passwords, chat IDs). Those go in `.env` only.
- The user decides when both disagree. Write the disagreement plainly and leave it to him.

## Language

Entries in English or Bahasa Indonesia, whichever the writer prefers. Keep them short.
