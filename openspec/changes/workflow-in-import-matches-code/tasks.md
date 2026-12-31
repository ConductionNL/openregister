## Tasks
- [x] Find the commit that removed the workflow deployment (`DeployedWorkflow`, the n8n and Windmill deploy calls) and what replaced it: 4112b935e (#3382), replaced by OpenRegister's own flows
- [x] Write the OpenSpec change retiring or rewriting the spec
- [x] Document the empty `workflows` result and export keys as a stable response shape, with a unit test (`testExportConfigCarriesAnEmptyWorkflowsSection`, plus the existing import-result tests)
