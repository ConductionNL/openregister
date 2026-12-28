<?php

/**
 * OpenRegister Export Service
 *
 * This file contains the class for handling data export operations in the OpenRegister application.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md
 * @spec openspec/specs/data-import-export/spec.md
 * @spec openspec/specs/data-import-export/spec.md
 * @spec openspec/specs/data-import-export/spec.md
 * @spec openspec/specs/export-pdf-format/spec.md
 */

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectExporterInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectNameCacheInterface;
use OCA\OpenRegister\Kernel\Contracts\TablePdfRendererInterface;
use OCA\OpenRegister\Contract\ObjectSelection;
use OCA\OpenRegister\Kernel\Contracts\RegisterInterface;
use OCA\OpenRegister\Kernel\Contracts\SchemaInterface;
use OCA\OpenRegister\Contract\SearchOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectExportRequest;
use OCA\OpenRegister\Kernel\Contracts\Core\RevealInterface;
use OCA\OpenRegister\Service\Export\ExportRequest;
use OCA\OpenRegister\Service\Export\ExportTable;
use OCA\OpenRegister\Service\Export\RecordPdfRows;
use OCA\OpenRegister\Service\Export\RowsPdfSection;
use OCA\OpenRegister\Service\Export\RowsTable;
use OCA\OpenRegister\Service\Export\XmlObjectWriter;
use DateTime;
use Exception;
use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\ExportTooLargeException;
use OCA\OpenRegister\Exception\OfficeServerRequiredException;
use OCA\OpenRegister\Service\Export\DocumentStyleReader;
use OCA\OpenRegister\Kernel\Contracts\Core\AnonymousRedactionInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyAccessInterface;
use OCA\OpenRegister\Service\Export\ExportServiceAccess;
use OCA\OpenRegister\Service\Export\ExportServiceOutput;
use OCA\OpenRegister\Service\Export\ExportServiceReaders;
use OCA\OpenRegister\Service\Export\Odt\OdtHouseStyle;
use OCA\OpenRegister\Service\Export\Odt\OdtWriter;
use OCA\OpenRegister\Kernel\Contracts\Files\OfficeDocumentConversionInterface;
use OCA\OpenRegister\Support\NameList;
use OCP\IGroupManager;
use OCP\IUser;
use OCA\OpenRegister\Kernel\Contracts\Core\ProcessRevealAuditInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RevealingProcess;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Symfony\Component\Uid\Uuid;
use OCA\OpenRegister\Service\Export\SheetTitle;
use OCA\OpenRegister\Service\Export\SpreadsheetCell;
use PhpOffice\PhpSpreadsheet\Writer\Csv;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Service for exporting data to various formats
 *
 * @package OCA\OpenRegister\Service
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
 */
class ExportService implements ObjectExporterInterface, TablePdfRendererInterface {

	/**
	 * Schema properties that never get a column of their own: the export writes them already.
	 */
	private const DEFAULT_HEADER_FIELDS = ['id', 'uuid', 'uri', 'register', 'schema', 'created', 'updated'];

	/**
	 * The `@self.<field>` metadata columns an admin's export carries, in column order.
	 *
	 * The names are in export-admin-metadata-fields.json, beside this class, read through NameList.
	 */
	private const ADMIN_METADATA_FIELDS_FILE = __DIR__ . '/export-admin-metadata-fields.json';

	/**
	 * Maximum number of objects a single PDF export may render.
	 *
	 * A PDF is laid out by an office server from an ODT holding every row,
	 * unlike the streaming CSV writer, so its cost grows with the row count.
	 * Requests whose object count exceeds this cap MUST fail fast with
	 * {@see ExportTooLargeException} before any document is built.
	 *
	 * @var int
	 */
	public const MAX_PDF_EXPORT_ROWS = 5000;

	/**
	 * Request parameters of the export route that are not object filters.
	 *
	 * @var string[]
	 */
	private const NON_FILTER_EXPORT_PARAMS = ['register', 'schema', 'format', 'type', 'multi'];

	/**
	 * The first spreadsheet row below the header row.
	 *
	 * @var int
	 */
	private const FIRST_DATA_ROW = 2;

	/**
	 * Register mapper instance
	 *
	 * @var RegisterMapperInterface
	 */
	private readonly RegisterMapperInterface $registerMapper;

	/**
	 * Group manager for checking admin group membership
	 *
	 * @var IGroupManager
	 */
	private readonly IGroupManager $groupManager;

	/**
	 * Object service for optimized object operations
	 *
	 * @var ObjectOperationsInterface
	 */
	private readonly ObjectOperationsInterface $objectService;

	/**
	 * Cache handler for UUID-to-name resolution
	 *
	 * @var ObjectNameCacheInterface
	 */
	private readonly ObjectNameCacheInterface $cacheHandler;

	/**
	 * Property RBAC handler for property-level authorization checks
	 *
	 * @var PropertyAccessInterface
	 */
	private readonly PropertyAccessInterface $propertyRbacHandler;

	/**
	 * The explicit-reveal rules: which values an export masks.
	 *
	 * @var RevealInterface
	 */
	private readonly RevealInterface $reveal;


	/**
	 * Optional register context used during sheet population.
	 *
	 * @var Register|null
	 */
	private ?Register $contextRegister = null;

	/**
	 * The explicit-reveal columns of the export being written.
	 *
	 * @var array<string, true>
	 */
	private array $maskedColumns = [];

	/**
	 * Office server conversion; PDF output needs it.
	 *
	 * @var OfficeDocumentConversionInterface|null
	 */
	private readonly ?OfficeDocumentConversionInterface $officeConverter;

	/**
	 * Records, once per export, that it revealed audited values.
	 *
	 * @var ProcessRevealAuditInterface|null
	 */
	private readonly ?ProcessRevealAuditInterface $processAudit;

	/**
	 * Reads the organisation's house style for PDF output, when thematiq offers one.
	 *
	 * @var DocumentStyleReader|null
	 */
	private readonly ?DocumentStyleReader $documentStyle;

	/**
	 * Redacts personal data from a public document's rows.
	 *
	 * @var AnonymousRedactionInterface|null
	 */
	private readonly ?AnonymousRedactionInterface $redaction;

	/**
	 * Constructor for the ExportService.
	 *
	 * @param ExportServiceReaders     $readers The register mapper, object service and name cache.
	 * @param ExportServiceAccess      $access  The admin-group lookup and the property RBAC handler.
	 * @param ExportServiceOutput|null $output  The optional office converter, reveal audit, house style and redaction.
	 */
	public function __construct(
		ExportServiceReaders $readers,
		ExportServiceAccess $access,
		?ExportServiceOutput $output = null,
	) {
		$output = ($output ?? new ExportServiceOutput());
		$this->registerMapper      = $readers->registerMapper;
		$this->objectService       = $readers->objectService;
		$this->cacheHandler        = $readers->cacheHandler;
		$this->groupManager        = $access->groupManager;
		$this->propertyRbacHandler = $access->propertyRbacHandler;
		$this->reveal              = $access->reveal;
		$this->officeConverter     = $output->officeConverter;
		$this->processAudit        = $output->processAudit;
		$this->documentStyle       = $output->documentStyle;
		$this->redaction           = $output->redaction;
	}//end __construct()

	/**
	 * Check if the given user is in the admin group
	 *
	 * @param IUser|null $user The user to check (null means anonymous/no user)
	 *
	 * @return bool True if user is admin, false otherwise
	 */
	private function isUserAdmin(?IUser $user): bool {
		if ($user === null) {
			return false;
			// Anonymous users are never admin.
		}

		// Check if user is in admin group.
		$adminGroup = $this->groupManager->get('admin');
		if ($adminGroup === null) {
			return false;
			// Admin group doesn't exist.
		}

		return $adminGroup->inGroup($user);
	}//end isUserAdmin()

