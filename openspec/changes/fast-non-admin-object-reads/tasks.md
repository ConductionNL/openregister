# Tasks

- [ ] Reproduce on /opt/stack with the zuiddrecht example set installed and a non-admin user; time each step of the object list path.
- [ ] Check the candidates: `HierarchyTableReader` scanning information_schema.columns over every magic table (3.7 s locally on 1,881 tables), `ObjectGrantResolver` share lookups, lock waits.
- [ ] Fix the slow step (cache, narrow the query, or avoid it for this request).
- [ ] Write the OpenSpec change and tests.
