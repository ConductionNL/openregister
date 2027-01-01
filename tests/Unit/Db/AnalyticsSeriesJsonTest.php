<?php

/**
 * Direct test of how an analytics series decodes its labels and datasets.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\AnalyticsSeries;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins how an analytics series decodes its stored labels and datasets.
 */
class AnalyticsSeriesJsonTest extends TestCase {

	/**
	 * Stored text and what it decodes to.
	 *
	 * @return array<string, array{string|null, array}>
	 */
	public static function stored(): array {
		return [
			'list' => ['["jan","feb"]', ['jan', 'feb']],
			'object' => ['{"a":1}', ['a' => 1]],
			'scalar' => ['"jan"', []],
			'number' => ['5', []],
			'empty' => ['', []],
			'null' => [null, []],
			'corrupt' => ['[broken', []],
		];
	}//end stored()

	/**
	 * Labels decode to an array, and anything else to an empty one.
	 *
	 * @param string|null $stored   The stored text.
	 * @param array       $expected The decoded labels.
	 *
	 * @return void
	 */
	#[DataProvider('stored')]
	public function testLabels(?string $stored, array $expected): void {
		$series = new AnalyticsSeries();
		$series->setLabels($stored);

		$this->assertSame($expected, $series->getLabelsArray());
		$this->assertSame($expected, $series->jsonSerialize()['labels']);
	}//end testLabels()

	/**
	 * Datasets decode the same way.
	 *
	 * @param string|null $stored   The stored text.
	 * @param array       $expected The decoded datasets.
	 *
	 * @return void
	 */
	#[DataProvider('stored')]
	public function testDatasets(?string $stored, array $expected): void {
		$series = new AnalyticsSeries();
		$series->setDatasets($stored);

		$this->assertSame($expected, $series->getDatasetsArray());
		$this->assertSame($expected, $series->jsonSerialize()['datasets']);
	}//end testDatasets()

	/**
	 * Labels and datasets are decoded independently and keep the other columns.
	 *
	 * @return void
	 */
	public function testColumnsStayIndependent(): void {
		$series = new AnalyticsSeries();
		$series->setTitle('Zaken per maand');
		$series->setLabels('["jan"]');
		$series->setDatasets('[{"label":"open","data":[4]}]');
		$json = $series->jsonSerialize();

		$this->assertSame('Zaken per maand', $json['title']);
		$this->assertSame(['jan'], $json['labels']);
		$this->assertSame([['label' => 'open', 'data' => [4]]], $json['datasets']);
	}//end testColumnsStayIndependent()
}//end class
