<?php

/**
 * Unit tests for ReportSectionWidget: the widget head every rendered section carries.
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

use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionWidget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The head names the section and the register and schema it reads; the subtitle is left to the caller.
 */
#[CoversClass(ReportSectionWidget::class)]
#[UsesClass(ReportSectionSource::class)]
final class ReportSectionWidgetTest extends TestCase {

	private function source(): ReportSectionSource {
		return new ReportSectionSource(
			template: ['dataSource' => ['register' => 'zaken', 'schema' => 'meldingen']],
			section: []
		);
	}

	public function testTheHeadCarriesTheSectionsTitleKeyTypeAndSource(): void {
		$head = (new ReportSectionWidget())->head(
			section: ['key' => 'perStatus', 'title' => 'Per status', 'type' => 'series'],
			source: $this->source()
		);

		$this->assertSame(
			[
				'title' => 'Per status',
				'key' => 'perStatus',
				'subtitle' => '',
				'type' => 'series',
				'dataSource' => ['mode' => 'aggregation', 'register' => 'zaken', 'schema' => 'meldingen'],
			],
			$head
		);
	}

	public function testWithoutATitleTheKeyIsTheTitleAndTheTypeDefaultsToGrouped(): void {
		$head = (new ReportSectionWidget())->head(section: ['key' => 'perStatus'], source: $this->source());

		$this->assertSame('perStatus', $head['title']);
		$this->assertSame('grouped', $head['type']);
	}

	public function testASectionWithoutTitleOrKeyGetsEmptyStrings(): void {
		$head = (new ReportSectionWidget())->head(section: [], source: $this->source());

		$this->assertSame(['', ''], [$head['title'], $head['key']]);
	}
}
