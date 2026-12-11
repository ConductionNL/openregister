---
kind: data
---

# Proposal: kvk-groenwerk-bv-address

## Summary

The KvK boards DqCompany and PqCompany draw Groenwerk Van Dijk B.V. (KVK 90733105) at Veenbloemweg 5, 3812 ZX
Amersfoort. The cast in `lib/Settings/example-sets/kvk.json` still put the bv at the vof's address, Polderweg 5 in
Zwolle, so every page that quotes the cast showed the wrong place. The cast is the one source: dossiq's company record,
pipelinq's client and OpenRegister's mock KVK branch all read it with `{{cast:groenwerkbv.address.*}}`.

## Scope

- The `groenwerkbv` cast organisation: visiting address, statutory seat and main establishment move to Veenbloemweg 5,
  3812ZX Amersfoort.
- The vof (`groenwerkvof`) keeps Polderweg 5 in Zwolle, and Gerrit and Mila keep their home address.

## Out of scope

No code changes. The dossiq and pipelinq fragments need no change: they quote the cast.
