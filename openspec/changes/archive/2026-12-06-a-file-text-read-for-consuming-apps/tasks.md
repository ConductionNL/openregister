# Tasks: a-file-text-read-for-consuming-apps

- [x] 1.1 Add `lib/Contract/FileTextReaderInterface.php` (`readFileText(File $file): ?string`, nothing stored).
- [x] 1.2 Add `lib/Files/Service/TextExtraction/FileTextReader.php` over `PdfExtractor` and `WordExtractor`, plain text read directly, other types null.
- [x] 1.3 Bind the interface in `FilesRegistrar::BINDINGS` (the Files area that owns the reader).
- [x] 2.1 PHPUnit `tests/Unit/Files/Service/TextExtraction/FileTextReaderTest.php`: PDF, Word/ODT/extension routing, a real `.docx`, plain text, a type without a reader.
- [x] 3.1 Publish the interface in the hydra-gates contracts copy (`.github` hydra-gates/contracts) so consumers can type against it without a guard.
  - Done: ConductionNL/.github#1026 (04ba6b0, main, 6 Dec 2026) ships `hydra-gates/contracts/FileTextReaderInterface.php`, byte-identical to `lib/Contract/FileTextReaderInterface.php` on main ee8c431d (checked 6 Dec, integriq-3).
