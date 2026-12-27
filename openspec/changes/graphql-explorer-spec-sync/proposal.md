# The graphql-api spec describes the bundled explorer

## Why

The archived change `2026-12-05-api-explorer-in-the-app` moved the GraphQL explorer into the app bundle and removed unpkg.com from its content security policy. It added REQ-APIX-001, but it never modified the older requirement "The GraphQL endpoint MUST include an interactive GraphiQL explorer". That requirement still says the explorer loads GraphiQL, React and ReactDOM from unpkg.com and allows that domain and eval in its policy. The main spec now contradicts itself and the code, and the scenario coverage report lists both explorer scenarios as uncovered, although `GraphQLControllerExplorerTest` asserts the current behaviour.

## What changes

- The explorer requirement says what ships: a template response that loads the bundled `graphqlExplorer` entry, with a policy that allows no outside script domain and no inline or eval script.
- "Access GraphQL IDE" and "Content Security Policy for explorer" are rewritten to match, and each names the tests that assert it.
- No code changes. The three explorer tests get the scenarios' `@spec` tags.

## Out of scope

- REQ-APIX-001 and its scenarios stay as the archived change wrote them.
- "Explorer endpoint security" is unchanged.

Tracking: ConductionNL/openregister#17739
