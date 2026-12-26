<?php

/**
 * Characterisation tests for how TransparencyComplianceReport reads a TOOI concept's label and the year
 * a document is counted in.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Search\Service\Reporting\TransparencyCategoryVocabulary;
use OCA\OpenRegister\Search\Service\Reporting\TransparencyComplianceReport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The concept label and year helpers of TransparencyComplianceReport.
 */
class TransparencyReportLabelsAndYearsTest extends TestCase {

	/**
	 * Call one private static helper of TransparencyComplianceReport.
	 *
	 * @param string $method    The helper.
	 * @param array  $arguments Its named arguments.
	 *
	 * @return mixed What it returned.
	 */
	private static function call(string $method, array $arguments): mixed {
		$reflection = new ReflectionMethod(TransparencyComplianceReport::class, $method);
		return $reflection->invokeArgs(null, $arguments);
	}//end call()

	/**
	 * Concepts and the label read from each.
	 *
	 * @return array<string, array{mixed, mixed}>
	 */
	public static function concepts(): array {
		return [
			'skos label'          => [['skos:prefLabel' => 'convenanten', 'prefLabel' => 'other'], 'convenanten'],
			'plain label'         => [['prefLabel' => 'jaarplannen'], 'jaarplannen'],
			'tagged value'        => [['skos:prefLabel' => ['@value' => 'adviezen', '@language' => 'nl']], 'adviezen'],
			'list of tagged'      => [['skos:prefLabel' => [['@value' => 'agenda\'s', '@language' => 'nl']]], 'agenda\'s'],
			'list of plain'       => [['skos:prefLabel' => ['besluiten']], 'besluiten'],
			'empty list'          => [['skos:prefLabel' => []], null],
			'no label'            => [['@id' => 'https://example.org/c1'], null],
			'not an array at all' => ['just a string', null],
		];
	}//end concepts()

	/**
	 * The skos or plain preferred label, a tagged value or the first of a list.
	 *
	 * @param mixed $concept  The concept.
	 * @param mixed $expected The label read.
	 *
	 * @return void
	 */
	#[DataProvider('concepts')]
	public function testTheLabelOfAConcept(mixed $concept, mixed $expected): void {
		$label = new ReflectionMethod(TransparencyCategoryVocabulary::class, 'conceptLabel');
		$this->assertSame($expected, $label->invoke(new TransparencyCategoryVocabulary(), $concept));
	}//end testTheLabelOfAConcept()

	/**
	 * A day gives its year; no day gives no year.
	 *
	 * @return void
	 */
	public function testTheYearOfADay(): void {
		$this->assertSame(2025, self::call('yearOf', ['reference' => '2025-03-01']));
		$this->assertNull(self::call('yearOf', ['reference' => null]));
	}//end testTheYearOfADay()

	/**
	 * A published document is on time on or before its deadline, late after it, and without
	 * a deadline published without one.
	 *
	 * @return void
	 */
	public function testThePublishedStatus(): void {
		$this->assertSame('onTime', self::call('publishedStatus', ['published' => '2025-03-01', 'deadline' => '2025-03-01']));
		$this->assertSame('late', self::call('publishedStatus', ['published' => '2025-03-02', 'deadline' => '2025-03-01']));
		$this->assertSame('publishedWithoutDeadline', self::call('publishedStatus', ['published' => '2025-03-02', 'deadline' => null]));
	}//end testThePublishedStatus()
}//end class
