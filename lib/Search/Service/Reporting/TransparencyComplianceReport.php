<?php

/**
 * TransparencyComplianceReport — publication timeliness under the Wet open overheid (Woo).
 *
 * Reads the documents of one register/schema with the caller's rights and
 * judges each against its statutory deadline: published on time (on or
 * before the deadline day), published late, not yet published (and of those,
 * overdue: the deadline has passed), or published without a deadline. A
 * document belongs to the year of its deadline, else of its publication date,
 * else of its creation. Compliance is `on time / total * 100`, one decimal; a
 * document published without a deadline does not count as on time.
 *
 * The field names are configuration (`TransparencyReportFields`), with the Woo
 * register's own names as defaults. Categories are matched to the TOOI list
 * of Woo information categories by URI or by label; the annual report lists
 * every TOOI category, also with no documents.
 *
 * Three answers: the compliance figures (a dashboard), the annual report
 * content (for the report writers: per category, timeliness, the previous
 * year side by side, the documents), and a publication package with each
 * document's identifier, title, category, publication date and reference,
 * plus its metadata under the DiWoo element names.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

/**
 * Judges Woo publication timeliness and builds the Woo reports.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
 */
class TransparencyComplianceReport {
	/**
	 * The verdicts, and their Dutch wording in the annual report.
	 *
	 * @var array<string, string>
	 */
	public const STATUSES = [
		'onTime' => 'op tijd gepubliceerd',
		'late' => 'te laat gepubliceerd',
		'notPublished' => 'nog niet gepubliceerd',
		'overdue' => 'termijn verstreken',
		'publishedWithoutDeadline' => 'gepubliceerd zonder termijn',
	];

	/**
	 * Constructor.
	 *
	 * @param ReportRowReader $reader Reads the documents with the caller's rights.
	 */
	public function __construct(
		private readonly ReportRowReader $reader,
	) {
	}//end __construct()

	/**
	 * The documents of one year, each with its verdict.
	 *
	 * @param TransparencyReportRequest $request The register, schema, year, field names and today.
	 *
	 * @return array{register: string, schema: string, documents: list<array<string, mixed>>}
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
	 */
	public function documents(TransparencyReportRequest $request): array {
		$byYear = $this->documentsByYear(request: $request);

		return ['register' => $byYear['register'], 'schema' => $byYear['schema'], 'documents' => ($byYear['years'][$request->year] ?? [])];
	}//end documents()

	/**
	 * The compliance figures of one year: per category and in total.
	 *
	 * @param TransparencyReportRequest $request The register, schema, year, field names and today.
	 *
	 * @return array<string, mixed> `{register, schema, year, categories: [...], totals, compliance}`.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
	 */
	public function compliance(TransparencyReportRequest $request): array {
		$set = $this->documents(request: $request);
		$figures = self::figures(documents: $set['documents'], allCategories: false);

		return [
			'register' => $set['register'],
			'schema' => $set['schema'],
			'year' => $request->year,
			'categories' => $figures['categories'],
			'totals' => $figures['totals'],
			'compliance' => $figures['totals']['compliance'],
		];
	}//end compliance()

	/**
	 * The annual report as resolved widgets for the report writers.
	 *
	 * @param TransparencyReportRequest $request The register, schema, year, field names and today.
	 *
	 * @return ReportContent
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
	 */
	public function annualContent(TransparencyReportRequest $request): ReportContent {
		$byYear  = $this->documentsByYear(request: $request);
		$widgets = self::annualWidgets(year: $request->year, byYear: $byYear);

		return new ReportContent(
			dashboard: self::annualDashboardHeader(request: $request, byYear: $byYear) + ['widgets' => array_column($widgets, 'widget')],
			resolvedWidgets: $widgets
		);
	}//end annualContent()

	/**
	 * The four widgets of the annual report: categories, timeliness, the year-on-year trend and the documents.
	 *
	 * @param int                  $year   The report year.
	 * @param array<string, mixed> $byYear The judged documents per year, with register and schema.
	 *
	 * @return array<int, array<string, mixed>> The resolved widgets.
	 */
	private static function annualWidgets(int $year, array $byYear): array {
		$figures = [
			'current'   => self::figures(documents: ($byYear['years'][$year] ?? []), allCategories: true),
			'previous'  => self::figures(documents: ($byYear['years'][($year - 1)] ?? []), allCategories: true),
			'documents' => ($byYear['years'][$year] ?? []),
		];

		return (new TransparencyAnnualTables())->widgets(year: $year, figures: $figures);
	}//end annualWidgets()

