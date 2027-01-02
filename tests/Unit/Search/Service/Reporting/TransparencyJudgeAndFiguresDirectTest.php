<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use DateTimeImmutable;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowReader;
use OCA\OpenRegister\Search\Service\Reporting\TransparencyComplianceReport;
use OCA\OpenRegister\Search\Service\Reporting\TransparencyReportFields;
use OCA\OpenRegister\Search\Service\Reporting\TransparencyReportRequest;
use OCA\OpenRegister\Search\Service\Reporting\TransparencyReportTarget;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * TransparencyComplianceReport::judge (one document's verdict), ::figures (the counts) and
 * ::documents (one year's judged documents), called directly.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
 */
final class TransparencyJudgeAndFiguresDirectTest extends TestCase {

	private const TODAY = '2026-12-05T12:00:00+00:00';

	private static function row(?string $published, ?string $deadline, array $extra = []): array {
		return array_replace_recursive(
			['publicatiedatum' => $published, 'wettelijke_deadline' => $deadline, 'titel' => 'Doc', '@self' => ['id' => 'd-1', 'created' => '2024-03-01T09:00:00+00:00']],
			$extra
		);
	}//end row()

	private static function judge(array $row): array {
		return TransparencyComplianceReport::judge(
			$row,
			new TransparencyReportRequest(target: new TransparencyReportTarget(registerRef: 'woo', schemaRef: ''), year: 2026, fields: new TransparencyReportFields(), today: new DateTimeImmutable(self::TODAY))
		);
	}//end judge()

	/**
	 * @return array<string, array{0: ?string, 1: ?string, 2: string}>
	 */
	public static function verdicts(): array {
		return [
			'published on the deadline' => ['2026-01-10', '2026-01-10', 'onTime'],
			'published before the deadline' => ['2026-01-09', '2026-01-10', 'onTime'],
			'published a day late' => ['2026-01-11', '2026-01-10', 'late'],
			'published today without deadline' => ['2026-12-05', null, 'publishedWithoutDeadline'],
			'not published, deadline passed' => [null, '2026-12-04', 'overdue'],
			'not published, deadline today' => [null, '2026-12-05', 'notPublished'],
			'not published, nothing known' => [null, null, 'notPublished'],
			'publication planned after a passed deadline' => ['2026-12-06', '2026-12-01', 'overdue'],
			'publication planned without deadline' => ['2027-01-01', null, 'notPublished'],
		];
	}//end verdicts()

	#[DataProvider('verdicts')]
	public function testTheVerdictFollowsThePublicationDayAndTheDeadline(?string $published, ?string $deadline, string $status): void {
		$this->assertSame($status, self::judge(self::row($published, $deadline))['status']);
	}//end testTheVerdictFollowsThePublicationDayAndTheDeadline()

	public function testTheYearIsTheDeadlinesElseThePublicationsElseTheCreationsYear(): void {
		$this->assertSame(2025, self::judge(self::row('2026-01-02', '2025-12-31'))['year']);
		$this->assertSame(2026, self::judge(self::row('2026-01-02', null))['year']);
		$this->assertSame(2024, self::judge(self::row(null, null))['year']);
		$this->assertNull(self::judge(self::row(null, null, ['@self' => ['created' => null]]))['year']);
	}//end testTheYearIsTheDeadlinesElseThePublicationsElseTheCreationsYear()

	public function testTheDaysAreDatesWithoutTime(): void {
		$judged = self::judge(self::row('2026-01-02T23:10:00+00:00', '2026-01-03T00:00:00+00:00'));
		$this->assertSame('2026-01-02', $judged['publicationDate']);
		$this->assertSame('2026-01-03', $judged['deadline']);
	}//end testTheDaysAreDatesWithoutTime()

	public function testTheIdentifierIsTheIdElseTheUuid(): void {
		$this->assertSame('d-1', self::judge(self::row(null, null))['identifier']);
		$this->assertSame('u-1', self::judge(['@self' => ['uuid' => 'u-1']])['identifier']);
		$this->assertSame('', self::judge([])['identifier']);
	}//end testTheIdentifierIsTheIdElseTheUuid()

	public function testTheTitleFallsBackThroughNameTitleAndNaamToTheId(): void {
		$this->assertSame('Doc', self::judge(self::row(null, null, ['titel' => '  Doc  ']))['title']);
		$this->assertSame('Meta name', self::judge(['titel' => ' ', '@self' => ['id' => 'x', 'name' => 'Meta name']])['title']);
		$this->assertSame('Title', self::judge(['title' => 'Title', '@self' => ['id' => 'x']])['title']);
		$this->assertSame('Naam', self::judge(['naam' => 'Naam', '@self' => ['id' => 'x']])['title']);
		$this->assertSame('x', self::judge(['titel' => ['not', 'scalar'], '@self' => ['id' => 'x']])['title']);
	}//end testTheTitleFallsBackThroughNameTitleAndNaamToTheId()

	public function testCategoriesSkipEmptyValuesAndReadObjectsByResourceOrLabel(): void {
		$judged = self::judge(self::row(null, null, ['categorie' => ['Eigen soort', ' ', ['resource' => 'Andere soort'], ['label' => 'Derde soort'], ['nothing' => 'x'], null]]));
		$this->assertSame(
			[['label' => 'Eigen soort', 'uri' => null], ['label' => 'Andere soort', 'uri' => null], ['label' => 'Derde soort', 'uri' => null]],
			$judged['categories']
		);
	}//end testCategoriesSkipEmptyValuesAndReadObjectsByResourceOrLabel()

	private static function document(string $status, array $categories): array {
		return ['status' => $status, 'categories' => array_map(static fn (string $label): array => ['label' => $label, 'uri' => null], $categories)];
	}//end document()

	public function testFiguresCountEachVerdictPerCategoryAndInTotal(): void {
		$figures = TransparencyComplianceReport::figures([
			self::document('onTime', ['Eigen soort']),
			self::document('late', ['Eigen soort', 'Andere soort']),
			self::document('overdue', []),
		], false);

		$this->assertSame(['Eigen soort', 'Andere soort', 'Zonder categorie'], array_column($figures['categories'], 'category'));
		$this->assertSame(['total' => 2, 'onTime' => 1, 'late' => 1, 'compliance' => 50.0], array_intersect_key($figures['categories'][0], ['total' => 1, 'onTime' => 1, 'late' => 1, 'compliance' => 1]));
		$this->assertSame(1, $figures['categories'][2]['overdue']);
		$this->assertSame(1, $figures['categories'][2]['notPublished'], 'an overdue document is also not published');
		$this->assertSame(3, $figures['totals']['total']);
		$this->assertSame('Totaal', $figures['totals']['category']);
		$this->assertSame(33.3, $figures['totals']['compliance']);
	}//end testFiguresCountEachVerdictPerCategoryAndInTotal()

	public function testFiguresWithoutDocumentsHaveNoCompliance(): void {
		$figures = TransparencyComplianceReport::figures([], false);
		$this->assertSame([], $figures['categories']);
		$this->assertSame(0, $figures['totals']['total']);
		$this->assertNull($figures['totals']['compliance']);
	}//end testFiguresWithoutDocumentsHaveNoCompliance()

	public function testAllCategoriesListsTheVocabularyAlsoWithoutDocuments(): void {
		$figures = TransparencyComplianceReport::figures([self::document('onTime', ['Eigen soort'])], true);
		$this->assertGreaterThan(1, count($figures['categories']));
		$this->assertSame('Eigen soort', end($figures['categories'])['category']);
		$this->assertNull($figures['categories'][0]['compliance']);
		$this->assertNotNull($figures['categories'][0]['uri']);
	}//end testAllCategoriesListsTheVocabularyAlsoWithoutDocuments()

	public function testDocumentsAreOneYearsJudgedRowsWithTheRegisterAndSchemaSlugs(): void {
		$register = new Register();
		$register->setId(9);
		$register->setSlug('woo');
		$schema = new Schema();
		$schema->setId(31);
		$reader = $this->createMock(ReportRowReader::class);
		$reader->method('pair')->with('woo', 'doc')->willReturn([$register, $schema]);
		$reader->method('rows')->willReturnCallback(static function (Register $r, Schema $s, array $filter, array $fields): \Generator {
			yield self::row('2025-02-01', '2025-02-03', ['@self' => ['id' => 'a']]);
			yield self::row('2026-02-01', '2026-02-03', ['@self' => ['id' => 'b']]);
			yield self::row(null, null, ['@self' => ['id' => 'c', 'created' => null]]);
		});

		$set = (new TransparencyComplianceReport($reader))->documents(new TransparencyReportRequest(new TransparencyReportTarget('woo', 'doc'), 2025, new TransparencyReportFields(), new DateTimeImmutable(self::TODAY)));
		$this->assertSame('woo', $set['register']);
		$this->assertSame('31', $set['schema'], 'a schema without slug is named by id');
		$this->assertSame(['a'], array_column($set['documents'], 'identifier'));
		$this->assertSame([], (new TransparencyComplianceReport($reader))->documents(new TransparencyReportRequest(new TransparencyReportTarget('woo', 'doc'), 2019, new TransparencyReportFields(), new DateTimeImmutable(self::TODAY)))['documents']);
	}//end testDocumentsAreOneYearsJudgedRowsWithTheRegisterAndSchemaSlugs()
}//end class
