## ADDED Requirements

### Requirement: Other apps can contribute JSONLogic operators (G-OR13)

OpenRegister SHALL dispatch `RegisterFlowExpressionOperatorsEvent` once per
request, the first time a flow expression is evaluated or validated. A listener
SHALL contribute an operator with `registerOperator(name, callable)`; the
operator receives the evaluated arguments, as the built-in operators do. A name
registered twice SHALL keep its first implementation.

A contributed name SHALL be refused, and logged, when it is malformed (it must
start with a letter and hold only letters, digits, `_`, `-` and `.`) or when it
equals a JSONLogic core operator or one of OpenRegister's own operators, so a
contribution can never change what an existing expression means. A listener
that fails SHALL leave the built-in operators working.

#### Scenario: A contributed operator works in a condition

- **GIVEN** an app that contributes `inList`
- **WHEN** a flow evaluates `{"inList": [{"var": "json.status"}, ["open", "new"]]}`
- **THEN** the contributed operator decides the result
- @e2e exclude extension seam without UI of its own; covered by PHPUnit (FlowExpressionContributionsTest, MappingUserResolverTest)

#### Scenario: A contribution cannot shadow an operator

- **WHEN** an app contributes `==` or `upper`
- **THEN** the contribution is refused and logged and the built-in operator keeps working
- @e2e exclude extension seam without UI of its own; covered by PHPUnit (FlowExpressionContributionsTest, MappingUserResolverTest)

### Requirement: Mappings can resolve a person to their account (G-OR14)

The mapping language SHALL offer `resolveUser(value, fallback = null)`. It
SHALL answer the account id that `value` names: an enabled account with that
id, else the one enabled account with that email address, else the one enabled
account whose display name equals it, ignoring case. When no single enabled
account matches it SHALL answer `fallback`. The function SHALL be contributed
through the mapping function seam, so the sandbox allowlists it.

#### Scenario: An email address resolves to an account

- **WHEN** a mapping renders `{{ resolveUser(author.emailAddress) }}` for `jane@example.org`
- **THEN** it renders the id of Jane's account
- @e2e exclude extension seam without UI of its own; covered by PHPUnit (FlowExpressionContributionsTest, MappingUserResolverTest)

#### Scenario: A shared name resolves to nobody

- **WHEN** two enabled accounts share the display name "John Smith"
- **THEN** `resolveUser("John Smith", "unassigned")` renders `unassigned`
- @e2e exclude extension seam without UI of its own; covered by PHPUnit (FlowExpressionContributionsTest, MappingUserResolverTest)