	/**
	 * The annual dashboard's title, description, category and generation time (its widgets follow).
	 *
	 * @param TransparencyReportRequest     $request The report request.
	 * @param array<string, mixed> $byYear  The judged documents per year, with register and schema.
	 *
	 * @return array<string, string> The dashboard header.
	 */
	private static function annualDashboardHeader(TransparencyReportRequest $request, array $byYear): array {
		return [
			'titel' => 'Woo-jaarrapportage '.$request->year,
			'beschrijving' => sprintf('Register %s, schema %s', $byYear['register'], $byYear['schema']),
			'category' => '',
			'generated' => $request->today->format(DATE_ATOM),
		];
	}//end annualDashboardHeader()

	/**
	 * The publication package: every document of the year that has a publication date.
	 *
	 * @param TransparencyReportRequest $request   The register, schema, year, field names and today.
	 * @param callable         $reference `fn(string $register, string $schema, string $id): string`, the document's URL.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
	 */
	public function publicationPackage(TransparencyReportRequest $request, callable $reference): array {
		$set     = $this->documents(request: $request);
		$records = self::publicationRecords(set: $set, reference: $reference);

		return [
			'register' => $set['register'],
			'schema' => $set['schema'],
			'year' => $request->year,
			'generated' => $request->today->format(DATE_ATOM),
			'count' => count($records),
			'documents' => $records,
		];
	}//end publicationPackage()

	/**
	 * One publication record per published document of a set, each with its document reference.
	 *
	 * @param array<string, mixed> $set       The judged documents with their register and schema.
	 * @param callable             $reference Builds a document reference from register, schema and identifier.
	 *
	 * @return array<int, array<string, mixed>> The records.
	 */
	private static function publicationRecords(array $set, callable $reference): array {
		$records = [];
		foreach ($set['documents'] as $document) {
			if ($document['publicationDate'] === null) {
				continue;
			}

			$records[] = self::publicationRecord(
				document: $document,
				documentReference: $reference($set['register'], $set['schema'], $document['identifier'])
			);
		}

		return $records;
	}//end publicationRecords()

	/**
	 * One record of the publication package: the document with its DiWoo metadata.
	 *
	 * @param array<string, mixed> $document          The judged document.
	 * @param string               $documentReference The document's URL.
	 *
	 * @return array<string, mixed>
	 */
	private static function publicationRecord(array $document, string $documentReference): array {
		return [
			'identifier' => $document['identifier'],
			'title' => $document['title'],
			'category' => implode(', ', array_column($document['categories'], 'label')),
			'publicationDate' => $document['publicationDate'],
			'documentReference' => $documentReference,
			'diwoo' => [
				'identifiers' => [$document['identifier']],
				'titelcollectie' => ['officieleTitel' => $document['title']],
				'classificatiecollectie' => ['informatiecategorieen' => self::diwooCategories(categories: $document['categories'])],
			],
		];
	}//end publicationRecord()

	/**
	 * The DiWoo information categories of a document: resource and label, leaving out what is unknown.
	 *
	 * @param array<int, array{uri: ?string, label: ?string}> $categories The document's categories.
	 *
	 * @return list<array<string, string>>
	 */
	private static function diwooCategories(array $categories): array {
		$out = [];
		foreach ($categories as $category) {
			$out[] = array_filter(['resource' => $category['uri'], 'label' => $category['label']], static fn (?string $v): bool => $v !== null);
		}

		return $out;
	}//end diwooCategories()

	/**
	 * Judge one document.
	 *
	 * @param array<string, mixed>      $row     The rendered object.
	 * @param TransparencyReportRequest $request The request: its field names, and today for the status.
	 *
	 * @return array<string, mixed> `{identifier, title, categories, deadline, publicationDate, status, year}`; dates as Y-m-d.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
	 */
	public static function judge(array $row, TransparencyReportRequest $request): array {
		$fields = $request->fields;
		$dates  = self::judgedDates(row: $row, fields: $fields);

		return [
			'identifier' => self::identifier(row: $row),
			'title' => self::title(row: $row, field: $fields->title),
			'categories' => (new TransparencyCategoryVocabulary())->categoriesOf(value: ReportRowFields::valueOf(row: $row, field: $fields->category)),
			'deadline' => $dates['deadline'],
			'publicationDate' => $dates['published'],
			'status' => self::statusOn(dates: $dates, today: $request->today->format('Y-m-d')),
			'year' => self::yearOf(reference: ($dates['deadline'] ?? $dates['published'] ?? $dates['created'])),
		];
	}//end judge()

