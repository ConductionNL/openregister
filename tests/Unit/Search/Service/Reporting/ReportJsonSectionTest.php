<?php

/**
 * Unit tests for ReportJsonSection: picking one section of a json report by key or position.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Search\Service\Reporting\ReportJsonSection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A key wins over a position, the first of two sections with one key is picked, and an unknown name is null.
 */
#[CoversClass(ReportJsonSection::class)]
final class ReportJsonSectionTest extends TestCase {

	private function document(): array {
		return [
			'sections' => [
				['key' => 'cases', 'title' => 'Cases this year'],
				['key' => 'cases', 'title' => 'Cases last year'],
				'not a section',
				['key' => '0', 'title' => 'Named zero'],
				['title' => 'No key'],
			],
		];
	}

	public function testASectionIsPickedByItsKey(): void {
		$section = (new ReportJsonSection())->pick(document: $this->document(), wanted: 'cases');

		$this->assertSame('Cases this year', $section['title'] ?? null);
	}

	public function testAKeyWinsOverAPosition(): void {
		$section = (new ReportJsonSection())->pick(document: $this->document(), wanted: '0');

		$this->assertSame('Named zero', $section['title'] ?? null);
	}

	public function testAPositionCountsOnlyTheSectionsThatAreObjects(): void {
		$section = (new ReportJsonSection())->pick(document: $this->document(), wanted: '3');

		$this->assertSame('No key', $section['title'] ?? null);
	}

	public function testAPositionPastTheLastSectionIsNull(): void {
		$this->assertNull((new ReportJsonSection())->pick(document: $this->document(), wanted: '9'));
	}

	public function testAnUnknownKeyIsNull(): void {
		$this->assertNull((new ReportJsonSection())->pick(document: $this->document(), wanted: 'invoices'));
	}

	public function testAReportWithoutSectionsHasNone(): void {
		$this->assertNull((new ReportJsonSection())->pick(document: ['title' => 'Empty'], wanted: '0'));
	}

	private function comparedDocument(): array {
		return [
			'sections' => [
				['key' => 'result', 'title' => 'Result 2023', 'comparison' => 'earlier-year'],
				['key' => 'result', 'title' => 'Result 2024'],
				['key' => 'result', 'title' => 'Result 2023 Q4', 'comparison' => 'previous-period'],
				['key' => 'result', 'title' => 'Result 2023 same days', 'comparison' => 'previous-year'],
				['key' => 'plain', 'title' => 'Plain'],
			],
		];
	}

	public function testWithoutAPeriodTheRequestedBlockIsPickedEvenAfterAnEarlierYear(): void {
		$section = (new ReportJsonSection())->pick(document: $this->comparedDocument(), wanted: 'result');

		$this->assertSame('Result 2024', $section['title'] ?? null);
	}

	public function testAPeriodPicksThatComparisonBlock(): void {
		$document  = $this->comparedDocument();
		$lastYear  = (new ReportJsonSection(period: 'previous-year'))->pick(document: $document, wanted: 'result');
		$lastBlock = (new ReportJsonSection(period: 'previous-period'))->pick(document: $document, wanted: 'result');

		$this->assertSame('Result 2023 same days', $lastYear['title'] ?? null);
		$this->assertSame('Result 2023 Q4', $lastBlock['title'] ?? null);
	}

	public function testAPeriodTheSectionDoesNotHaveIsNull(): void {
		$this->assertNull((new ReportJsonSection(period: 'previous-period'))->pick(document: $this->comparedDocument(), wanted: 'plain'));
	}

	public function testAPositionWithAPeriodIsNull(): void {
		$this->assertNull((new ReportJsonSection(period: 'previous-year'))->pick(document: $this->comparedDocument(), wanted: '1'));
	}
}
