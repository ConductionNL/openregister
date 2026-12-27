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

use DateTimeImmutable;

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
	 * The category table's column headings.
	 *
	 * @var array<int, string>
	 */
	private const CATEGORY_COLUMNS = [
		'Informatiecategorie',
		'Totaal',
		'Op tijd',
		'Te laat',
		'Nog niet gepubliceerd',
		'Waarvan termijn verstreken',
		'Zonder termijn gepubliceerd',
		'Tijdig (%)',
	];

	/**
	 * The figure of each category-table column, in column order.
	 *
	 * @var array<int, string>
	 */
	private const CATEGORY_ROW_FIELDS = [
		'category',
		'total',
		'onTime',
		'late',
		'notPublished',
		'overdue',
		'publishedWithoutDeadline',
		'compliance',
	];

	/**
	 * The TOOI vocabulary of Woo information categories.
	 */
	private const CATEGORY_VOCABULARY = __DIR__.'/../../../Resources/Vocabulary/tooi-informatiecategorieen.jsonld';

	/**
	 * The TOOI categories, URI => label, read once.
	 *
	 * @var array<string, string>|null
	 */
	private static ?array $tooi = null;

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
		$current  = self::figures(documents: ($byYear['years'][$year] ?? []), allCategories: true);
		$previous = self::figures(documents: ($byYear['years'][($year - 1)] ?? []), allCategories: true);

		return [
			self::widget(title: 'Documenten per informatiecategorie', subtitle: (string)$year, data: ['table' => self::categoryTable(figures: $current)]),
			self::widget(title: 'Tijdigheid', subtitle: (string)$year, data: ['groups' => self::timelinessGroups(totals: $current['totals'])]),
			self::widget(
				title: 'Vergelijking met het vorige jaar',
				subtitle: ($year - 1).' en '.$year,
				data: ['table' => self::trendTable(current: $current, previous: $previous, year: $year)]
			),
			self::widget(title: 'Documenten', subtitle: (string)$year, data: ['table' => self::documentTable(documents: ($byYear['years'][$year] ?? []))]),
		];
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
	 * @param array<string, mixed> $row    The rendered object.
	 * @param TransparencyReportFields      $fields The field names.
	 * @param DateTimeImmutable    $today  Today.
	 *
	 * @return array<string, mixed> `{identifier, title, categories, deadline, publicationDate, status, year}`; dates as Y-m-d.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
	 */
	public static function judge(array $row, TransparencyReportFields $fields, DateTimeImmutable $today): array {
		$dates = self::judgedDates(row: $row, fields: $fields);

		return [
			'identifier' => self::identifier(row: $row),
			'title' => self::title(row: $row, field: $fields->title),
			'categories' => self::categories(value: ReportRowFields::valueOf(row: $row, field: $fields->category)),
			'deadline' => $dates['deadline'],
			'publicationDate' => $dates['published'],
			'status' => self::statusOn(dates: $dates, today: $today->format('Y-m-d')),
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

		foreach (self::tooi() as $uri => $label) {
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
			$document = self::judge(row: $row, fields: $request->fields, today: $request->today);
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
	 * One resolved widget.
	 *
	 * @param string               $title    The title.
	 * @param string               $subtitle The subtitle.
	 * @param array<string, mixed> $data     Its data.
	 *
	 * @return array{widget: array<string, mixed>, data: array<string, mixed>}
	 */
	private static function widget(string $title, string $subtitle, array $data): array {
		return ['widget' => ['title' => $title, 'subtitle' => $subtitle, 'type' => 'table'], 'data' => $data];
	}//end widget()

	/**
	 * The per-category table, the total last.
	 *
	 * @param array{categories: list<array<string, mixed>>, totals: array<string, mixed>} $figures The figures.
	 *
	 * @return array{columns: list<string>, rows: list<list<mixed>>}
	 */
	private static function categoryTable(array $figures): array {
		$rows = [];
		foreach (array_merge($figures['categories'], [$figures['totals']]) as $row) {
			$rows[] = array_map(static fn (string $field): mixed => $row[$field], self::CATEGORY_ROW_FIELDS);
		}

		return ['columns' => self::CATEGORY_COLUMNS, 'rows' => $rows];
	}//end categoryTable()

	/**
	 * The timeliness figures as label/value groups.
	 *
	 * @param array<string, mixed> $totals The totals.
	 *
	 * @return list<array{key: string, value: mixed}>
	 */
	private static function timelinessGroups(array $totals): array {
		return [
			['key' => 'Documenten', 'value' => $totals['total']],
			['key' => 'Op tijd gepubliceerd', 'value' => $totals['onTime']],
			['key' => 'Te laat gepubliceerd', 'value' => $totals['late']],
			['key' => 'Nog niet gepubliceerd', 'value' => $totals['notPublished']],
			['key' => 'Waarvan termijn verstreken', 'value' => $totals['overdue']],
			['key' => 'Zonder termijn gepubliceerd', 'value' => $totals['publishedWithoutDeadline']],
			['key' => 'Tijdig (%)', 'value' => ($totals['compliance'] ?? '-')],
		];
	}//end timelinessGroups()

	/**
	 * This year beside the previous one, per category and in total.
	 *
	 * @param array<string, mixed> $current  This year's figures.
	 * @param array<string, mixed> $previous The previous year's figures.
	 * @param int                  $year     This year.
	 *
	 * @return array{columns: list<string>, rows: list<list<mixed>>}
	 */
	private static function trendTable(array $current, array $previous, int $year): array {
		$before = self::rowsByCategory(figures: $previous);
		$rows   = [];
		foreach (array_merge($current['categories'], [$current['totals']]) as $row) {
			$was = ($before[$row['category']] ?? self::withCompliance(row: self::emptyRow(category: $row['category'], uri: null)));
			$rows[] = [$row['category'], $was['total'], $row['total'], ($row['total'] - $was['total']), $was['compliance'], $row['compliance']];
		}

		return ['columns' => self::trendColumns(year: $year), 'rows' => $rows];
	}//end trendTable()

	/**
	 * The category rows and the totals row of a year's figures, keyed by category.
	 *
	 * @param array<string, mixed> $figures The year's figures.
	 *
	 * @return array<string, array<string, mixed>> The rows by category.
	 */
	private static function rowsByCategory(array $figures): array {
		$rows = [];
		foreach (array_merge($figures['categories'], [$figures['totals']]) as $row) {
			$rows[$row['category']] = $row;
		}

		return $rows;
	}//end rowsByCategory()

	/**
	 * The trend table's column headings for a year and the one before.
	 *
	 * @param int $year The report year.
	 *
	 * @return array<int, string> The headings.
	 */
	private static function trendColumns(int $year): array {
		return [
			'Informatiecategorie',
			'Totaal '.($year - 1),
			'Totaal '.$year,
			'Verschil',
			'Tijdig '.($year - 1).' (%)',
			'Tijdig '.$year.' (%)',
		];
	}//end trendColumns()

	/**
	 * The documents of the year, one row each.
	 *
	 * @param list<array<string, mixed>> $documents The judged documents.
	 *
	 * @return array{columns: list<string>, rows: list<list<mixed>>}
	 */
	private static function documentTable(array $documents): array {
		usort($documents, static fn (array $a, array $b): int => [($a['deadline'] ?? ''), $a['title']] <=> [($b['deadline'] ?? ''), $b['title']]);

		$rows = [];
		foreach ($documents as $document) {
			$rows[] = [
				$document['identifier'],
				$document['title'],
				implode(', ', array_column($document['categories'], 'label')),
				($document['deadline'] ?? ''),
				($document['publicationDate'] ?? ''),
				self::STATUSES[$document['status']],
			];
		}

		return ['columns' => ['Kenmerk', 'Titel', 'Informatiecategorie', 'Wettelijke termijn', 'Publicatiedatum', 'Status'], 'rows' => $rows];
	}//end documentTable()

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
	 * The categories of a value: TOOI URIs or labels, one or a list.
	 *
	 * @param mixed $value The category field's value.
	 *
	 * @return list<array{label: string, uri: string|null}>
	 */
	private static function categories(mixed $value): array {
		$categories = [];
		foreach ((array)$value as $item) {
			if (is_array($item) === true) {
				$item = ($item['resource'] ?? $item['uri'] ?? $item['label'] ?? $item['value'] ?? null);
			}

			if (is_scalar($item) === false || trim((string)$item) === '') {
				continue;
			}

			$categories[] = self::category(value: trim((string)$item));
		}

		return $categories;
	}//end categories()

	/**
	 * One category matched to the TOOI list by URI or label.
	 *
	 * @param string $value A URI or a label.
	 *
	 * @return array{label: string, uri: string|null}
	 */
	private static function category(string $value): array {
		foreach (self::tooi() as $uri => $label) {
			if ($value === $uri || mb_strtolower($value) === mb_strtolower($label)) {
				return ['label' => $label, 'uri' => $uri];
			}
		}

		return ['label' => $value, 'uri' => null];
	}//end category()

	/**
	 * The TOOI Woo information categories, URI => label.
	 *
	 * @return array<string, string>
	 */
	private static function tooi(): array {
		if (self::$tooi !== null) {
			return self::$tooi;
		}

		self::$tooi = [];
		foreach ((self::vocabulary()['@graph'] ?? []) as $concept) {
			$label = self::conceptLabel(concept: $concept);
			if (is_string($label) === true && is_string(($concept['@id'] ?? null)) === true) {
				self::$tooi[$concept['@id']] = $label;
			}
		}

		return self::$tooi;
	}//end tooi()

	/**
	 * The TOOI category vocabulary as decoded JSON-LD, or empty when it cannot be read.
	 *
	 * @return mixed The decoded document.
	 */
	private static function vocabulary(): mixed {
		if (is_readable(self::CATEGORY_VOCABULARY) === false) {
			return [];
		}

		return json_decode((string)file_get_contents(self::CATEGORY_VOCABULARY), true);
	}//end vocabulary()

	/**
	 * The preferred label of one concept, a plain or a language-tagged value.
	 *
	 * @param mixed $concept The SKOS concept; anything but an array has no label.
	 *
	 * @return mixed The label; anything but a string is skipped.
	 */
	private static function conceptLabel(mixed $concept): mixed {
		$label = ($concept['skos:prefLabel'] ?? $concept['prefLabel'] ?? null);
		if (is_array($label) === false) {
			return $label;
		}

		return ($label['@value'] ?? $label[0]['@value'] ?? $label[0] ?? null);
	}//end conceptLabel()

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