	/**
	 * A row's deadline, publication date and creation date, each as a Y-m-d day or null.
	 *
	 * @param array<string, mixed> $row    The object row.
	 * @param TransparencyReportFields      $fields Where the deadline and publication date live.
	 *
	 * @return array{deadline: ?string, published: ?string, created: ?string} The days.
	 */
	private static function judgedDates(array $row, TransparencyReportFields $fields): array {
		return [
			'deadline' => self::day(value: ReportRowFields::valueOf(row: $row, field: $fields->deadline)),
			'published' => self::day(value: ReportRowFields::valueOf(row: $row, field: $fields->published)),
			'created' => self::day(value: ReportRowFields::valueOf(row: $row, field: '@self.created')),
		];
	}//end judgedDates()

	/**
	 * A document's status on a day: published (on time, late or without deadline), overdue, or not published.
	 *
	 * @param array{deadline: ?string, published: ?string, created: ?string} $dates The document's days.
	 * @param string                                                         $today Today, Y-m-d.
	 *
	 * @return string One of STATUSES.
	 */
	private static function statusOn(array $dates, string $today): string {
		if ($dates['published'] !== null && $dates['published'] <= $today) {
			return self::publishedStatus(published: $dates['published'], deadline: $dates['deadline']);
		}

		if ($dates['deadline'] !== null && $dates['deadline'] < $today) {
			return 'overdue';
		}

		return 'notPublished';
	}//end statusOn()

	/**
	 * The status of a document published by today: on time or late against its deadline, if it has one.
	 *
	 * @param string      $published The publication day, Y-m-d.
	 * @param string|null $deadline  The deadline day, Y-m-d, or null.
	 *
	 * @return string `onTime`, `late` or `publishedWithoutDeadline`.
	 */
	private static function publishedStatus(string $published, ?string $deadline): string {
		if ($deadline === null) {
			return 'publishedWithoutDeadline';
		}

		if ($published <= $deadline) {
			return 'onTime';
		}

		return 'late';
	}//end publishedStatus()

	/**
	 * The document's id, else its uuid, else empty.
	 *
	 * @param array<string, mixed> $row The rendered object.
	 *
	 * @return string The identifier.
	 */
	private static function identifier(array $row): string {
		return (string)(ReportRowFields::valueOf(row: $row, field: '@self.id') ?? ReportRowFields::valueOf(row: $row, field: '@self.uuid') ?? '');
	}//end identifier()

	/**
	 * The year of a Y-m-d day, or null without one.
	 *
	 * @param string|null $reference The day the document is counted in.
	 *
	 * @return int|null The year.
	 */
	private static function yearOf(?string $reference): ?int {
		if ($reference === null) {
			return null;
		}

		return (int)substr($reference, 0, 4);
	}//end yearOf()

	/**
	 * Per-category and total counts of judged documents.
	 *
	 * @param list<array<string, mixed>> $documents     The judged documents.
	 * @param bool                       $allCategories List every TOOI category, also with no documents.
	 *
	 * @return array{categories: list<array<string, mixed>>, totals: array<string, mixed>}
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
	 */
	public static function figures(array $documents, bool $allCategories): array {
		$rows   = self::startingRows(allCategories: $allCategories);
		$totals = self::emptyRow(category: 'Totaal', uri: null);
		foreach ($documents as $document) {
			$rows   = self::countPerCategory(rows: $rows, document: $document);
			$totals = self::count(row: $totals, status: $document['status']);
		}

		$categories = array_map(static fn (array $row): array => self::withCompliance(row: $row), array_values($rows));

		return ['categories' => $categories, 'totals' => self::withCompliance(row: $totals)];
	}//end figures()

