<?php

/**
 * Unit tests for ReportSectionRun: the section, its source and its period.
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
 * @spec openspec/changes/report-audit-trail-entries/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-list-audit-trail-entries
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionRun;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionRun::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportPeriod::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource::class)]
class ReportSectionRunTest extends TestCase {

	private static function sectionRun(array $section): ReportSectionRun {
		$source = new ReportSectionSource(template: ['dataSource' => ['register' => 'zaken', 'schema' => 'meldingen']], section: $section);

		return new ReportSectionRun($source, $section, new ReportPeriod('2026-01-01', '2026-03-31'));
	}

	public function testASectionWithoutATypeIsGrouped(): void {
		$this->assertSame('grouped', self::sectionRun([])->type());
		$this->assertSame('series', self::sectionRun(['type' => 'series'])->type());
	}

	public function testASectionThatCountsMayReadObjects(): void {
		foreach (['grouped', 'total', 'series', 'metric'] as $type) {
			self::sectionRun(['type' => $type])->assertCountsObjects();
		}

		$this->addToAssertionCount(1);
	}

	public function testAnEntryListOverObjectsIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Only a section over the audit trail can list entries');

		self::sectionRun(['type' => 'entries', 'columns' => ['action']])->assertCountsObjects();
	}
}
