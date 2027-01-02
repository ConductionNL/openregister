<?php

/**
 * Unit tests for a metric or grouped section with a `difference`.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/report-difference-section/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use DateTimeZone;
use Generator;
use InvalidArgumentException;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Service\Reporting\ReportConditionCount;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportReadScope;
use OCA\OpenRegister\Search\Service\Reporting\ReportReadWindow;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowReader;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowSections;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionQuery;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Counting the members of one source that another source lacks.
 *
 * @spec openspec/changes/report-difference-section/specs/rapportage-bi-export/spec.md
 */
class ReportDifferenceSectionTest extends TestCase {

	/**
	 * The request objects the reader may read: an audience of user ids per announcement version.
	 */
	private const REQUESTS = [
		['version' => 'v1', 'audience' => ['u1', 'u2', 'u3'], 'deadline' => '2026-12-01'],
		['version' => 'v2', 'audience' => ['u1', 'u2'], 'deadline' => '2027-02-01'],
		['version' => 'v1', 'audience' => [], 'deadline' => '2026-12-01'],
	];

	/**
	 * The receipt objects the reader may read: one per user and version.
	 */
	private const RECEIPTS = [
		['user' => 'u1', 'version' => 'v1'],
		['user' => 'u2', 'version' => 'v2'],
		['user' => 'u9', 'version' => 'v1'],
	];

	/**
	 * What each `rows` call read, by schema slug.
	 *
	 * @var array<string, array{filter: array, fields: array}>
	 */
	private array $reads = [];

	/**
	 * Row sections over a reader that yields the given readable receipts and requests.
	 *
	 * @param array $receipts The receipts the reader may read.
	 * @param array $requests The requests the reader may read.
	 *
	 * @return ReportRowSections
	 */
	private function sections(array $receipts=self::RECEIPTS, array $requests=self::REQUESTS): ReportRowSections {
		$reader = $this->createMock(ReportRowReader::class);
		$reader->method('pair')->willReturnCallback(
			static function (string $registerRef, string $schemaRef): array {
				$register = new Register();
				$register->setSlug($registerRef);
				$schema = new Schema();
				$schema->setSlug($schemaRef);
				return [$register, $schema];
			}
		);
		$reader->method('rows')->willReturnCallback(
			function (Register $register, Schema $schema, array $filter, array $fields) use ($receipts, $requests): Generator {
				$this->reads[$register->getSlug().'/'.$schema->getSlug()] = ['filter' => $filter, 'fields' => $fields];
				if ($schema->getSlug() === 'receipt') {
					yield from $receipts;
					return;
				}

				yield from $requests;
			}
		);

		return new ReportRowSections($this->createMock(ReportSectionQuery::class), new ReportConditionCount(reader: $reader));
	}//end sections()

	/**
	 * A pending section: requests per version whose audience has no receipt.
	 *
	 * @param array $extra Keys to add or override.
	 *
	 * @return array
	 */
	private static function section(array $extra=[]): array {
		return $extra + [
			'key'        => 'pending',
			'type'       => 'grouped',
			'groupBy'    => 'version',
			'difference' => [
				'from'     => ['schema' => 'request', 'expand' => 'audience'],
				'subtract' => 'receipt',
				'on'       => [['from' => 'audience', 'subtract' => 'user'], 'version'],
			],
		];
	}//end section()

	/**
	 * The read of a section in 2026, today being 25 December.
	 *
	 * @param array $section The section.
	 *
	 * @return ReportReadScope
	 */
	private static function scope(array $section): ReportReadScope {
		$source = new ReportSectionSource(['dataSource' => ['register' => 'announcements', 'schema' => 'announcement']], $section);
		$today  = new DateTimeImmutable('2026-12-25 10:00:00', new DateTimeZone('Europe/Amsterdam'));

		return new ReportReadScope($source, new ReportReadWindow(new ReportPeriod('2026-01-01', '2026-12-31'), $today));
	}//end scope()

	/**
	 * The group values of section data by key.
	 *
	 * @param array $data The section data.
	 *
	 * @return array
	 */
	private static function byKey(array $data): array {
		$counts = [];
		foreach ($data['groups'] as $group) {
			$counts[$group['key']] = $group['value'];
		}

		return $counts;
	}//end byKey()