	/**
	 * Export data to Excel format
	 *
	 * @param ObjectExportRequest $request The register, schema, filters and user (permission checks) of the export.
	 *
	 * @return Spreadsheet
	 *
	 * @throws \InvalidArgumentException When the register or schema is not a stored row.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	#[\Override]
	public function exportToExcel(ObjectExportRequest $request): Spreadsheet {
		return $this->spreadsheetFor(request: ExportRequest::fromContract(request: $request));
	}//end exportToExcel()

	/**
	 * Export one request to a spreadsheet: one sheet, or one sheet per schema of the register when no schema is given.
	 *
	 * @param ExportRequest $request What to export and for whom.
	 *
	 * @return Spreadsheet
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function spreadsheetFor(ExportRequest $request): Spreadsheet {
		$spreadsheet = new Spreadsheet();
		$spreadsheet->removeSheetByIndex(0);

		if ($request->register !== null && $request->schema === null) {
			foreach ($this->getSchemasForRegister(register: $request->register) as $schema) {
				$this->populateSheet(spreadsheet: $spreadsheet, request: $this->schemaRequest(request: $request, schema: $schema));
			}

			return $spreadsheet;
		}

		$this->populateSheet(spreadsheet: $spreadsheet, request: $request);

		return $spreadsheet;
	}//end spreadsheetFor()

	/**
	 * Export data to CSV format
	 *
	 * @param ObjectExportRequest $request The register, schema, filters and user (permission checks) of the export.
	 *
	 * @return string CSV content
	 *
	 * @throws \InvalidArgumentException If trying to export multiple schemas to CSV
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	#[\Override]
	public function exportToCsv(ObjectExportRequest $request): string {
		return $this->csvFor(request: ExportRequest::fromContract(request: $request));
	}//end exportToCsv()

	/**
	 * Export one request to CSV; CSV holds one schema only.
	 *
	 * @param ExportRequest $request What to export and for whom.
	 *
	 * @return string CSV content
	 *
	 * @throws \InvalidArgumentException If trying to export multiple schemas to CSV
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function csvFor(ExportRequest $request): string {
		if ($request->register !== null && $request->schema === null) {
			throw new InvalidArgumentException('Cannot export multiple schemas to CSV format.');
		}

		$writer = new Csv(SpreadsheetCell::forCsv(spreadsheet: $this->spreadsheetFor(request: $request)));

		ob_start();
		$writer->save('php://output');
		return (string) ob_get_clean();
	}//end csvFor()

	/**
	 * Export objects of a single schema to a TSV document.
	 *
	 * The same spreadsheet the CSV exporter builds, written with a tab
	 * delimiter. A value holding a tab, a line break or a double quote is
	 * quoted so any spreadsheet reads it back; the document carries a UTF-8
	 * byte order mark, like the CSV.
	 *
	 * @param ObjectExportRequest $request The register context and the schema whose objects are exported (required).
	 *
	 * @return string TSV content
	 *
	 * @throws InvalidArgumentException If trying to export multiple schemas to TSV
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	#[\Override]
	public function exportToTsv(ObjectExportRequest $request): string {
		return $this->tsvFor(request: ExportRequest::fromContract(request: $request));
	}//end exportToTsv()

	/**
	 * Export one request to TSV; TSV holds one schema only.
	 *
	 * @param ExportRequest $request What to export and for whom.
	 *
	 * @return string TSV content
	 *
	 * @throws InvalidArgumentException If trying to export multiple schemas to TSV
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function tsvFor(ExportRequest $request): string {
		if ($request->register !== null && $request->schema === null) {
			throw new InvalidArgumentException('Cannot export multiple schemas to TSV format.');
		}

		$writer = new Csv(SpreadsheetCell::forCsv(spreadsheet: $this->spreadsheetFor(request: $request)));
		$writer->setDelimiter("\t");
		$writer->setEnclosure('"');
		$writer->setUseBOM(true);

		ob_start();
		$writer->save('php://output');
		return (string) ob_get_clean();
	}//end tsvFor()

	/**
	 * Export objects of a single schema to a JSON document
	 *
	 * Serialises every object (subject to the same RBAC + multi-tenancy + filter
	 * rules as the spreadsheet exporters) to its canonical `jsonSerialize()`
	 * representation — body properties at the top level plus the `@self`
	 * metadata block. The result is a JSON array re-importable via
	 * `ImportService::importFromJson()`, which upserts by `@self.id`.
	 *
	 * @param ObjectExportRequest $request The register context, the schema whose objects are exported (required) and the `@self.*` metadata filters;
	 *                                     the user is not used.
	 *
	 * @return string Pretty-printed JSON array of objects
	 *
	 * @throws InvalidArgumentException When no schema is given (JSON export is single-schema, like CSV)
	 *
	 * @spec exclude Retrofit — JSON object export added alongside the existing Excel/CSV exporters; no dedicated openspec change.
	 */
	#[\Override]
	public function exportToJson(ObjectExportRequest $request): string {
		return $this->jsonFor(request: ExportRequest::fromContract(request: $request));
	}//end exportToJson()

