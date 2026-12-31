# Tasks

- [x] 1. `keepItems` on the sub-flow step: config key and result selection, with tests (`SubFlowNodeTest`).
- [x] 2. The option in the node form, with its label and help translated in every locale. Done as: the switch in `SubFlowNode::configForm()` (REQ-SFK-002, `SubFlowNodeTest`), and the whole sub-flow form in `l10n/nl.json`. No other locale's backend catalogue carries any flow-node form field yet, so one translated switch in an English form would help nobody; the other 35 locales follow when node forms get translated as a set.
- [x] 3. integriq's `jira-issues-poll` sets `keepItems: true` on its upsert step, with a package test that the relations get one item per issue. Done in integriq main: `configurations/atlassian-jira-tempo/flows/jira-issues-poll.json` and `tests/Unit/Configuration/JiraIssuesPollItemsTest.php`.
