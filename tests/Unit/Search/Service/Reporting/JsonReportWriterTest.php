<?php

/**
 * Direct test of a rendered report written as json.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Search\Service\Reporting\JsonReportWriter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins the document JsonReportWriter writes: its keys, its version and what a section carries.
 */
#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\JsonReportWriter::class)]
final class JsonReportWriterTest extends TestCase {

	/**
	 * The report payload the writer is handed.
	 *
	 * @return array<string, string>
	 */
	private function dashboard(): array {
		return ['titel' => 'Jaarcijfers 2026', 'beschrijving' => 'Per kanaal', 'category' => 'Gemeente Voorbeeld', 'generated' => '2026-12-25T10:00:00+00:00'];
	}

	/**
	 * Every section type is written with its labels, its values and its period, in the documented keys.
	 *
	 * @return void
	 */
	public function testEverySectionIsWrittenInTheDocumentedShape(): void {
		$sections = [
			['widget' => ['key' => 'total', 'title' => 'Total', 'subtitle' => '2026', 'type' => 'total'], 'data' => ['groups' => [['key' => 'Total', 'value' => 5]]]],
			['widget' => ['title' => 'Per channel', 'subtitle' => '2026', 'type' => 'grouped'], 'data' => [
				'groups' => [['key' => 'mail', 'value' => 4]],
				'table'  => ['columns' => ['channel', 'Cases'], 'rows' => [['mail', 4]]],
			]],
			['widget' => ['title' => 'Share', 'subtitle' => '2026', 'type' => 'metric'], 'data' => [
				'groups' => [['key' => 'Share', 'value' => 0.4]],
				'metric' => ['value' => 0.4, 'decimals' => 1, 'unit' => '%', 'level' => 'ok', 'thresholds' => []],
			]],
		];

		$document = json_decode((new JsonReportWriter())->write($this->dashboard(), $sections), true, 512, JSON_THROW_ON_ERROR);

		$this->assertSame(['version', 'title', 'description', 'organisation', 'generated', 'sections'], array_keys($document));
		$this->assertSame(JsonReportWriter::VERSION, $document['version']);
		$this->assertSame(
			['Jaarcijfers 2026', 'Per kanaal', 'Gemeente Voorbeeld', '2026-12-25T10:00:00+00:00'],
			[$document['title'], $document['description'], $document['organisation'], $document['generated']]
		);
		$this->assertSame(['key' => 'total', 'title' => 'Total', 'period' => '2026', 'type' => 'total', 'groups' => [['key' => 'Total', 'value' => 5]]], $document['sections'][0]);
		$this->assertSame(['channel', 'Cases'], $document['sections'][1]['table']['columns']);
		$this->assertArrayNotHasKey('metric', $document['sections'][1]);
		$this->assertSame('%', $document['sections'][2]['metric']['unit']);
		$this->assertArrayNotHasKey('table', $document['sections'][2]);
	}

	/**
	 * A section without data is written with an empty group list, and a report without a Dutch title uses its `title` key.
	 *
	 * @return void
	 */
	public function testASectionWithoutDataHasNoGroups(): void {
		$document = json_decode(
			(new JsonReportWriter())->write(['title' => 'Annual figures'], [['widget' => ['title' => 'Empty', 'type' => 'total'], 'data' => null]]),
			true,
			512,
			JSON_THROW_ON_ERROR
		);

		$this->assertSame('Annual figures', $document['title']);
		$this->assertSame('', $document['description']);
		$this->assertSame(['key' => '', 'title' => 'Empty', 'period' => '', 'type' => 'total', 'groups' => []], $document['sections'][0]);
	}

	/**
	 * A comparison block says which comparison it is; the block of the requested period does not.
	 *
	 * @return void
	 */
	public function testAComparisonBlockNamesItsComparison(): void {
		$sections = [
			['widget' => ['key' => 'result', 'title' => 'Result', 'subtitle' => '2026', 'type' => 'total'], 'data' => ['groups' => []]],
			[
				'widget' => ['key' => 'result', 'title' => 'Result', 'subtitle' => '2025', 'type' => 'total', 'comparison' => 'previous-year'],
				'data'   => ['groups' => []],
			],
		];

		$document = json_decode((new JsonReportWriter())->write($this->dashboard(), $sections), true, 512, JSON_THROW_ON_ERROR);

		$this->assertArrayNotHasKey('comparison', $document['sections'][0]);
		$this->assertSame('previous-year', $document['sections'][1]['comparison']);
	}
}
