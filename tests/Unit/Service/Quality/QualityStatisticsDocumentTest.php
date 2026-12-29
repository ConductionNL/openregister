<?php

/**
 * QualityStatisticsDocument reads the stats route's shape out of the engine's json document.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Quality;

use OCA\OpenRegister\Service\Quality\QualityStatisticsDocument;
use PHPUnit\Framework\TestCase;
use RuntimeException;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

final class QualityStatisticsDocumentTest extends TestCase {
	public function testAnEmptySetGivesANullAverageAndZeroCounts(): void {
		$document = ['sections' => [
			['key' => 'average', 'groups' => [['key' => 'value', 'value' => null]]],
			['key' => 'buckets', 'groups' => [['key' => 'unscored', 'value' => 0]]],
			['key' => 'histogram', 'groups' => array_fill(0, 10, ['key' => 'x', 'value' => 0])],
		]];

		$statistics = (new QualityStatisticsDocument())->statistics(document: $document);

		self::assertNull($statistics['average']);
		self::assertSame(0, $statistics['total']);
		self::assertSame(['good' => 0, 'fair' => 0, 'poor' => 0], $statistics['buckets']);
		self::assertSame(['min' => 0.9, 'max' => 1.0, 'count' => 0], $statistics['histogram'][9]);
	}//end testAnEmptySetGivesANullAverageAndZeroCounts()

	public function testADocumentWithoutTheTemplatesSectionsIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('histogram');

		(new QualityStatisticsDocument())->statistics(document: ['sections' => [['key' => 'average', 'groups' => []]]]);
	}//end testADocumentWithoutTheTemplatesSectionsIsRefused()
}//end class
