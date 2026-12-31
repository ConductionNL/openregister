# An example set's read-back accepts a field its own change wrote

## Why
A set may create an object and then move it on with a `changes` entry of its own, for example a contract that its lifecycle only creates as a draft and that the set then activates. The install's read-back compared the object with the values it was created with, so it named the activated field as "written but not kept" and the command exited 2 while everything arrived as intended. Found with shillinq's conduction set on 29 Dec 2026 (openregister#21218).

## What changes
When the install reads an object back, a declared path that a recorded change of the same object wrote, or a path below it, is not compared with the object's declared value. The change's own read-back still proves the value the change wrote, and every other declared path is still compared.

## Impact
`ExampleSetInstaller` only. No schema, record or command-line change.
