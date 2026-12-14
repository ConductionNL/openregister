# Proposal: company-lookup-mock-register

## Why
A demo or development instance carries the seeded mock KvK register (`kvk`, imported as a mock register by an
example set or a mock import) but no connector source for the real KvK API. `KvkProvider` only asks the connector, so a
consuming app's company search (Pipelinq's new request dialog, the KVK lookup of every fleet app) answers nothing on such
an instance, while the companies are right there in the register. The BRP provider already reads its mock register
(`BrpMockRegister`); company lookup has no such path.

## What changes
- A `KvkMockRegister` reader answers a lookup by number and a free-text search from the mock register, in the row shape
  of a KvK search result, with the main branch's address when the register holds one.
- `KvkProvider` answers from it when the instance carries the register as a mock register AND the source is flagged
  `mock`, or no source is usable (the connector is not installed, or declares no `kvk` source).
- A real, configured source is never bypassed, and an upstream outage is never answered with mock data.

## Impact
Generic: any instance with the mock KvK register gets working company lookups without credentials. No change for an
instance with a real source. No schema, route or migration change.
