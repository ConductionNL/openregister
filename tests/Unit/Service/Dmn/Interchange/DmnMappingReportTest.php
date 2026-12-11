<?php

/**
 * Unit tests for the DMN mapping report.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Dmn\Interchange
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Dmn\Interchange;

use OCA\OpenRegister\Service\Dmn\Interchange\DmnMappingReport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The report serialises its refusals and notes, including ones absorbed from another report.
 */
#[CoversClass(DmnMappingReport::class)]
final class DmnMappingReportTest extends TestCase {

	/**
	 * jsonSerialize() carries both lists under their own keys, in recording order.
	 *
	 * @return void
	 */
	public function testJsonCarriesRefusalsAndNotes(): void {
		$other = new DmnMappingReport();
		$other->note('decision d2', 'label dropped');

		$report = new DmnMappingReport();
		$report->refuse('rule r1', 'FEEL range not supported');
		$report->absorb($other);

		$this->assertTrue($report->refused());
		$this->assertSame(
			[
				'refusals' => [['element' => 'rule r1', 'reason' => 'FEEL range not supported']],
				'notes'    => [['element' => 'decision d2', 'note' => 'label dropped']],
			],
			$report->jsonSerialize()
		);
		$this->assertSame(['refusals' => [], 'notes' => []], (new DmnMappingReport())->jsonSerialize());
	}//end testJsonCarriesRefusalsAndNotes()
}//end class