	/**
	 * Each group counts the members that have no match.
	 *
	 * @return void
	 */
	public function testEachGroupCountsTheMembersThatHaveNoMatch(): void {
		$section = self::section();
		$data    = $this->sections()->data(self::scope($section), $section);

		// In v1 u2 and u3 have no receipt (u9's receipt is for nobody in the audience); v2: u1 has none.
		$this->assertSame(['v1' => 2, 'v2' => 1], self::byKey($data));
		$this->assertSame([], $this->reads['announcements/receipt']['filter'], 'A receipt counts whenever it was made');
		$this->assertSame(['user', 'version'], $this->reads['announcements/receipt']['fields']);
		$this->assertSame(['audience', 'version'], $this->reads['announcements/request']['fields']);
	}//end testEachGroupCountsTheMembersThatHaveNoMatch()

	/**
	 * A condition on from counts only the members of matching rows.
	 *
	 * @return void
	 */
	public function testAConditionOnFromCountsOnlyTheMembersOfMatchingRows(): void {
		$section = self::section(['condition' => 'deadline < TODAY']);
		$data    = $this->sections()->data(self::scope($section), $section);

		$this->assertSame(['v1' => 2], self::byKey($data), 'Only v1 is past its deadline, which gives overdue');
	}//end testAConditionOnFromCountsOnlyTheMembersOfMatchingRows()

	/**
	 * A metric section gives the total.
	 *
	 * @return void
	 */
	public function testAMetricSectionGivesTheTotal(): void {
		$section = self::section(['type' => 'metric', 'title' => 'Pending']);
		unset($section['groupBy']);
		$data = $this->sections()->data(self::scope($section), $section);

		$this->assertSame([['key' => 'Pending', 'value' => 3]], $data['groups']);
	}//end testAMetricSectionGivesTheTotal()

	/**
	 * Objects the reader may not read neither count nor subtract.
	 *
	 * @return void
	 */
	public function testObjectsTheReaderMayNotReadNeitherCountNorSubtract(): void {
		// The reader leaves out u2's v2 receipt and the v2 request: both are outside the user's rights.
		$requests = [self::REQUESTS[0]];
		$receipts = [self::RECEIPTS[0]];
		$section  = self::section();
		$data     = $this->sections(receipts: $receipts, requests: $requests)->data(self::scope($section), $section);

		$this->assertSame(['v1' => 2], self::byKey($data));
	}//end testObjectsTheReaderMayNotReadNeitherCountNorSubtract()

	/**
	 * Subtract can name its own register.
	 *
	 * @return void
	 */
	public function testSubtractCanNameItsOwnRegister(): void {
		$section = self::section();
		$section['difference']['subtract'] = ['schema' => 'receipt', 'register' => 'receipts'];
		$this->sections()->data(self::scope($section), $section);

		$this->assertArrayHasKey('receipts/receipt', $this->reads);
	}//end testSubtractCanNameItsOwnRegister()

	/**
	 * It is handled as a counted section.
	 *
	 * @return void
	 */
	public function testItIsHandledAsACountedSection(): void {
		$this->assertTrue(ReportRowSections::handles(self::section()));
		$this->assertTrue(ReportRowSections::handles(self::section(['type' => 'metric'])));
		$this->assertFalse(ReportRowSections::handles(self::section(['type' => 'series'])));
	}//end testItIsHandledAsACountedSection()

	/**
	 * Sections whose difference cannot be used.
	 *
	 * @return array
	 */
	public static function refused(): array {
		return [
			'series'           => [self::section(['type' => 'series'])],
			'a sum'            => [self::section(['metric' => 'sum'])],
			'conditionalShare' => [self::section(['conditionalShare' => true, 'condition' => 'a = 1'])],
			'malformed'        => [self::section(['difference' => ['from' => 'request']])],
		];
	}//end refused()

	/**
	 * An unusable difference is refused up front.
	 *
	 * @param array $section The section.	 *
	 * @return void
	 */
	#[DataProvider('refused')]
	public function testAnUnusableDifferenceIsRefusedUpFront(array $section): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Section "pending"');

		(new ReportRowSections($this->createMock(ReportSectionQuery::class)))->assertConfig($section);
	}//end testAnUnusableDifferenceIsRefusedUpFront()

	/**
	 * A well formed difference passes.
	 *
	 * @return void
	 */
	public function testAWellFormedDifferencePasses(): void {
		(new ReportRowSections($this->createMock(ReportSectionQuery::class)))->assertConfig(self::section(['metric' => 'count']));

		$this->addToAssertionCount(1);
	}//end testAWellFormedDifferencePasses()
}//end class
