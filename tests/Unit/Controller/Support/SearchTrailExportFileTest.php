<?php

/**
 * Unit test for SearchTrailExportFile.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use DateTimeImmutable;
use OCA\OpenRegister\Controller\Support\SearchTrailExportFile;
use PHPUnit\Framework\TestCase;

/**
 * The search-trail export: rows from trails, CSV with formula-safe cells, and the JSON or CSV file.
 *
 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-3
 */
final class SearchTrailExportFileTest extends TestCase {

	private const GETTERS = [
		'getId' => 7,
		'getSearchTerm' => 'parking',
		'getRequestUri' => '/api/search?q=parking',
		'getResultCount' => 3,
		'getTotalResults' => 12,
		'getResponseTime' => 45,
		'getExecutionType' => 'sync',
		'getUser' => 'alice',
		'getUserAgent' => 'Firefox',
		'getIpAddress' => '10.0.0.1',
		'getSession' => 'sess-1',
		'getCreated' => null,
		'getQueryParameters' => ['q' => 'parking'],
	];

	/**
	 * The class under test.
	 *
	 * @var SearchTrailExportFile
	 */
	private SearchTrailExportFile $file;

	protected function setUp(): void {
		$this->file = new SearchTrailExportFile();
	}//end setUp()

	/**
	 * A trail double answering each getter from a map.
	 *
	 * @param array<string, mixed> $overrides Getter results to replace.
	 *
	 * @return object The trail.
	 */
	private static function trail(array $overrides=[]): object {
		$values = array_merge(self::GETTERS, $overrides);

		return new class($values) {

			/**
			 * @param array<string, mixed> $values Getter results.
			 */
			public function __construct(private readonly array $values) {
			}

			/**
			 * @param string       $name The getter.
			 * @param array<mixed> $args Unused.
			 *
			 * @return mixed The value.
			 */
			public function __call(string $name, array $args): mixed {
				return $this->values[$name];
			}
		};
	}//end trail()

	public function testRowsCarryTheTwelveColumnsInOrderWithoutMetadata(): void {
		$rows = $this->file->rows(trails: [self::trail()], includeMetadata: false);

		self::assertCount(1, $rows);
		self::assertSame(
			[
				'id', 'search_term', 'request_uri', 'result_count', 'total_results', 'response_time',
				'execution_type', 'user_id', 'user_agent', 'ip_address', 'session_id', 'created',
			],
			array_keys($rows[0])
		);
		self::assertSame('parking', $rows[0]['search_term']);
		self::assertSame('alice', $rows[0]['user_id']);
		self::assertSame('sess-1', $rows[0]['session_id']);
		self::assertNull($rows[0]['created']);
	}//end testRowsCarryTheTwelveColumnsInOrderWithoutMetadata()

	public function testRowsAddTheSearchParametersLastWithMetadata(): void {
		$rows = $this->file->rows(trails: [self::trail()], includeMetadata: true);

		self::assertSame('search_parameters', array_key_last($rows[0]));
		self::assertSame(['q' => 'parking'], $rows[0]['search_parameters']);
		self::assertCount(13, $rows[0]);
	}//end testRowsAddTheSearchParametersLastWithMetadata()

	public function testRowsWriteDatesAsAtom(): void {
		$created = new DateTimeImmutable('2026-12-28T10:15:00+01:00');
		$rows    = $this->file->rows(trails: [self::trail(['getCreated' => $created])], includeMetadata: false);

		self::assertSame('2026-12-28T10:15:00+01:00', $rows[0]['created']);
	}//end testRowsWriteDatesAsAtom()

	public function testRowsOfNoTrailsIsEmpty(): void {
		self::assertSame([], $this->file->rows(trails: [], includeMetadata: true));
	}//end testRowsOfNoTrailsIsEmpty()

	public function testCsvOfNoRowsIsEmpty(): void {
		self::assertSame('', $this->file->csv(data: []));
	}//end testCsvOfNoRowsIsEmpty()

	public function testCsvHasAHeaderAndEncodesArraysAsJson(): void {
		$csv = $this->file->csv(data: [['term' => 'parking', 'params' => ['q' => 'parking'], 'count' => 3]]);

		$lines = explode("\n", trim($csv));
		self::assertSame('term,params,count', $lines[0]);
		self::assertSame('parking,"{""q"":""parking""}",3', $lines[1]);
	}//end testCsvHasAHeaderAndEncodesArraysAsJson()

	public function testCsvNeutralisesFormulaCells(): void {
		$csv = $this->file->csv(data: [['term' => '=HYPERLINK("x")', 'other' => '-5', 'plain' => '@me']]);

		$lines = explode("\n", trim($csv));
		self::assertSame('"\'=HYPERLINK(""x"")",-5,\'@me', $lines[1]);
	}//end testCsvNeutralisesFormulaCells()

	public function testOfWritesJsonWhenAsked(): void {
		$data = [['id' => 1, 'search_term' => 'parking']];

		$file = $this->file->of(exportData: $data, format: 'json');

		self::assertSame('application/json', $file['contentType']);
		self::assertSame(json_encode($data, JSON_PRETTY_PRINT), $file['content']);
		self::assertSame(strlen($file['content']), $file['size']);
		self::assertMatchesRegularExpression('/^search-trails-\d{4}-\d{2}-\d{2}-\d{2}-\d{2}-\d{2}\.json$/', $file['filename']);
	}//end testOfWritesJsonWhenAsked()

	public function testOfFallsBackToCsvForAnyOtherFormat(): void {
		$data = [['id' => 1, 'search_term' => 'parking']];

		foreach (['csv', 'xlsx', null] as $format) {
			$file = $this->file->of(exportData: $data, format: $format);

			self::assertSame('text/csv', $file['contentType']);
			self::assertSame("id,search_term\n1,parking\n", $file['content']);
			self::assertSame(strlen($file['content']), $file['size']);
			self::assertStringEndsWith('.csv', $file['filename']);
		}
	}//end testOfFallsBackToCsvForAnyOtherFormat()
}//end class
