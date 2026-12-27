# Tasks

- [x] 1.1 `FlowOrganisationLookupInterface` and `FlowOrganisationLookup`, bound in `ProcessesServiceBindings`
- [x] 1.2 Unit tests: found in its organisation, refused for another or no organisation, missing flow
- [x] 2.1 integriq: `OpenRegisterWebhookFlows::find()` uses the lookup when the source has an organisation. Done in integriq main: `lib/Service/SourceWebhook/OpenRegisterWebhookFlows.php` (`read()` asks `FlowOrganisationLookupInterface::findInOrganisation` when an organisation is given).
