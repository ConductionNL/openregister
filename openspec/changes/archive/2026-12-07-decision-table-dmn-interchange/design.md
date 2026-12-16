# Design: decision-table-dmn-interchange

## Shape

Mirror `lib/Service/Flow/Bpmn/` under `lib/Service/Dmn/Interchange/`:

- `DmnExport` builds the XML with `DOMDocument` (namespace
  `https://www.omg.org/spec/DMN/20191111/MODEL/`, plus an `openregister`
  extension namespace for the round-trip copy).
- `DmnImport` reads with `DOMDocument` (`LIBXML_NONET`, no external
  entities), maps to the stored-table JSON, then hands the result to the
  existing `DecisionTableValidator` so import refuses exactly what save
  refuses.
- `DmnMappingReport` lists every element it could not map, the same idea as
  `BpmnMappingReport`, so a refusal names the element and the reason.

## Mapping

| DMN 1.3 | stored table |
| --- | --- |
| `decision@id`, `decision@name` | `key`, `name` |
| `decisionTable@hitPolicy` (UNIQUE, FIRST, PRIORITY, ANY, COLLECT) | `hitPolicy` |
| `decisionTable@aggregation` | refused (COLLECT with aggregation is not in the evaluator) |
| `input/inputExpression/text`, `@typeRef` | `inputs[].expression`, `inputs[].type` (aliased per REQ-SDT-005) |
| `output@name`, `@typeRef` | `outputs[].name`, `outputs[].type` |
| `rule/inputEntry/text` | unary test, validated by `UnaryTestEvaluator` |
| `rule/outputEntry/text` | literal output |
| `rule/description` | rule annotation |

PRIORITY order comes from the output's `outputValues` list in DMN; the
evaluator's PRIORITY reads the same declared order, so the list is kept.

## Endpoints

`GET /api/decision-tables/{id}/dmn` (read access to the table) and
`POST /api/decision-tables/import/dmn` (create access in the
`decision-tables` register). CMMN: `GET /api/cases/{objectUuid}/cmmn`, export
only: OpenRegister has no case-type entity, a plan is anchored to an object, so
the export is keyed by that object. `CmmnExport` lives in
`lib/Service/Case/Interchange/`, outside the case layer's own files, and the
flow-cases requirement that forbade any CMMN serialisation is MODIFIED to allow
this one export (Ruben's 7 Dec decision); nothing reads CMMN.