	/**
	 * The category rows before any document is counted: every TOOI category, or none.
	 *
	 * @param bool $allCategories List every TOOI category, also with no documents.
	 *
	 * @return array<string, array<string, mixed>> Empty rows by category label.
	 */
	private static function startingRows(bool $allCategories): array {
		$rows = [];
		if ($allCategories === false) {
			return $rows;
		}

		foreach ((new TransparencyCategoryVocabulary())->all() as $uri => $label) {
			$rows[$label] = self::emptyRow(category: $label, uri: $uri);
		}

		return $rows;
	}//end startingRows()

	/**
	 * Count one document in the row of each of its categories, or under "Zonder categorie".
	 *
	 * @param array<string, array<string, mixed>> $rows     The category rows by label.
	 * @param array<string, mixed>                $document The judged document.
	 *
	 * @return array<string, array<string, mixed>> The rows with the document counted.
	 */
	private static function countPerCategory(array $rows, array $document): array {
		$categories = $document['categories'];
		if ($categories === []) {
			$categories = [['label' => 'Zonder categorie', 'uri' => null]];
		}

		foreach ($categories as $category) {
			$rows[$category['label']] ??= self::emptyRow(category: $category['label'], uri: $category['uri']);
			$rows[$category['label']] = self::count(row: $rows[$category['label']], status: $document['status']);
		}

		return $rows;
	}//end countPerCategory()

	/**
	 * Every document of the register/schema, judged and grouped by year.
	 *
	 * @param TransparencyReportRequest $request The register, schema, field names and today; every year is read.
	 *
	 * @return array{register: string, schema: string, years: array<int, list<array<string, mixed>>>}
	 */
	private function documentsByYear(TransparencyReportRequest $request): array {
		[$register, $schema] = $this->reader->pair(registerRef: $request->registerRef, schemaRef: $request->schemaRef);
		$years = [];
		foreach ($this->reader->rows(register: $register, schema: $schema, filter: [], fields: $request->fields->read()) as $row) {
			$document = self::judge(row: $row, request: $request);
			if ($document['year'] !== null) {
				$years[$document['year']][] = $document;
			}
		}

		return [
			'register' => (string)($register->getSlug() ?? $register->getId()),
			'schema' => (string)($schema->getSlug() ?? $schema->getId()),
			'years' => $years,
		];
	}//end documentsByYear()

	/**
	 * A row with every count at zero.
	 *
	 * @param string      $category The category label.
	 * @param string|null $uri      Its TOOI URI.
	 *
	 * @return array<string, mixed>
	 */
	private static function emptyRow(string $category, ?string $uri): array {
		return [
			'category' => $category,
			'uri' => $uri,
			'total' => 0,
			'onTime' => 0,
			'late' => 0,
			'notPublished' => 0,
			'overdue' => 0,
			'publishedWithoutDeadline' => 0,
		];
	}//end emptyRow()

	/**
	 * Count one verdict in a row; an overdue document is also not published.
	 *
	 * @param array<string, mixed> $row    The row.
	 * @param string               $status The verdict.
	 *
	 * @return array<string, mixed>
	 */
	private static function count(array $row, string $status): array {
		$row['total']++;
		$row[$status]++;
		if ($status === 'overdue') {
			$row['notPublished']++;
		}

		return $row;
	}//end count()

	/**
	 * Add the compliance percentage: on time of all, one decimal; null without documents.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return array<string, mixed>
	 */
	private static function withCompliance(array $row): array {
		$row['compliance'] = null;
		if ($row['total'] > 0) {
			$row['compliance'] = round(($row['onTime'] / $row['total'] * 100), 1);
		}

		return $row;
	}//end withCompliance()

	/**
	 * A date value as `Y-m-d`, or null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	private static function day(mixed $value): ?string {
		$moment = ReportMoment::of(value: $value);
		if ($moment === null) {
			return null;
		}

		return $moment->format('Y-m-d');
	}//end day()

	/**
	 * A document's title: the title field, else its name, else its identifier.
	 *
	 * @param array<string, mixed> $row   The object.
	 * @param string               $field The title field.
	 *
	 * @return string
	 */
	private static function title(array $row, string $field): string {
		foreach ([$field, '@self.name', 'title', 'naam'] as $candidate) {
			$value = ReportRowFields::valueOf(row: $row, field: $candidate);
			if (is_scalar($value) === true && trim((string)$value) !== '') {
				return trim((string)$value);
			}
		}

		return (string)(ReportRowFields::valueOf(row: $row, field: '@self.id') ?? '');
	}//end title()
}//end class
