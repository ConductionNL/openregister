# rapportage-bi-export Delta: report-parameter-in-expression

## ADDED Requirements

### Requirement: A report template's number parameter MUST be usable in a metric expression

An `expression` string of a section, a metric or a grouped-table column MAY name a declared parameter as `$param.<name>`. At render time the engine SHALL replace it with the bound value written as a plain decimal literal, so the expression grammar reads it as a number; a value MUST NOT be spliced as text. A parameter named in an expression MUST be declared with type `number` or `integer`. An undeclared, non-number or unbound parameter SHALL be refused with a message naming the parameter, and nothing SHALL be computed.

#### Scenario: A bound number lands in a metric
- **GIVEN** a template that declares the number parameter `pointValue` and a metric `SUM(points) * $param.pointValue`
- **WHEN** it renders with `pointValue=0.05`
- **THEN** the metric equals the sum of the points times 0.05
- @e2e exclude {report engine behaviour with no screen of its own; asserted by phpunit:Search\Service\Reporting\ReportExpressionParametersTest}

#### Scenario: A required parameter without a value
- **GIVEN** the same template with `pointValue` required and no default
- **WHEN** it renders without `pointValue`
- **THEN** the render is refused with a message naming `pointValue`
- @e2e exclude {report engine behaviour with no screen of its own; asserted by phpunit:Search\Service\Reporting\ReportExpressionParametersTest}

#### Scenario: A parameter that is not a number
- **GIVEN** an expression that names a parameter declared as a string, or not declared at all
- **WHEN** the template renders
- **THEN** the render is refused with a message naming the parameter
- @e2e exclude {report engine behaviour with no screen of its own; asserted by phpunit:Search\Service\Reporting\ReportExpressionParametersTest}
