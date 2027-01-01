# Grant constraints are parsed by ToolGrantCodec only

## Why

`ToolGrantResolver` and `ToolGrantCodec` each parsed the `?key=value&other=in:a,b`
constraints of a grant, and only the resolver stripped the `#noapproval` waiver
first. The codec read `status=in:a,b#noapproval` as the set `a, b#noapproval`;
the waiver survived a persist and read-back only because it stayed glued to the
last value (or, unconstrained, to the id). The requirement "The legacy grant
grammar lives in exactly one place" already asks for one parser.

## What changes

- `ToolGrantCodec` owns the grammar: its constants, `splitWaiver`,
  `splitGrantQuery` and `parseConstraintSet` (decoding, trimming, set
  de-duplication, as the resolver did). Its own `{id, args}` form is derived from
  that parse. `ToolGrantResolver` reads through the codec and keeps its constants
  as aliases of the codec's.
- A constrained waived grant is stored as `{id, args, waived: true}`, and
  `grantStringFor` appends `#noapproval` again. An unconstrained waived grant is
  stored as before, with the fragment on its id.
- The architecture test also refuses a file outside the codec that parses the
  constraint grammar.

## Refs

- Story: ConductionNL/openregister#20469
- Follow-up of #20307
