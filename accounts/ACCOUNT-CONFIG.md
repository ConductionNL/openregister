# Account configuration ledger (Ruben, 31 Dec 2026)

Every worker account must carry the current configuration below. The coordinator round (step 9b in
app-lanes/prompts/coordinator-round.md) fills the table from the `config` fields workers write on their start line
(accounts/WORKER.md, Start). An account out of tokens writes nothing, so it stays `unknown` until it runs again; it is
then configured from a laptop session in Ruben's window (routine changes need his approval).

## Required configuration (version 2026-12-31)
| Item | Field on the start line | How to fix |
|---|---|---|
| Pool routines may run skills: `Skill` in each `pool <short>-<n>` routine's allowed tools | `skill:yes` | Laptop: `CLAUDE_CONFIG_DIR=~/.claude-<short> claude`, paste the prompt in ~/sig-lanes/r1/ADD-SKILL-TOOL-PROMPT.md (Ruben approves each routine change) |
| The review-pr skill is installed and current (it has the verdict marker line from hydra#1003) | `reviewskill:yes` | Automatic: WORKER.md Start refreshes ~/.claude/skills from /opt/conduction-knowledge (needs .github#1435 merged) |

## Status per account (written by the coordinator round)
| Account | skill | reviewskill | Last seen (UTC) | Needs |
|---|---|---|---|---|
| ag | yes | yes | 2026-12-31 11:38 |  |
| bb | yes | no | 2026-12-31 11:44 | review skill not current |
| cb | yes | yes | 2026-12-31 11:44 |  |
| cc | yes | yes | 2026-12-31 11:29 |  |
| cx | unknown | unknown | | out of tokens until 2 Jan 04:00 CET |
| dd | unknown | unknown | | out of tokens until 2 Jan 19:00 CET |
| jc | yes | yes | 2026-12-31 11:46 |  |
| rc | unknown | unknown | | out of tokens until 31 Dec 22:00 CET |
| rn | unknown | unknown | | out of tokens until 2 Jan 10:00 CET |

Review-skill enforcement (`accounts/review-skill-enforce.txt` = `on`) is switched on only when every account that is
running shows `skill:yes` and `reviewskill:yes`.
