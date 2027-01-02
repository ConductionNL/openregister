<?php

/**
 * TransparencyComplianceReport: Woo publication timeliness per category, the annual report and the publication package.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.MissingReturn -- PHPUnit fixtures and tests; the signature IS the contract.
// phpcs:disable Squiz.Commenting.VariableComment.Missing -- typed mock fixtures; the declaration IS the description.

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowReader;
use OCA\OpenRegister\Search\Service\Reporting\TransparencyComplianceReport;
use OCA\OpenRegister\Search\Service\Reporting\TransparencyReportFields;
use OCA\OpenRegister\Search\Service\Reporting\TransparencyReportRequest;
use OCA\OpenRegister\Search\Service\Reporting\TransparencyReportTarget;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class TransparencyComplianceReportTest extends TestCase {
	private const BESLUITENLIJSTEN = "Agenda's en besluitenlijsten bestuurscolleges";
	private const VERGADERSTUKKEN_URI = 'https://identifier.overheid.nl/tooi/def/thes/kern/c_db4862c3';

	private ReportRowReader&MockObject $reader;
	private DateTimeImmutable $today;

	protected function setUp(): void {
		$register = new Register();
		$register->setId(9);
		$register->setSlug('woo-publicaties');
		$schema = new Schema();
		$schema->setId(31);
		$schema->setSlug('documenten');

		$this->today = new DateTimeImmutable('2026-12-05T12:00:00+00:00');
		$this->reader = $this->createMock(ReportRowReader::class);
		$this->reader->method('pair')->willReturn([$register, $schema]);
		$this->reader->method('rows')->willReturnCallback(
			static function (Register $register, Schema $schema, array $filter, array $fields): \Generator {
				yield from [
					self::doc(id: 'a', title: 'Besluitenlijst 7 januari', category: self::BESLUITENLIJSTEN, published: '2025-01-10', deadline: '2025-01-14'),
					self::doc(id: 'b', title: 'Besluitenlijst 14 januari', category: self::BESLUITENLIJSTEN, published: '2025-01-22', deadline: '2025-01-21'),
					self::doc(id: 'c', title: 'Besluitenlijst 21 januari', category: self::BESLUITENLIJSTEN, published: null, deadline: '2025-01-28'),
					self::doc(id: 'd', title: 'Raadsvoorstel', category: self::VERGADERSTUKKEN_URI, published: '2025-03-05', deadline: '2025-03-05'),
					self::doc(id: 'e', title: 'Onderzoek', category: 'onderzoeksrapporten', published: '2025-09-01', deadline: null),
					self::doc(id: 'f', title: 'Gepland', category: 'Onderzoeksrapporten', published: '2027-01-01', deadline: '2025-12-31'),
					self::doc(id: 'g', title: 'Besluitenlijst 2024', category: self::BESLUITENLIJSTEN, published: '2024-02-01', deadline: '2024-02-05'),
					self::doc(id: 'h', title: 'Zonder categorie', category: null, published: '2025-04-01', deadline: '2025-04-02'),
				];
			}
		);
	}

	private static function doc(string $id, string $title, ?string $category, ?string $published, ?string $deadline): array {
		return [
			'titel' => $title,
			'categorie' => $category,
			'publicatiedatum' => $published,
			'wettelijke_deadline' => $deadline,
			'@self' => ['id' => $id, 'created' => '2026-11-01T10:00:00+00:00'],
		];
	}

	private function report(): TransparencyComplianceReport {
		return new TransparencyComplianceReport(reader: $this->reader);
	}

	public function testComplianceCountsEachVerdictPerCategoryAndInTotal(): void {
		$result = $this->report()->compliance(
			request: new TransparencyReportRequest(target: new TransparencyReportTarget(registerRef: 'woo-publicaties', schemaRef: ''), year: 2025, fields: new TransparencyReportFields(), today: $this->today)
		);

		$byCategory = array_column($result['categories'], null, 'category');
		$this->assertSame(
			['total' => 3, 'onTime' => 1, 'late' => 1, 'notPublished' => 1, 'overdue' => 1, 'publishedWithoutDeadline' => 0, 'compliance' => 33.3],
			array_intersect_key(
				$byCategory[self::BESLUITENLIJSTEN],
				array_flip(['total', 'onTime', 'late', 'notPublished', 'overdue', 'publishedWithoutDeadline', 'compliance'])
			)
		);
		// Matched by TOOI URI; published on the deadline day is on time.
		$this->assertSame(1, $byCategory['Vergaderstukken decentrale overheden']['onTime']);
		$this->assertSame(self::VERGADERSTUKKEN_URI, $byCategory['Vergaderstukken decentrale overheden']['uri']);
		// Matched by label, case-insensitively; a publication date in the future is not published, and its deadline passed.
		$this->assertSame(1, $byCategory['Onderzoeksrapporten']['publishedWithoutDeadline']);
		$this->assertSame(1, $byCategory['Onderzoeksrapporten']['overdue']);
		$this->assertSame(1, $byCategory['Zonder categorie']['onTime']);
		$this->assertSame(7, $result['totals']['total']);
		$this->assertSame(3, $result['totals']['onTime']);
		$this->assertSame(42.9, $result['compliance']);
		$this->assertSame(2025, $result['year']);
		$this->assertSame('woo-publicaties', $result['register']);
	}

	public function testTheAnnualReportListsEveryTooiCategoryTheTrendAndTheDocuments(): void {
		$content = $this->report()->annualContent(
			request: new TransparencyReportRequest(target: new TransparencyReportTarget(registerRef: 'woo-publicaties', schemaRef: ''), year: 2025, fields: new TransparencyReportFields(), today: $this->today)
		);

		$this->assertSame('Woo-jaarrapportage 2025', $content->dashboard['titel']);
		$this->assertCount(4, $content->resolvedWidgets);

		$perCategory = $content->resolvedWidgets[0]['data']['table'];
		$this->assertSame('Tijdig (%)', $perCategory['columns'][7]);
		// 17 TOOI categories, the uncategorised row, and the total.
		$this->assertCount(19, $perCategory['rows']);
		$this->assertSame(['Totaal', 7, 3, 1, 2, 2, 1, 42.9], end($perCategory['rows']));

		$trend = array_column($content->resolvedWidgets[2]['data']['table']['rows'], null, 0);
		$this->assertSame([self::BESLUITENLIJSTEN, 1, 3, 2, 100.0, 33.3], $trend[self::BESLUITENLIJSTEN]);

		$documents = $content->resolvedWidgets[3]['data']['table']['rows'];
		$this->assertCount(7, $documents);
		$this->assertContains(['b', 'Besluitenlijst 14 januari', self::BESLUITENLIJSTEN, '2025-01-21', '2025-01-22', 'te laat gepubliceerd'], $documents);
	}

	public function testThePublicationPackageCarriesEveryDocumentWithAPublicationDate(): void {
		$package = $this->report()->publicationPackage(
			request: new TransparencyReportRequest(target: new TransparencyReportTarget(registerRef: 'woo-publicaties', schemaRef: ''), year: 2025, fields: new TransparencyReportFields(), today: $this->today),
			reference: static fn (string $register, string $schema, string $id): string => "https://nc.example/$register/$schema/$id"
		);

		$this->assertSame(6, $package['count']);
		$first = $package['documents'][0];
		$this->assertSame('a', $first['identifier']);
		$this->assertSame('Besluitenlijst 7 januari', $first['title']);
		$this->assertSame(self::BESLUITENLIJSTEN, $first['category']);
		$this->assertSame('2025-01-10', $first['publicationDate']);
		$this->assertSame('https://nc.example/woo-publicaties/documenten/a', $first['documentReference']);
		$this->assertSame(
			[['resource' => 'https://identifier.overheid.nl/tooi/def/thes/kern/c_3a248e3a', 'label' => self::BESLUITENLIJSTEN]],
			$first['diwoo']['classificatiecollectie']['informatiecategorieen']
		);
		$this->assertNotContains('c', array_column($package['documents'], 'identifier'));
	}

	public function testOtherFieldNamesAreConfiguration(): void {
		$fields = TransparencyReportFields::fromParams(params: ['deadlineField' => 'termijn', 'publishedField' => '@self.published']);

		$this->assertSame(['categorie', '@self.published', 'termijn', 'titel'], $fields->read());

		$this->expectException(InvalidArgumentException::class);
		TransparencyReportFields::fromParams(params: ['categoryField' => 'a b']);
	}
}//end class
