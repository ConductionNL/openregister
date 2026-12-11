# Proposal: admin-settings-tabs

## Summary

Adoption of the fleet change `admin-settings-tabs` (hydra#797, ADR-004 Settings) in OpenRegister, row 8 of
hydra `openspec/changes/admin-settings-tabs/tasks.md`: "split into tabs". OpenRegister's admin page is one
`CnAdminSettingsShell` drawing 25 sections one under the other, all mounted and loading at once. It becomes
one shell with an underline tab strip, the open tab in the address fragment, only the open tab mounted:

| id | Label | Sections |
|---|---|---|
| `general` | General | version card, System statistics, Register descriptors |
| `access` | Access | RBAC, Permission matrix, Multitenancy, Organisation configuration, API tokens, Action rights, Who sees who read a record |
| `flows` | Flows and calendars | Flows, Working calendars |
| `retention` | Retention and logs | Retention, Log integrity, e-Depot host key |
| `search` | Search and text | Search, Text extraction, LLM configuration, Translation |
| `notifications` | Notifications | Push notifications, Notification rules that reached nobody |
| `cache` | Cache and load | Cache management, Load shedding |
| `integrations` | Integrations | Declared credential providers, Federated configuration trust, Export keys, the integration registry |

The hydra proposal named eight tabs over the sixteen sections it counted on 29 Nov; the nine sections added
since go to the tab an administrator looks in for them. "Cache" is labelled "Cache and load" because Load
shedding sits beside it (and because "Cache" is identical to English in most locales).

Links written before the page had tabs name a section (`#api-tokens`, `#section-llm`: `lib/Settings/connections.json`,
the import dialog, bookmarks). The settings entry rewrites such an address to the tab that holds the section
before the page mounts and scrolls to the section once its tab has drawn, so every existing link keeps working.

The four sections that still drew a bare `<h3>` (Flows, Who sees who read a record, Action rights, Load
shedding) are wrapped in the page's settings section card like the others, so every tab is a list of cards.

The separate PHP-only Integrations admin panel (`IntegrationsAdminSettings`, a second form under the
OpenRegister section) folds into the Integrations tab.

## Scope

`package.json`/lock (`@conduction/nextcloud-vue` with `tabInFragment`, first in 2.259.0), `src/settings.js`,
`src/views/settings/Settings.vue`, `src/views/settings/adminTabFragment.js`, four section components, the
Integrations tab, `appinfo/info.xml`, five new l10n keys in all 37 locales, tests. No schema change, no data
change, no API change.

## Out of scope

The board amendment (OrBeheerinstellingen, OrAiInstellingen drawn with the strip, design-system), the pixel pass
and the settings-floor speed check: tasks 3.x, for the design and live lanes.
