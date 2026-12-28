<?php

/**
 * Unit tests for ReportSectionEnrichers: the optional services that add to a grouped section's data.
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

use OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices;
use OCA\OpenRegister\Search\Service\Aggregation\TimeseriesRequestValidator;
use OCA\OpenRegister\Search\Service\Reporting\ReportMultiValueGroups;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionEnrichers;
use OCA\OpenRegister\Service\Aggregation\AggregationRunnerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Both enrichers are optional: absent by default, and kept as given.
 */
#[CoversClass(ReportSectionEnrichers::class)]
#[UsesClass(ReportMultiValueGroups::class)]
#[UsesClass(AggregationControllerServices::class)]
final class ReportSectionEnrichersTest extends TestCase {

	public function testWithoutArgumentsNeitherEnricherIsThere(): void {
		$enrichers = new ReportSectionEnrichers();

		$this->assertNull($enrichers->vocabulary);
		$this->assertNull($enrichers->multiValue);
	}

	public function testTheEnricherGivenIsKeptAndTheOtherStaysAbsent(): void {
		$services   = new AggregationControllerServices($this->createMock(AggregationRunnerInterface::class), $this->createMock(TimeseriesRequestValidator::class));
		$multiValue = new ReportMultiValueGroups($services);

		$enrichers = new ReportSectionEnrichers(multiValue: $multiValue);

		$this->assertSame($multiValue, $enrichers->multiValue);
		$this->assertNull($enrichers->vocabulary);
	}
}