	/**
	 * Export one request's objects to a JSON array; JSON holds one schema only.
	 *
	 * @param ExportRequest $request What to export.
	 *
	 * @return string Pretty-printed JSON array of objects
	 *
	 * @throws InvalidArgumentException When no schema is given (JSON export is single-schema, like CSV)
	 *
	 * @spec exclude Retrofit — JSON object export added alongside the existing Excel/CSV exporters; no dedicated openspec change.
	 */
	public function jsonFor(ExportRequest $request): string {
		if ($request->schema === null) {
			throw new InvalidArgumentException('JSON export requires a specific schema.');
		}

		$rows = $this->documentRows(request: $request);

		return json_encode($rows, (JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
	}//end jsonFor()

	/**
	 * Export objects of a single schema to an XML document.
	 *
	 * The same objects the JSON export holds, written by {@see XmlObjectWriter}:
	 * a root `<objects>`, one `<object id="...">` per record, each property a child
	 * element, lists as repeated children, nested objects as nested elements and
	 * null as `xsi:nil="true"`.
	 *
	 * @param ObjectExportRequest $request The register context, the schema whose objects are exported (required) and the filters.
	 *
	 * @return string The XML document, UTF-8.
	 *
	 * @throws InvalidArgumentException When no schema is given (XML export is single-schema, like JSON)
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-system-must-support-structured-export-to-csv-excel-xlsx-json-xml-and-ods-formats
	 */
	#[\Override]
	public function exportToXml(ObjectExportRequest $request): string {
		return $this->xmlFor(request: ExportRequest::fromContract(request: $request));
	}//end exportToXml()

	/**
	 * Export one request's objects to an XML document; XML holds one schema only.
	 *
	 * @param ExportRequest $request What to export.
	 *
	 * @return string The XML document, UTF-8.
	 *
	 * @throws InvalidArgumentException When no schema is given (XML export is single-schema, like JSON)
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-system-must-support-structured-export-to-csv-excel-xlsx-json-xml-and-ods-formats
	 */
	public function xmlFor(ExportRequest $request): string {
		if ($request->schema === null) {
			throw new InvalidArgumentException('XML export requires a specific schema.');
		}

		$rows = $this->documentRows(request: $request);

		return (new XmlObjectWriter())->write(rows: $rows);
	}//end xmlFor()

	/**
	 * The objects of a JSON or XML export as documents.
	 *
	 * For the public principal the `@self` administration block is left out
	 * (design D-3), and any envelope nested in a property loses the fields
	 * that name people, as the anonymous list endpoint answers them.
	 *
	 * @param ExportRequest $request The export.
	 *
	 * @return array<int, array<string, mixed>> The documents.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function documentRows(ExportRequest $request): array {
		$leftOut = array_fill_keys($request->personalPropertiesLeftOut(), true);
		$rows    = array_map(
			static fn (ObjectEntity $object): array => array_diff_key($object->jsonSerialize(), $leftOut),
			$this->fetchObjectsForExport(request: $request)
		);
		if ($request->isForThePublic() === false) {
			return $rows;
		}

		return $this->anonymousRows(rows: $rows);
	}//end documentRows()

	/**
	 * Rows for a public document: without `@self` and with personal data redacted.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows.
	 *
	 * @return array<int, array<string, mixed>> The redacted rows.
	 */
	private function anonymousRows(array $rows): array {
		return array_map(
			function (array $row): array {
				unset($row['@self']);
				if ($this->redaction === null) {
					return (array)self::withoutSelf(data: $row);
				}

				return (array)$this->redaction->redact(data: $row);
			},
			$rows
		);
	}//end anonymousRows()

	/**
	 * Without a redaction port a public document fails closed: every nested `@self`
	 * is withheld, which is more than the redaction withholds, never less.
	 *
	 * @param mixed $data A row or a value inside one.
	 *
	 * @return mixed The data without any `@self`.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private static function withoutSelf(mixed $data): mixed {
		if ($data instanceof \JsonSerializable === true) {
			$data = $data->jsonSerialize();
		}

		if (is_array($data) === false) {
			return $data;
		}

		unset($data['@self']);
		return array_map([self::class, 'withoutSelf'], $data);
	}//end withoutSelf()

	/**
	 * Export data to PDF format
	 *
	 * Renders the same tabular data the CSV/Excel exporters produce into an
	 * A4-landscape PDF: an ODT converted by the office server. Reuses the existing column/data-extraction
	 * pipeline (`fetchObjectsForExport()`, `getHeaders()`,
	 * `identifyNameCompanionColumns()`, `resolveUuidNameMap()`,
	 * `getObjectValue()`, `resolveUuidsToNames()`) — only the renderer is
	 * new. When `$register` is given without `$schema`, one table section
	 * per schema is rendered (the PDF analogue of `exportToExcel()`'s
	 * one-sheet-per-schema behaviour).
	 *
	 * @param ObjectExportRequest $request The register, schema, filters and user (permission checks) of the export.
	 *
	 * @return string Raw PDF bytes
	 *
	 * @throws ExportTooLargeException When the object count exceeds {@see self::MAX_PDF_EXPORT_ROWS}.
	 * @throws OfficeServerRequiredException When no office server converts to PDF.
	 *
	 * @throws \InvalidArgumentException When the register or schema is not a stored row.
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md
	 */
	#[\Override]
	public function exportToPdf(ObjectExportRequest $request): string {
		$this->assertPdfAvailable();

		return $this->pdfFor(request: ExportRequest::fromContract(request: $request));
	}//end exportToPdf()

	/**
	 * Export one request to PDF: one table section, or one per schema of the register when no schema is given.
	 *
	 * @param ExportRequest $request What to export and for whom.
	 *
	 * @return string Raw PDF bytes
	 *
	 * @throws ExportTooLargeException When the object count exceeds {@see self::MAX_PDF_EXPORT_ROWS}.
	 * @throws OfficeServerRequiredException When no office server converts to PDF.
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md
	 */
	public function pdfFor(ExportRequest $request): string {
		$this->assertPdfAvailable();

		// Capture register context so getHeaders/getObjectValue can emit
		// per-language columns for translatable properties, same as the
		// Excel/CSV pipeline.
		$this->contextRegister = $request->register;

		$uid = $request->currentUser?->getUID();
		if ($request->register !== null && $request->schema === null) {
			return $this->renderPdfDocument(sections: $this->buildPdfSectionsForRegister(request: $request), uid: $uid);
		}

		$objects = $this->fetchObjectsForExport(request: $request);
		$this->guardPdfRowCap(rowCount: count($objects));

		return $this->renderPdfDocument(sections: [$this->buildPdfSection(request: $request, objects: $objects)], uid: $uid);
	}//end pdfFor()

	/**
	 * Render a table of rows the caller already read as a PDF
	 *
	 * For a caller whose read is not a Nextcloud user's search, such as a
	 * portal resident's scoped collection (portaliq#765): pdfFor() fetches
	 * its own objects with the Nextcloud user's RBAC and only `@self.` filters,
	 * so it cannot render that read. This renders what it is given, through the
	 * same office conversion and under the same row cap, and reads nothing itself.
	 *
	 * @param RowsTable $table The title, columns and rows.
	 *
	 * @return string The PDF bytes.
	 *
	 * @throws ExportTooLargeException When there are more rows than {@see self::MAX_PDF_EXPORT_ROWS}.
	 * @throws OfficeServerRequiredException When no office server converts to PDF.
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md
	 */
	public function renderTableToPdf(RowsTable $table): string {
		$this->assertPdfAvailable();

		$this->guardPdfRowCap(rowCount: count($table->rows));

		// No Nextcloud user asked for this table: the instance default house style applies.
		return $this->renderPdfDocument(sections: [(new RowsPdfSection())->build(table: $table)], uid: null);
	}//end renderTableToPdf()

	/**
	 * Render one record as a PDF: each field the user may read, with its label and value.
	 *
	 * The caller has already read the record with the user's rights; this
	 * leaves out every field the user may not read (property-level RBAC, with
	 * the record's own data for conditional rules) and every field marked not
	 * visible, and masks explicit-reveal fields as the list export does. The
	 * house style of the requesting user applies, as for a list export.
	 *
	 * @param ObjectEntity                       $object The record, read with the user's rights.
	 * @param array{schema: Schema, user: ?IUser} $reader Its schema, and the requesting user (null for the
	 *                                                    instance default house style).
	 *
	 * @return string The PDF bytes.
	 *
	 * @throws OfficeServerRequiredException When no office server converts to PDF.
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ExplicitReveal's rules are pure functions.
	 */
	public function recordToPdf(ObjectEntity $object, array $reader): string {
		$this->assertPdfAvailable();

		$schema = $reader['schema'];
		$this->maskedColumns = array_fill_keys($this->reveal->explicitProperties(schema: $schema), true);
		$rows  = new RecordPdfRows(
			readable: $this->propertyReadable(schema: $schema, data: $object->getObject()),
			value: fn (string $name): ?string => $this->getObjectValue(object: $object, header: $name)
		);
		$table = $rows->table(
			title: (string) ($object->getName() ?? $object->getUuid() ?? 'Record'),
			uuid: $object->getUuid(),
			properties: $schema->getProperties()
		);

		return $this->renderPdfDocument(sections: [(new RowsPdfSection())->build(table: $table)], uid: $reader['user']?->getUID());
	}//end recordToPdf()

	/**
	 * Whether the current user may read a property of a record, by name.
	 *
	 * @param Schema               $schema The record's schema.
	 * @param array<string, mixed> $data   The record's data.
	 *
	 * @return \Closure(string): bool The check.
	 */
	private function propertyReadable(Schema $schema, array $data): \Closure {
		return fn (string $name): bool => $this->propertyRbacHandler->canReadProperty(
			property: new SchemaProperty(schema: $schema, name: $name),
			request: new PropertyAccessRequest(object: $data)
		);
	}//end propertyReadable()

	/**
	 * Render a table a caller in another component built as a PDF, as renderTableToPdf() does.
	 *
	 * @param string                           $title      The heading above the table.
	 * @param array<int|string, string>        $columns    Column keys to labels, or a list of keys that are their own labels.
	 * @param array<int, array<string, mixed>> $rows       The rows, each keyed by column key.
	 * @param bool                             $wholeCells True to print every cell whole instead of cut to the object export's length.
	 *
	 * @return string The PDF bytes.
	 *
	 * @throws ExportTooLargeException When there are more rows than {@see self::MAX_PDF_EXPORT_ROWS}.
	 * @throws OfficeServerRequiredException When no office server converts to PDF.
	 *
	 * @spec openspec/changes/archive/2026-12-05-notes-leaf-rich-text-lock-export/specs/object-interactions/spec.md#requirement-an-objects-notes-export-as-a-journal-sheet
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Port other components call; dropping the flag's default would break their calls.
	 */
	#[\Override]
	public function renderRowsToPdf(string $title, array $columns, array $rows, bool $wholeCells=false): string {
		return $this->renderTableToPdf(table: new RowsTable(title: $title, columns: $columns, rows: $rows, wholeCells: $wholeCells));
	}//end renderRowsToPdf()

	/**
	 * Build one PDF section per schema for a register-level export (no
	 * single schema selected), mirroring `exportToExcel()`'s
	 * one-sheet-per-schema behaviour. The row-count cap is enforced on the
	 * combined total across all schemas before any section HTML is built.
	 *
	 * @param ExportRequest $request The register-level export; its schema is null.
	 *
	 * @return string[] One HTML section fragment per schema.
	 *
	 * @throws ExportTooLargeException When the combined object count exceeds {@see self::MAX_PDF_EXPORT_ROWS}.
	 */
	private function buildPdfSectionsForRegister(ExportRequest $request): array {
		$sectionInput = $this->pdfSectionInputs(request: $request);

		$sections = [];
		foreach ($sectionInput as $input) {
			$sections[] = $this->buildPdfSection(request: $input['request'], objects: $input['objects']);
		}

		return $sections;
	}//end buildPdfSectionsForRegister()

	/**
	 * Each schema's request and objects for a register PDF, refused past the row cap before any section renders.
	 *
	 * @param ExportRequest $request The register export.
	 *
	 * @return array<int, array{request: ExportRequest, objects: array}> The inputs.
	 */
	private function pdfSectionInputs(ExportRequest $request): array {
		$sectionInput = [];
		$totalRows = 0;
		foreach ($this->getSchemasForRegister(register: $request->register) as $schemaItem) {
			$schemaRequest = $this->schemaRequest(request: $request, schema: $schemaItem);
			$objects = $this->fetchObjectsForExport(request: $schemaRequest);
			$totalRows += count($objects);
			$sectionInput[] = ['request' => $schemaRequest, 'objects' => $objects];
		}

		$this->guardPdfRowCap(rowCount: $totalRows);

		return $sectionInput;
	}//end pdfSectionInputs()

	/**
	 * Guard the PDF row-count cap.
	 *
	 * Extracted as its own method (rather than inlined at each call site)
	 * so the boundary condition can be unit-tested directly without
	 * building a document of thousands of rows.
	 *
	 * @param int $rowCount The object count to check against {@see self::MAX_PDF_EXPORT_ROWS}.
	 *
	 * @return void
	 *
	 * @throws ExportTooLargeException When `$rowCount` exceeds the configured cap.
	 */
	private function guardPdfRowCap(int $rowCount): void {
		if ($rowCount > self::MAX_PDF_EXPORT_ROWS) {
			throw new ExportTooLargeException(rowCount: $rowCount, maxRows: self::MAX_PDF_EXPORT_ROWS);
		}
	}//end guardPdfRowCap()

	/**
	 * The properties a PDF report breaks the objects down by, in order of preference.
	 */
	private const PDF_BREAKDOWN_PROPERTIES = ['status', 'state', 'lifecycle', 'statusCode'];

	/**
	 * The summary block of a PDF report: the applied filters, and the objects
	 * broken down by their status with counts and percentages
	 * (rapportage-bi-export, "Export to PDF as a formatted report").
	 *
	 * The breakdown uses the first of PDF_BREAKDOWN_PROPERTIES that is an
	 * exported column, so a property the caller may not read, or a masked one,
	 * is never summarised.
	 *
	 * @param ExportRequest $request What is exported.
	 * @param ExportTable   $table   The exported columns and objects.
	 *
	 * @return string The HTML fragment, empty when there is nothing to summarise.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-export-in-csv-excel-pdf-and-ods-formats
	 */
	private function pdfSummary(ExportRequest $request, ExportTable $table): string {
		$html = $this->pdfFilterLine(filters: $request->filters);

		$property = $this->pdfBreakdownProperty(headers: $table->headers);
		if ($property === null || $table->objects === []) {
			return $html;
		}

		return $html.$this->pdfBreakdownTable(property: $property, objects: $table->objects);
	}//end pdfSummary()

	/**
	 * The "Filters:" line of a PDF report: its scalar, non-underscore filters, or nothing.
	 *
	 * @param array<array-key, mixed> $filters The export's filters.
	 *
	 * @return string
	 */
	private function pdfFilterLine(array $filters): string {
		$lines = [];
		foreach ($filters as $key => $value) {
			if (is_scalar($value) === true && str_starts_with((string)$key, '_') === false) {
				$lines[] = $key . ' = ' . (string)$value;
			}
		}

		if ($lines === []) {
			return '';
		}

		return '<p class="meta">Filters: ' . htmlspecialchars(implode('; ', $lines), ENT_QUOTES, 'UTF-8') . '</p>';
	}//end pdfFilterLine()

	/**
	 * The breakdown table of a PDF report: per value of `$property`, its count and share,
	 * most frequent first, and a total row.
	 *
	 * @param string             $property The property the objects are broken down by.
	 * @param ObjectEntity[]     $objects  The exported objects, at least one.
	 *
	 * @return string
	 */
	private function pdfBreakdownTable(string $property, array $objects): string {
		$counts = self::breakdownCounts(property: $property, objects: $objects);
		$total  = count($objects);
		$html  = '<table class="summary"><thead><tr><th>' . htmlspecialchars($property, ENT_QUOTES, 'UTF-8')
			. '</th><th>Count</th><th>%</th></tr></thead><tbody>';
		foreach ($counts as $label => $count) {
			$html .= '<tr><td>' . htmlspecialchars((string)$label, ENT_QUOTES, 'UTF-8') . '</td><td>' . $count . '</td><td>'
				. number_format((($count * 100) / $total), 1, '.', '') . '%</td></tr>';
		}

		return $html . '<tr><td>Total</td><td>' . $total . '</td><td>100.0%</td></tr></tbody></table>';
	}//end pdfBreakdownTable()

	/**
	 * How many objects carry each value of a property, most frequent first; blank and non-scalar values count as `(none)`.
	 *
	 * @param string             $property The property.
	 * @param array<ObjectEntity> $objects  The objects.
	 *
	 * @return array<string, int> The count per label.
	 */
	private static function breakdownCounts(string $property, array $objects): array {
		$counts = [];
		foreach ($objects as $object) {
			$value = ($object->getObject()[$property] ?? null);
			$label = '(none)';
			if (is_scalar($value) === true && (string)$value !== '') {
				$label = (string)$value;
			}

			$counts[$label] = (($counts[$label] ?? 0) + 1);
		}

		arsort($counts);

		return $counts;
	}//end breakdownCounts()

	/**
	 * The property a PDF report breaks the objects down by: the first breakdown
	 * property that is an exported, unmasked column.
	 *
	 * @param array<int|string, int|string> $headers The exported columns.
	 *
	 * @return string|null The property, or null when none is exported.
	 */
	private function pdfBreakdownProperty(array $headers): ?string {
		foreach (self::PDF_BREAKDOWN_PROPERTIES as $property) {
			if (in_array($property, $headers, true) === true && isset($this->maskedColumns[$property]) === false) {
				return $property;
			}
		}

		return null;
	}//end pdfBreakdownProperty()

	/**
	 * Build the escaped HTML for a single schema's export section.
	 *
	 * @param ExportRequest  $request The export; its register and schema title the section, its user drives header visibility.
	 * @param ObjectEntity[] $objects The already-fetched, already-capped object set for this section.
	 *
	 * @return string Escaped HTML for the section (title, meta line, table).
	 */
	private function buildPdfSection(ExportRequest $request, array $objects): string {
		$table = $this->exportTable(
			headers: $this->getHeaders(request: $request, leftOut: $request->personalPropertiesLeftOut()),
			objects: $objects
		);

		return '<div class="pdf-section">'
			. $this->pdfSectionHead(request: $request, count: count($objects))
			. $this->pdfSummary(request: $request, table: $table)
			. $this->pdfTableHtml(table: $table)
			. '</div>';
	}//end buildPdfSection()

	/**
	 * The escaped title and meta line (export time, object count) of a PDF section.
	 *
	 * @param ExportRequest $request The export; its register and schema title the section.
	 * @param int           $count   How many objects the section holds.
	 *
	 * @return string Escaped HTML for the heading and the meta line.
	 */
	private function pdfSectionHead(ExportRequest $request, int $count): string {
		$timestamp = (new DateTime())->format('Y-m-d H:i:s');

		return '<h1>' . htmlspecialchars($this->pdfSectionTitle(request: $request), ENT_QUOTES, 'UTF-8') . '</h1>'
			. '<p class="meta">'
			. 'Exported: ' . htmlspecialchars($timestamp, ENT_QUOTES, 'UTF-8')
			. ' &middot; Objects: ' . $count
			. '</p>';
	}//end pdfSectionHead()

	/**
	 * The escaped HTML table of a PDF section: one header cell per column, one row per object.
	 *
	 * @param ExportTable $table The exported columns and objects.
	 *
	 * @return string Escaped HTML for the table.
	 */
	private function pdfTableHtml(ExportTable $table): string {
		$html = '<table><thead><tr>';
		foreach ($table->headers as $header) {
			$html .= '<th>' . htmlspecialchars((string)$header, ENT_QUOTES, 'UTF-8') . '</th>';
		}

		$html .= '</tr></thead><tbody>';
		foreach ($table->objects as $object) {
			$html .= $this->pdfRowHtml(table: $table, object: $object);
		}

		return $html . '</tbody></table>';
	}//end pdfTableHtml()

	/**
	 * One escaped table row of a PDF section, its cell values truncated.
	 *
	 * @param ExportTable  $table  The exported columns.
	 * @param ObjectEntity $object The object the row shows.
	 *
	 * @return string Escaped HTML for the row.
	 */
	private function pdfRowHtml(ExportTable $table, ObjectEntity $object): string {
		$html = '<tr>';
		foreach ($this->rowValues(table: $table, object: $object) as $value) {
			$html .= '<td>' . htmlspecialchars($this->truncatePdfCellValue(value: $value), ENT_QUOTES, 'UTF-8') . '</td>';
		}

		return $html . '</tr>';
	}//end pdfRowHtml()

	/**
	 * The heading of a PDF section: the register and schema titles, or "Export".
	 *
	 * @param ExportRequest $request The export the section shows.
	 *
	 * @return string The unescaped title.
	 */
	private function pdfSectionTitle(ExportRequest $request): string {
		$titleParts = [];
		if ($request->register !== null) {
			$titleParts[] = $request->register->getTitle() ?? $request->register->getSlug() ?? 'Register';
		}

		if ($request->schema !== null) {
			$titleParts[] = $request->schema->getTitle() ?? $request->schema->getSlug() ?? 'Schema';
		}

		$title = implode(' — ', $titleParts);
		if ($title === '') {
			return 'Export';
		}

		return $title;
	}//end pdfSectionTitle()

	/**
	 * Truncate a cell value for PDF display so a single long value cannot
	 * blow out the table layout or the render time.
	 *
	 * @param string|null $value The raw cell value.
	 *
	 * @return string The value, truncated to 200 characters with an ellipsis if longer.
	 */
	private function truncatePdfCellValue(?string $value): string {
		if ($value === null) {
			return '';
		}

		$maxLength = 200;
		if (mb_strlen($value) > $maxLength) {
			return mb_substr($value, 0, $maxLength) . '…';
		}

		return $value;
	}//end truncatePdfCellValue()

	/**
	 * The same export narrowed to one schema of its register.
	 *
	 * @param ExportRequest $request The register-level export.
	 * @param Schema        $schema  One schema of that register.
	 *
	 * @return ExportRequest
	 */
	private function schemaRequest(ExportRequest $request, Schema $schema): ExportRequest {
		return new ExportRequest(register: $request->register, schema: $schema, filters: $request->filters, currentUser: $request->currentUser);
	}//end schemaRequest()

	/**
	 * Refuse PDF output when no office server converts to PDF.
	 *
	 * @return void
	 *
	 * @throws OfficeServerRequiredException When no office server converts to PDF.
	 */
	private function assertPdfAvailable(): void {
		if ($this->isPdfAvailable() === false) {
			throw new OfficeServerRequiredException();
		}
	}//end assertPdfAvailable()

	/**
	 * Whether PDF output is possible: an office server converts ODT to PDF.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md
	 */
	#[\Override]
	public function isPdfAvailable(): bool {
		return $this->officeConverter?->isAvailable() === true;
	}//end isPdfAvailable()

	/**
	 * Render one or more section HTML fragments into a single A4-landscape PDF.
	 *
	 * The sections are written as one ODT, each section on a new page, and the
	 * office server converts it to PDF.
	 *
	 * The requesting user's house style, when thematiq offers one, colours the
	 * table header, adds the footer lines, puts the logo in the page header and
	 * embeds its heading and body fonts where they can be embedded (a role whose
	 * font cannot be keeps the default font); without one the layout is the plain one, and a profile that cannot be
	 * read never fails the export.
	 *
	 * @param string[]    $sections Escaped HTML fragments, one per schema section.
	 * @param string|null $uid      The requesting user, or null for the instance default house style.
	 *
	 * @return string Raw PDF bytes.
	 *
	 * @throws OfficeServerRequiredException When no office server converts to PDF.
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-pdf-export-carries-the-organisations-house-style
	 */
	private function renderPdfDocument(array $sections, ?string $uid): string {
		if ($this->officeConverter === null) {
			throw new OfficeServerRequiredException();
		}

		$odt = (new OdtWriter())->fromHtml(
			html: implode('', $sections),
			landscape: true,
			houseStyle: $this->houseStyleFor(uid: $uid)
		);

		return $this->officeConverter->odtToPdf(odtBytes: $odt);
	}//end renderPdfDocument()

	/**
	 * The house style of a user's documents: their style profile, its logo and its fonts.
	 *
	 * @param string|null $uid The user, or null for the default profile.
	 *
	 * @return OdtHouseStyle|null The style, or null for none.
	 */
	private function houseStyleFor(?string $uid): ?OdtHouseStyle {
		$profile = $this->documentStyle?->forUser(uid: $uid);

		return OdtHouseStyle::withFonts(
			style: OdtHouseStyle::withLogo(
				style: OdtHouseStyle::fromProfile(profile: $profile),
				logo: $this->documentStyle?->logo(profile: $profile)
			),
			fonts: ($this->documentStyle?->fonts(profile: $profile) ?? [])
		);
	}//end houseStyleFor()

	/**
	 * Build an empty import template spreadsheet for a schema
	 *
	 * Generates a spreadsheet that contains only the header row derived from the
	 * schema's properties (the same headers `exportToExcel` would emit), with no
	 * data rows. The returned spreadsheet can be written to either XLSX or CSV.
	 *
	 * @param ObjectExportRequest $request The register context (translation columns), the schema whose property keys become the header row
	 *                                     (required), and the user (admin metadata columns).
	 *
	 * @return Spreadsheet Spreadsheet with a single sheet containing only header cells
	 *
	 * @throws \InvalidArgumentException When the request names no schema, or the register or schema is not a stored row.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#import-templates-must-be-downloadable-per-schema (builds a header-only
	 *       template spreadsheet from a schema's properties, with register-context per-language column expansion)
	 */
	#[\Override]
	public function buildTemplateSpreadsheet(ObjectExportRequest $request): Spreadsheet {
		return $this->templateSpreadsheetFor(request: $this->templateRequest(request: $request));
	}//end buildTemplateSpreadsheet()

	/**
	 * Build an empty import template spreadsheet for the request's schema
	 *
	 * @param ExportRequest $request The register context, the schema whose property keys become the header row, and the user.
	 *
	 * @return Spreadsheet Spreadsheet with a single sheet containing only header cells
	 *
	 * @spec openspec/specs/data-import-export/spec.md#import-templates-must-be-downloadable-per-schema (builds a header-only
	 *       template spreadsheet from a schema's properties, with register-context per-language column expansion)
	 */
	public function templateSpreadsheetFor(ExportRequest $request): Spreadsheet {
		// Capture register context so getHeaders can emit per-language
		// `field_lang` columns for translatable properties.
		$this->contextRegister = $request->register;

		$spreadsheet = new Spreadsheet();
		$spreadsheet->removeSheetByIndex(0);
		$sheet = $spreadsheet->createSheet();
		$sheet->setTitle(SheetTitle::for(spreadsheet: $spreadsheet, slug: $request->schema?->getSlug()));

		foreach ($this->getHeaders(request: $request) as $col => $header) {
			SpreadsheetCell::set(sheet: $sheet, coordinate: $col . '1', value: $header);
		}

		return $spreadsheet;
	}//end templateSpreadsheetFor()

	/**
	 * Render an empty CSV import template for a schema
	 *
	 * Emits a UTF-8 BOM-prefixed CSV string containing only the header row
	 * derived from the schema's properties. Mirrors the BOM convention used
	 * by the export pipeline so Excel opens the file with the correct encoding.
	 *
	 * @param ObjectExportRequest $request The register context, the schema whose property keys become the header row (required), and the user (admin
	 *                                     metadata columns).
	 *
	 * @return string CSV content with a UTF-8 BOM prefix and a single header row
	 *
	 * @throws \InvalidArgumentException When the request names no schema, or the register or schema is not a stored row.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#import-templates-must-be-downloadable-per-schema (renders the per-schema
	 *       import template as a UTF-8 BOM-prefixed CSV so Excel opens it correctly)
	 */
	#[\Override]
	public function buildTemplateCsv(ObjectExportRequest $request): string {
		return $this->templateCsvFor(request: $this->templateRequest(request: $request));
	}//end buildTemplateCsv()

	/**
	 * Render an empty CSV import template for the request's schema
	 *
	 * @param ExportRequest $request The register context, the schema whose property keys become the header row, and the user.
	 *
	 * @return string CSV content with a UTF-8 BOM prefix and a single header row
	 *
	 * @spec openspec/specs/data-import-export/spec.md#import-templates-must-be-downloadable-per-schema (renders the per-schema
	 *       import template as a UTF-8 BOM-prefixed CSV so Excel opens it correctly)
	 */
	public function templateCsvFor(ExportRequest $request): string {
		$writer = new Csv(SpreadsheetCell::forCsv(spreadsheet: $this->templateSpreadsheetFor(request: $request)));
		$writer->setUseBOM(true);

		ob_start();
		$writer->save('php://output');
		return (string) ob_get_clean();
	}//end templateCsvFor()

	/**
	 * The export request of an import template, which needs a schema.
	 *
	 * @param ObjectExportRequest $request The register context, schema and user of the template.
	 *
	 * @return ExportRequest The request over the stored register and schema rows.
	 *
	 * @throws InvalidArgumentException When the request names no schema, or a register or schema is not a stored row.
	 */
	private function templateRequest(ObjectExportRequest $request): ExportRequest {
		if ($request->schema === null) {
			throw new InvalidArgumentException('An import template needs a schema.');
		}

		return ExportRequest::fromContract(request: $request);
	}//end templateRequest()

	/**
	 * Populate a worksheet with data
	 *
	 * Uses a two-pass approach for optimal UUID-to-name resolution:
	 * 1. First pass: collect all UUIDs from relation columns across all objects
	 * 2. One bulk CacheHandler::getMultipleObjectNames() call
	 * 3. Second pass: populate the sheet with data and resolved names
	 *
	 * @param Spreadsheet   $spreadsheet The spreadsheet to populate
	 * @param ExportRequest $request     The register, schema, filters and user of this sheet
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-system-must-support-structured-export-to-csv-excel-xlsx-json-xml-and-ods-formats
	 *       (the sheet title is one the workbook accepts, whatever the slug)
	 */
	private function populateSheet(Spreadsheet $spreadsheet, ExportRequest $request): void {
		// Capture register context so getHeaders / getObjectValue can
		// emit / read per-language `field_lang` columns for translatable
		// properties (register-i18n Phase 3 wire-in).
		$this->contextRegister = $request->register;
		$sheet = $spreadsheet->createSheet();
		$sheet->setTitle(SheetTitle::for(spreadsheet: $spreadsheet, slug: $request->schema?->getSlug()));

		$headers = $this->getHeaders(request: $request, leftOut: $request->personalPropertiesLeftOut());
		foreach ($headers as $col => $header) {
			SpreadsheetCell::set(sheet: $sheet, coordinate: $col . '1', value: $header);
		}

		$objects = $this->fetchObjectsForExport(request: $request);

		$this->writeObjectRows(sheet: $sheet, table: $this->exportTable(headers: $headers, objects: $objects));
	}//end populateSheet()

	/**
	 * How many objects an export with these filters would carry.
	 *
	 * Used where the produced artefact cannot be counted after the fact. A
	 * rendered pdf is a box tree, not rows, so the audit trail would otherwise
	 * have to name a guess. Every other format counts off its own
	 * bytes, which is one query cheaper and cannot drift from the file.
	 *
	 * @param ObjectExportRequest $request The register, schema and filters to count; the user is not used.
	 *
	 * @return int The object count this export would write.
	 *
	 * @throws \InvalidArgumentException When the register or schema is not a stored row.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	#[\Override]
	public function countExportRows(ObjectExportRequest $request): int {
		return count($this->fetchObjectsForExport(request: ExportRequest::fromContract(request: $request)));
	}//end countExportRows()

	/**
	 * The objects an export with these filters would carry.
	 *
	 * The export profile projects its own field set onto these, so it needs the
	 * entities rather than a written file. Selection stays here: one place
	 * decides what an export sees, and RBAC and multi-tenancy are applied in it.
	 *
	 * @param ExportRequest $request The register, schema and filters to select by.
	 *
	 * @return ObjectEntity[] The objects this export would write.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function fetchExportObjects(ExportRequest $request): array {
		return $this->fetchObjectsForExport(request: $request);
	}//end fetchExportObjects()

	/**
	 * Fetch all objects matching the given register, schema and filters for export.
	 *
	 * Builds the query with RBAC, multi-tenancy and metadata filters, then returns
	 * the full result set (high limit, no pagination).
	 *
	 * @param ExportRequest $request The register, schema and request filters to select by.
	 *
	 * @return ObjectEntity[] Array of matching object entities.
	 */
	private function fetchObjectsForExport(ExportRequest $request): array {
		$selection = $this->exportSelection(request: $request);
		$query     = self::pagedQuery(query: $selection['query'], request: $request);

		$search = fn (): array => $this->objectService->searchObjects(
			query: $query,
			_rbac: true,
			// Apply RBAC filtering.
			_multitenancy: $selection['multitenancy'],
			// Apply multi-tenancy filtering (respects explicit _multi parameter).
			options: new SearchOptions(selection: new ObjectSelection(ids: $selection['ids']))
		);

		if ($this->processAudit === null) {
			return $search();
		}

		return $this->processAudit->run(run: new RevealingProcess(process: 'export', runId: Uuid::v4()->toRfc4122()), operation: $search);
	}//end fetchObjectsForExport()

	/**
	 * The selection query, narrowed to one page when the export is bounded.
	 *
	 * @param array<string, mixed> $query   The selection query.
	 * @param ExportRequest        $request The export.
	 *
	 * @return array<string, mixed> The query to run.
	 */
	private static function pagedQuery(array $query, ExportRequest $request): array {
		$page = $request->page();
		if ($page !== null) {
			// A bounded export (design D-4) reads one page of the same selection.
			$query['_limit']  = $page->size;
			$query['_offset'] = (($page->number - 1) * $page->size);
		}

		return $query;
	}//end pagedQuery()

	/**
	 * How many objects the export's selection holds over all its pages.
	 *
	 * The same selection {@see fetchObjectsForExport()} reads, under the same
	 * RBAC and multi-tenancy, counted rather than read, so a paged export can
	 * say how many rows and pages there are without loading them.
	 *
	 * @param ExportRequest $request The register, schema, filters and user of the export.
	 *
	 * @return int The number of matching objects.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function countExportTotal(ExportRequest $request): int {
		$selection = $this->exportSelection(request: $request);
		$query     = $selection['query'];
		unset($query['_limit'], $query['_offset']);

		return $this->objectService->countSearchObjects(
			query: $query,
			_rbac: true,
			_multitenancy: $selection['multitenancy'],
			selection: new ObjectSelection(ids: $selection['ids'])
		);
	}//end countExportTotal()

	/**
	 * The search an export runs: the query, the multi-tenancy flag and the selected ids.
	 *
	 * @param ExportRequest $request The register, schema, filters and user of the export.
	 *
	 * @return array{query: array<string, mixed>, multitenancy: bool, ids: array<int, string>|null}
	 */
	private function exportSelection(ExportRequest $request): array {
		$filters = $request->filters;

		[$metaFilters, $propertyFilters] = self::splitFilters(filters: $filters);
		// A metadata filter is applied after the register and schema, as it always was.
		$objectFilters = array_replace(self::scopeFilters(request: $request), $metaFilters);

		// `_multi` may narrow an export to the organisation for anyone, but only
		// an administrator may lift the organisation boundary with it.
		$isAdmin = $this->isUserAdmin(user: $request->currentUser);
		$multitenancy = (self::requestedMultitenancy(filters: $filters) === true || $isAdmin === false);
		$multiExplicitlySet = self::multiExplicitlySet(filters: $filters, isAdmin: $isAdmin);

		// Use ObjectService::searchObjects directly with proper RBAC and multi-tenancy filtering.
		// An export needs every row, so it asks for no limit: a number would be
		// cut at the page bound on the multi-schema paths.
		// The export's own keys come first, so no property filter can replace them.
		$query = [
			'@self' => $objectFilters,
			'_limit' => false,
			'_includeDeleted' => false,
			'_multitenancy_explicit' => $multiExplicitlySet,
		] + $propertyFilters;

		return ['query' => $query, 'multitenancy' => $multitenancy, 'ids' => self::selectedIds(filters: $filters)];
	}//end exportSelection()

	/**
	 * The register and schema filters of an export, for MagicMapper->findAll().
	 *
	 * @param ExportRequest $request The export.
	 *
	 * @return array<string, mixed> The `register` and `schema` ids the export names.
	 */
	private static function scopeFilters(ExportRequest $request): array {
		$objectFilters = [];
		if ($request->register !== null) {
			$objectFilters['register'] = $request->register->getId();
		}

		if ($request->schema !== null) {
			$objectFilters['schema'] = $request->schema->getId();
		}

		return $objectFilters;
	}//end scopeFilters()

	/**
	 * Whether the export's `_multi` choice counts as explicitly set: given, and by an admin or narrowing.
	 *
	 * @param array<string, mixed> $filters The export filters.
	 * @param bool                 $isAdmin Whether the exporting user is an administrator.
	 *
	 * @return bool True when the multi-tenancy choice is explicit.
	 */
	private static function multiExplicitlySet(array $filters, bool $isAdmin): bool {
		if (isset($filters['_multi']) === false && isset($filters['multi']) === false) {
			return false;
		}

		return $isAdmin === true || self::requestedMultitenancy(filters: $filters) === true;
	}//end multiExplicitlySet()

	/**
	 * The ids an export is narrowed to, or null for no narrowing.
	 *
	 * `_ids` (a list or a comma-separated string) narrows the export to the
	 * selected objects; RBAC and multitenancy still apply to each.
	 *
	 * @param array<string, mixed> $filters The export filters.
	 *
	 * @return array<int, string>|null The ids, or null.
	 */
	private static function selectedIds(array $filters): ?array {
		$selected = implode(',', array_map('strval', (array) ($filters['_ids'] ?? [])));
		$selectedIds = array_values(array_filter(array_map('trim', explode(',', $selected)), static fn (string $id): bool => $id !== ''));
		if ($selectedIds === []) {
			return null;
		}

		return $selectedIds;
	}//end selectedIds()

	/**
	 * The request filters split into `@self` metadata filters and property filters.
	 *
	 * A property filter narrows the export as it narrows the list it came from;
	 * it used to be skipped, so a filtered list exported every row the caller
	 * could read (openregister#4088). The route's own parameters and
	 * `_`-prefixed controls are not filters.
	 *
	 * @param array<string, mixed> $filters The export filters.
	 *
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>} The metadata filters (without `@self.`), and the property filters.
	 */
	private static function splitFilters(array $filters): array {
		$metaFilters     = [];
		$propertyFilters = [];
		foreach ($filters as $key => $value) {
			$key = (string) $key;
			if (str_starts_with($key, '@self.') === true) {
				$metaFilters[substr($key, 6)] = $value;
				continue;
			}

			if (self::isPropertyFilter(key: $key) === true) {
				$propertyFilters[$key] = $value;
			}
		}

		return [$metaFilters, $propertyFilters];
	}//end splitFilters()

	/**
	 * Whether an export parameter filters on a property: not a `_` control, not `@`-metadata, not a route parameter.
	 *
	 * @param string $key The parameter name.
	 *
	 * @return bool True when the parameter is a property filter.
	 */
	private static function isPropertyFilter(string $key): bool {
		return str_starts_with($key, '_') === false && str_starts_with($key, '@') === false
			&& in_array($key, self::NON_FILTER_EXPORT_PARAMS, true) === false;
	}//end isPropertyFilter()

	/**
	 * The multitenancy an export's filters ask for: `_multi`, else `multi`, else on.
	 *
	 * @param array<string, mixed> $filters The export filters.
	 *
	 * @return bool
	 */
	private static function requestedMultitenancy(array $filters): bool {
		if (isset($filters['_multi']) === true) {
			return filter_var($filters['_multi'], FILTER_VALIDATE_BOOLEAN);
		}

		if (isset($filters['multi']) === true) {
			return filter_var($filters['multi'], FILTER_VALIDATE_BOOLEAN);
		}

		return true;
	}//end requestedMultitenancy()

	/**
	 * Identify which header columns are name-companion columns (prefixed with _).
	 *
	 * @param array $headers The header map keyed by column letter.
	 *
	 * @return array Map of column letter to source property name for companion columns.
	 */
	private function identifyNameCompanionColumns(array $headers): array {
		$nameColumns = [];
		foreach ($headers as $col => $header) {
			if (str_starts_with($header, '_') === true && str_starts_with($header, '@') === false) {
				// This is a companion name column; the source property is the header without the _ prefix.
				$nameColumns[$col] = substr($header, 1);
			}
		}

		return $nameColumns;
	}//end identifyNameCompanionColumns()

	/**
	 * Bulk resolve UUIDs to human-readable names for relation columns.
	 *
	 * Pre-seeds the map from already-loaded objects, collects all referenced UUIDs
	 * from relation columns, and resolves any remaining via the cache handler.
	 *
	 * @param ObjectEntity[] $objects The full set of exported objects.
	 * @param array $nameColumns Map of column letter to source property name.
	 *
	 * @return array Map of UUID string to human-readable name.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function resolveUuidNameMap(array $objects, array $nameColumns): array {
		if (empty($nameColumns) === true) {
			return [];
		}

		$uuidToNameMap = $this->namesOfLoadedObjects(objects: $objects);
		$allUuids      = $this->relationUuids(objects: $objects, nameColumns: $nameColumns);

		// Only resolve UUIDs not already in the pre-seeded map.
		$uniqueUuids = array_unique($allUuids);
		$externalUuids = array_diff($uniqueUuids, array_keys($uuidToNameMap));

		if (empty($externalUuids) === false) {
			$externalNames = $this->cacheHandler->getMultipleObjectNames(array_values($externalUuids));
			$uuidToNameMap = array_merge($uuidToNameMap, $externalNames);
		}

		return $uuidToNameMap;
	}//end resolveUuidNameMap()

	/**
	 * Map the UUID of every already-loaded object to its name, so self-references need no lookup.
	 *
	 * @param ObjectEntity[] $objects The full set of exported objects.
	 *
	 * @return array<string, string> Map of UUID to name, for objects that have both.
	 */
	private function namesOfLoadedObjects(array $objects): array {
		$names = [];
		foreach ($objects as $object) {
			$uuid = $object->getUuid();
			$name = $object->getName();
			if ($uuid !== null && $name !== null) {
				$names[$uuid] = $name;
			}
		}

		return $names;
	}//end namesOfLoadedObjects()

	/**
	 * Collect every UUID referenced from the relation columns of the exported objects.
	 *
	 * @param ObjectEntity[] $objects     The full set of exported objects.
	 * @param array          $nameColumns Map of column letter to source property name.
	 *
	 * @return string[] The referenced UUIDs, duplicates included.
	 */
	private function relationUuids(array $objects, array $nameColumns): array {
		$allUuids = [];
		foreach ($objects as $object) {
			$objectData = $object->getObject();
			foreach ($nameColumns as $sourceProperty) {
				$value = $objectData[$sourceProperty] ?? null;
				if ($value !== null) {
					$this->collectUuids(value: $value, allUuids: $allUuids);
				}
			}
		}

		return $allUuids;
	}//end relationUuids()

	/**
	 * The table of one section: its objects, columns and resolved relation names.
	 *
	 * @param array          $headers Header map keyed by column letter.
	 * @param ObjectEntity[] $objects The objects of the section.
	 *
	 * @return ExportTable
	 */
	private function exportTable(array $headers, array $objects): ExportTable {
		$nameColumns = $this->identifyNameCompanionColumns(headers: $headers);

		return new ExportTable(
			objects: $objects,
			headers: $headers,
			nameColumns: $nameColumns,
			uuidToNameMap: $this->resolveUuidNameMap(objects: $objects, nameColumns: $nameColumns)
		);
	}//end exportTable()

	/**
	 * The cell values of one object's row keyed by column letter; companion name columns carry resolved names.
	 *
	 * @param ExportTable  $table  The section table.
	 * @param ObjectEntity $object The object of this row.
	 *
	 * @return array<string, string|null>
	 */
	private function rowValues(ExportTable $table, ObjectEntity $object): array {
		$objectData = $object->getObject();
		$values = [];
		foreach ($table->headers as $col => $header) {
			$values[$col] = $this->getObjectValue(object: $object, header: $header);
			if (isset($table->nameColumns[$col]) === true) {
				$rawValue = $objectData[$table->nameColumns[$col]] ?? null;
				$values[$col] = $this->resolveUuidsToNames(value: $rawValue, uuidToNameMap: $table->uuidToNameMap);
			}
		}

		return $values;
	}//end rowValues()

	/**
	 * Write object data rows to the spreadsheet, starting below the header row.
	 *
	 * @param \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet The worksheet to populate.
	 * @param ExportTable $table The section table.
	 *
	 * @return void
	 */
	private function writeObjectRows($sheet, ExportTable $table): void {
		$row = self::FIRST_DATA_ROW;
		foreach ($table->objects as $object) {
			foreach ($this->rowValues(table: $table, object: $object) as $col => $value) {
				SpreadsheetCell::set(sheet: $sheet, coordinate: $col . $row, value: $value);
			}

			$row++;
		}
	}//end writeObjectRows()

	/**
	 * Get headers for export
	 *
	 * Detects relation properties (containing UUIDs) from the schema and inserts
	 * companion _propertyName columns immediately after each relation column.
	 * These companion columns will contain human-readable names resolved from UUIDs.
	 *
	 * @param ExportRequest      $request The export: its optional schema, and the current user for permission checks.
	 * @param array<int, string> $leftOut The property names left out as personal data.
	 *
	 * @return (int|string)[]
	 *
	 * @psalm-return array<array-key>
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
	 * @SuppressWarnings(PHPMD.NPathComplexity)
	 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ExplicitReveal's rules are pure functions.
	 */
	private function getHeaders(ExportRequest $request, array $leftOut = []): array {
		$schema = $request->schema;
		// The export's explicit-reveal columns read masked, as on every other route.
		$this->maskedColumns = array_fill_keys($this->reveal->explicitProperties(schema: $schema), true);

		// The id column comes first and contains the uuid.
		$names = ['id'];
		if ($schema !== null) {
			$names = array_merge($names, $this->schemaColumns(schema: $schema, leftOut: $leftOut));
		}

		// REQUIREMENT: Add @self metadata fields only if user is admin.
		if ($this->isUserAdmin(user: $request->currentUser) === true) {
			$names = array_merge($names, self::adminMetadataColumns());
		}

		return self::byColumnLetter(names: $names);
	}//end getHeaders()

	/**
	 * The `@self.` metadata columns only an administrator's export carries.
	 *
	 * @return string[] One `@self.<field>` name per admin metadata field.
	 */
	private static function adminMetadataColumns(): array {
		$columns = [];
		foreach (NameList::read(file: self::ADMIN_METADATA_FIELDS_FILE) as $field) {
			$columns[] = '@self.'.$field;
		}

		return $columns;
	}//end adminMetadataColumns()

	/**
	 * Key column names by spreadsheet letter: A, B, ..., Z, AA, ...
	 *
	 * @param string[] $names The column names, in order.
	 *
	 * @return array<string, string> Letter to column name.
	 */
	private static function byColumnLetter(array $names): array {
		$headers = [];
		$col     = 'A';
		foreach ($names as $name) {
			$headers[$col] = $name;
			$col = str_increment($col);
		}

		return $headers;
	}//end byColumnLetter()

	/**
	 * The export columns of a schema's properties, in schema order.
	 *
	 * A translatable property gets one column per export language, so the CSV round-trips
	 * through TranslationCsvCodec; a relation property gets a companion `_<name>` column
	 * that carries the names resolved from its UUIDs.
	 *
	 * @param Schema             $schema  The schema to export
	 * @param array<int, string> $leftOut The property names left out as personal data.
	 *
	 * @return string[]
	 */
	private function schemaColumns(Schema $schema, array $leftOut): array {
		$properties = $schema->getProperties();
		$columns    = [];
		foreach ($properties as $fieldName => $property) {
			// The default headers and the personal-data properties left out (dossiq#5323).
			if (self::isLeftOut(fieldName: $fieldName, leftOut: $leftOut) === true
				|| $this->isVisibleProperty(schema: $schema, field: ['name' => (string) $fieldName, 'definition' => $property]) === false
			) {
				continue;
			}

			$columns = array_merge($columns, $this->propertyColumns(fieldName: $fieldName, property: $property));
		}

		return $columns;
	}//end schemaColumns()

	/**
	 * Whether a property is left out of the columns: a default header, or personal data left out.
	 *
	 * @param string             $fieldName The property name.
	 * @param array<int, string> $leftOut   The property names left out as personal data.
	 *
	 * @return bool True when the property gets no column of its own.
	 */
	private static function isLeftOut(string $fieldName, array $leftOut): bool {
		return in_array($fieldName, self::DEFAULT_HEADER_FIELDS, true) === true
			|| in_array($fieldName, $leftOut, true) === true;
	}//end isLeftOut()

	/**
	 * The columns of one visible property: one per export language when translatable,
	 * else the property key plus a `_<name>` companion for a relation.
	 *
	 * @param string               $fieldName The property name.
	 * @param array<string, mixed> $property  The property definition.
	 *
	 * @return string[] The property's columns, in order.
	 */
	private function propertyColumns(string $fieldName, array $property): array {
		if (($property['translatable'] ?? false) === true) {
			$columns = [];
			foreach ($this->resolveExportLanguages() as $long) {
				$columns[] = $fieldName.'_'.$long;
			}

			return $columns;
		}

		// Always use the property key as the header to ensure consistent data access.
		if ($this->isRelationProperty(property: $property) === true) {
			return [$fieldName, '_'.$fieldName];
		}

		return [$fieldName];
	}//end propertyColumns()

	/**
	 * Whether a schema property is visible in an export to the current user.
	 *
	 * Hidden: properties hidden on collection views or marked not visible, and properties
	 * the current user may not read. Property RBAC is checked against an empty object, so
	 * conditional match rules fail closed (the safe default for headers).
	 *
	 * @param Schema                                             $schema The schema the property belongs to
	 * @param array{name: string, definition: array<string, mixed>} $field  The property name and its definition
	 *
	 * @return bool
	 */
	private function isVisibleProperty(Schema $schema, array $field): bool {
		$property = $field['definition'];
		if (($property['hideOnCollection'] ?? false) === true || ($property['visible'] ?? true) === false) {
			return false;
		}

		return $this->propertyRbacHandler->canReadProperty(
			property: new SchemaProperty(schema: $schema, name: $field['name']),
			request: new PropertyAccessRequest(object: [])
		);
	}//end isVisibleProperty()

	/**
	 * Get value from object for given header
	 *
	 * @param ObjectEntity $object The object to get value from
	 * @param string $header The header to get value for
	 *
	 * @return string|null
	 *
	 * @SuppressWarnings(PHPMD.ExcessiveMethodLength) Complex multi-step value extraction logic
	 * @SuppressWarnings(PHPMD.NPathComplexity)       Value extraction requires many conditional type checks
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)  Multiple header prefix and value type conditions
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ExplicitReveal's rules are pure functions.
	 */
	private function getObjectValue(ObjectEntity $object, string $header): ?string {
		// Metadata headers: `@self.<field>`, and the legacy `_<field>`.
		foreach (['@self.', '_'] as $prefix) {
			if (str_starts_with(haystack: $header, needle: $prefix) === true) {
				return $this->metadataValue(object: $object, field: substr(string: $header, offset: strlen($prefix)));
			}
		}

		// The id column carries the uuid.
		if ($header === 'id') {
			return $object->getUuid();
		}

		return $this->propertyValue(object: $object, header: $header);
	}//end getObjectValue()

	/**
	 * The export value of an object's metadata field; an ISO 8601 timestamp is written as
	 * `Y-m-d H:i:s`.
	 *
	 * @param ObjectEntity $object The object to get the value from
	 * @param string       $field  The metadata field
	 *
	 * @return string|null
	 */
	private function metadataValue(ObjectEntity $object, string $field): ?string {
		$value = $object->getObjectArray()[$field] ?? null;
		if ($this->looksLikeIsoTimestamp(value: $value) === false) {
			return $this->convertValueToString(value: $value);
		}

		try {
			return (new DateTime($value))->format('Y-m-d H:i:s');
		} catch (Exception $e) {
			return $value;
		}
	}//end metadataValue()

	/**
	 * Whether a metadata value reads as an ISO 8601 UTC timestamp (a string holding a `T` and a `Z`).
	 *
	 * @param mixed $value The metadata value.
	 *
	 * @return bool True for a string with both markers.
	 *
	 * @psalm-assert-if-true string $value
	 */
	private function looksLikeIsoTimestamp(mixed $value): bool {
		return is_string($value) === true
			&& str_contains(haystack: $value, needle: 'T') === true
			&& str_contains(haystack: $value, needle: 'Z') === true;
	}//end looksLikeIsoTimestamp()

	/**
	 * The export value of an object's property column.
	 *
	 * A translatable `field_lang` column reads the language-keyed slot of the property
	 * (register-i18n Phase 3); an explicit-reveal column reads masked.
	 *
	 * @param ObjectEntity $object The object to get the value from
	 * @param string       $header The property column
	 *
	 * @return string|null
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ExplicitReveal's rules are pure functions.
	 */
	private function propertyValue(ObjectEntity $object, string $header): ?string {
		$objectData = $object->getObject();
		$longValue  = $this->extractLanguageSlot(objectData: $objectData, header: $header);
		if ($longValue !== null) {
			return $longValue;
		}

		$value = $objectData[$header] ?? null;
		if ($this->isMaskedValue(header: $header, value: $value) === true) {
			return $this->reveal->mask(value: $value);
		}

		return $this->convertValueToString(value: $value);
	}//end propertyValue()

	/**
	 * Whether a property value is written masked: its column is an explicit-reveal one and the value is not empty.
	 *
	 * @param string $header The property column.
	 * @param mixed  $value  The property value.
	 *
	 * @return bool True when the value is masked.
	 */
	private function isMaskedValue(string $header, mixed $value): bool {
		return isset($this->maskedColumns[$header]) === true && $value !== null && $value !== '';
	}//end isMaskedValue()

	/**
	 * Resolve the language list to use for translatable column emission.
	 *
	 * Priority: contextRegister languages → org-wide minimum [nl, en].
	 *
	 * @return string[]
	 */
	private function resolveExportLanguages(): array {
		if ($this->contextRegister !== null) {
			$registerLanguages = $this->contextRegister->getLanguages();
			if (is_array($registerLanguages) === true && count($registerLanguages) > 0) {
				return array_values(array_unique($registerLanguages));
			}
		}

		return ['nl', 'en'];
	}//end resolveExportLanguages()

	/**
	 * Extract `objectData[field][lang]` for a `field_lang` header.
	 *
	 * Returns null when the header doesn't match a known
	 * translatable-property + language pair.
	 *
	 * @param array<string, mixed> $objectData The object data.
	 * @param string $header The header name (field_lang).
	 *
	 * @return string|null The language slot value, or null if not present.
	 */
	private function extractLanguageSlot(array $objectData, string $header): ?string {
		$pair = $this->splitLanguageHeader(header: $header);
		if ($pair === null) {
			return null;
		}

		$value = $objectData[$pair['field']] ?? null;
		if (is_array($value) === false) {
			return null;
		}

		$slotValue = $value[$pair['lang']] ?? null;
		if (is_scalar($slotValue) === true) {
			return (string)$slotValue;
		}

		return null;
	}//end extractLanguageSlot()

	/**
	 * Split a `field_lang` header into its field and language code.
	 *
	 * The language code follows the last underscore and is a BCP-47-like tag of
	 * at most 16 characters; the field before it must not be empty.
	 *
	 * @param string $header The header name (field_lang).
	 *
	 * @return array{field: string, lang: string}|null The pair, or null when the header has none.
	 */
	private function splitLanguageHeader(string $header): ?array {
		$underscore = strrpos($header, '_');
		if ($underscore === false || $underscore === 0) {
			return null;
		}

		$lang = substr($header, $underscore + 1);
		if (preg_match('/^[a-zA-Z][a-zA-Z0-9-]{0,15}$/D', $lang) !== 1) {
			return null;
		}

		return ['field' => substr($header, 0, $underscore), 'lang' => $lang];
	}//end splitLanguageHeader()

	/**
	 * Convert a value to a string representation
	 *
	 * @param mixed $value The value to convert
	 *
	 * @return string|null
	 */
	private function convertValueToString(mixed $value): ?string {
		if ($value === null) {
			return null;
		}

		if (is_bool($value) === true) {
			return var_export($value, true);
		}

		if (self::exportsAsJson(value: $value) === true) {
			// Arrays and objects without a string form become a JSON string.
			return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
		}

		// Scalars, objects with __toString and any other type.
		return (string)$value;
	}//end convertValueToString()

	/**
	 * Whether a cell value is written as JSON: an array, or an object without __toString.
	 *
	 * @param mixed $value The cell value.
	 *
	 * @return bool True when the value is JSON-encoded.
	 */
	private static function exportsAsJson(mixed $value): bool {
		if (is_array($value) === true) {
			return true;
		}

		return is_object($value) === true && method_exists(object_or_class: $value, method: '__toString') === false;
	}//end exportsAsJson()

	/**
	 * Check if a schema property contains UUID references to other objects
	 *
	 * Detects relation properties by checking for:
	 * - format: 'uuid' (single UUID reference)
	 * - $ref field (JSON Schema reference to another schema)
	 * - Array items with format: 'uuid' or $ref (array of UUID references)
	 *
	 * @param array $property The schema property definition
	 *
	 * @return bool True if the property contains UUID references
	 */
	private function isRelationProperty(array $property): bool {
		// Single UUID reference: format is 'uuid' or has a non-empty $ref.
		if (self::referencesByUuid(definition: $property) === true) {
			return true;
		}

		// Array of UUID references: items have format 'uuid' or non-empty $ref.
		$items = $property['items'] ?? null;
		return ($property['type'] ?? '') === 'array' && is_array($items) === true
			&& self::referencesByUuid(definition: $items) === true;
	}//end isRelationProperty()

	/**
	 * Whether a property or items definition holds a UUID reference: format 'uuid' or a non-empty $ref.
	 *
	 * @param array $definition The property or items definition.
	 *
	 * @return bool True when it references another object by UUID.
	 */
	private static function referencesByUuid(array $definition): bool {
		return ($definition['format'] ?? '') === 'uuid' || empty($definition['$ref'] ?? '') === false;
	}//end referencesByUuid()

	/**
	 * Collect UUIDs from a property value into a flat array
	 *
	 * Handles both single UUID strings and arrays/JSON arrays of UUIDs.
	 *
	 * @param mixed $value The property value (string, array, or JSON string).
	 * @param array $allUuids The array to collect UUIDs into (passed by reference).
	 *
	 * @return void
	 */
	private function collectUuids(mixed $value, array &$allUuids): void {
		foreach ($this->uuidCandidates(value: $value) as $item) {
			if (is_string($item) === true && empty($item) === false) {
				$allUuids[] = $item;
			}
		}
	}//end collectUuids()

	/**
	 * The items of a cell that may be UUIDs: an array as it is, a JSON-encoded
	 * array decoded, any other string as a one-item list, anything else none.
	 *
	 * @param mixed $value The cell value.
	 *
	 * @return array<array-key, mixed> The candidate items.
	 */
	private function uuidCandidates(mixed $value): array {
		if (is_array($value) === true) {
			return $value;
		}

		if (is_string($value) === false) {
			return [];
		}

		$decoded = json_decode($value, true);
		if (is_array($decoded) === true) {
			return $decoded;
		}

		return [$value];
	}//end uuidCandidates()

	/**
	 * Resolve UUIDs in a value to human-readable names
	 *
	 * Preserves the same format as the input:
	 * - Single UUID string → single name string
	 * - Array of UUIDs → JSON array of names
	 * - JSON-encoded array of UUIDs → JSON-encoded array of names
	 *
	 * Falls back to the UUID itself if no name is found in the map.
	 *
	 * @param mixed $value The original value containing UUID(s)
	 * @param array $uuidToNameMap Map of UUID → name from bulk resolution
	 *
	 * @return string|null The resolved name(s) in the same format as input
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function resolveUuidsToNames(mixed $value, array $uuidToNameMap): ?string {
		if ($value === null) {
			return null;
		}

		if (is_string($value) === true) {
			return $this->namesOfString(value: $value, uuidToNameMap: $uuidToNameMap);
		}

		if (is_array($value) === true) {
			return $this->namesOfList(items: $value, uuidToNameMap: $uuidToNameMap);
		}

		return $this->convertValueToString(value: $value);
	}//end resolveUuidsToNames()

	/**
	 * A string value's name(s): a JSON-encoded array of UUIDs as a JSON array of names,
	 * else the single UUID's name (the UUID itself when no name is known).
	 *
	 * @param string $value         The UUID or JSON-encoded array of UUIDs.
	 * @param array  $uuidToNameMap Map of UUID to name.
	 *
	 * @return string The resolved name(s).
	 */
	private function namesOfString(string $value, array $uuidToNameMap): string {
		$decoded = json_decode($value, true);
		if (is_array($decoded) === true) {
			return $this->namesOfList(items: $decoded, uuidToNameMap: $uuidToNameMap);
		}

		return $uuidToNameMap[$value] ?? $value;
	}//end namesOfString()

	/**
	 * A list of UUIDs as a JSON array of names; empty strings are dropped.
	 *
	 * @param array $items         The UUIDs and other values.
	 * @param array $uuidToNameMap Map of UUID to name.
	 *
	 * @return string The JSON array of names.
	 */
	private function namesOfList(array $items, array $uuidToNameMap): string {
		$names = [];
		foreach ($items as $item) {
			if ($item === '') {
				continue;
			}

			if (is_string($item) === true) {
				$names[] = ($uuidToNameMap[$item] ?? $item);
				continue;
			}

			$names[] = $this->convertValueToString(value: $item);
		}

		return (string)json_encode($names, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	}//end namesOfList()

	/**
	 * Get all schemas for a register
	 *
	 * @param Register $register The register to get schemas for
	 *
	 * @return Schema[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Schema>
	 */
	private function getSchemasForRegister(Register $register): array {
		return $this->registerMapper->getSchemasByRegisterId($register->getId());
	}//end getSchemasForRegister()
}//end class
