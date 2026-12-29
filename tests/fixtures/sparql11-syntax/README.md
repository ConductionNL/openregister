# W3C SPARQL 1.1 syntax tests

The positive and negative syntax tests of the W3C SPARQL 1.1 Query, Update and Federated Query test suites, copied from [w3c/rdf-tests](https://github.com/w3c/rdf-tests) (`sparql/sparql11/syntax-*`). They are test data for `tests/Unit/Service/Sparql/Parser/W3cSyntaxSuiteTest.php` and are never shipped with the app.

The suites are covered by the W3C dual licence for test suites: <https://www.w3.org/Consortium/Legal/2008/04-testsuite-copyright.html>.

- `pass-list.txt`: the positive tests the parser parses. The list must not shrink; add a test to it once it passes.
- `negative-accepted.txt`: the negative tests the parser still accepts (mostly scope and blank node rules that need a check after parsing). The list must only shrink; remove a test once it is refused.
