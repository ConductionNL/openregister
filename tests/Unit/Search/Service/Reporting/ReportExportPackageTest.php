<?php

/**
 * A report's rows mapped to an export package, and the required-field check.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/report-export-package/specs/rapportage-bi-export/spec.md#requirement-a-template-may-map-its-rows-to-an-export-package
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportExportPackage;
use PHPUnit\Framework\TestCase;

final class ReportExportPackageTest extends TestCase {

	private const MAPPING = [
		'elements' => [
			'title'       => ['from' => 'title', 'required' => true],
			'meta.date'   => ['from' => 'publishedAt', 'required' => true],
			'meta.office' => ['from' => 'office'],
		],
	];

	public function testRowsMapToOneElementEachInTheirOrder(): void {
		$rows = [
			['title' => 'Besluit A', 'publishedAt' => '2026-12-01', 'office' => 'Noord'],
			['title' => 'Besluit B', 'publishedAt' => '2026-12-02', 'office' => ''],
		];

		$this->assertSame(
			[
				['title' => 'Besluit A', 'meta' => ['date' => '2026-12-01', 'office' => 'Noord']],
				['title' => 'Besluit B', 'meta' => ['date' => '2026-12-02']],
			],
			(new ReportExportPackage())->package($rows, self::MAPPING)
		);
	}

	public function testARowWithoutARequiredFieldRefusesThePackageAndNamesIt(): void {
		$rows = [
			['title' => 'Besluit A', 'publishedAt' => '2026-12-01'],
			['title' => '', 'office' => 'Zuid'],
			['title' => 'Besluit C', 'publishedAt' => '2026-12-03'],
		];

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The export package is incomplete: row 2 lacks title, meta.date');
		(new ReportExportPackage())->package($rows, self::MAPPING);
	}

	public function testNoRowsGiveAnEmptyPackage(): void {
		$this->assertSame([], (new ReportExportPackage())->package([], self::MAPPING));
	}

	public function testAValueThatIsAlsoAParentIsRefused(): void {
		foreach ([['meta' => ['from' => 'a'], 'meta.date' => ['from' => 'b']], ['a.b.c' => ['from' => 'x'], 'a.b' => ['from' => 'y']]] as $elements) {
			try {
				(new ReportExportPackage())->elements(['elements' => $elements]);
				$this->fail('mapping accepted: '.json_encode($elements));
			} catch (InvalidArgumentException $refused) {
				$this->assertStringContainsString('MUST NOT also be the parent', $refused->getMessage());
			}
		}
	}

	public function testAPathWithAnEmptyStepIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('empty step');
		(new ReportExportPackage())->elements(['elements' => ['meta..date' => ['from' => 'b']]]);
	}

	public function testAMalformedMappingIsRefused(): void {
		foreach ([null, [], ['elements' => []], ['elements' => ['title' => []]], ['elements' => ['title' => ['from' => '']]]] as $mapping) {
			try {
				(new ReportExportPackage())->elements($mapping);
				$this->fail('mapping accepted: '.json_encode($mapping));
			} catch (InvalidArgumentException $refused) {
				$this->assertMatchesRegularExpression('/MUST name/', $refused->getMessage());
			}
		}
	}
}//end class
