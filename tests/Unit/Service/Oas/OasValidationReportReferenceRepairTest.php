<?php

/**
 * Direct tests for OasValidationReport::referenceRepair.
 *
 * The repair pass it hands out knows the document's component names and
 * reports into this very report: a dangling `$ref` lands here as an error, a
 * reference that only differs in case is fixed silently, and a reference to a
 * known component leaves the report empty.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Oas
 *
 * @author  Conduction Development Team <dev@conduction.nl>
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/oas-validation/spec.md#scenario-pagination-structure-follows-api-42
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Oas;

use OCA\OpenRegister\Service\Oas\OasReferenceRepair;
use OCA\OpenRegister\Service\Oas\OasValidationReport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Oas\OasValidationReport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\OasReferenceRepair::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\OasValidationReport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\OasIssue::class)]
final class OasValidationReportReferenceRepairTest extends TestCase {

	/**
	 * A dangling reference found by the repair pass is reported on this report.
	 *
	 * @return void
	 */
	public function testADanglingReferenceIsReportedOnThisReport(): void {
		$report = new OasValidationReport();
		$repair = $report->referenceRepair(['Zaak']);
		$schema = ['$ref' => '#/components/schemas/Besluit'];

		$this->assertInstanceOf(OasReferenceRepair::class, $repair);
		$repair->repair($schema, 'paths./besluiten.get');

		$errors = $report->getErrors();
		$this->assertCount(1, $errors);
		$this->assertSame('paths./besluiten.get.$ref', $errors[0]['path']);
		$this->assertSame(OasValidationReport::CODE_DANGLING_REF, $errors[0]['code']);
		$this->assertSame('string', $schema['type']);
		$this->assertArrayNotHasKey('$ref', $schema);
	}//end testADanglingReferenceIsReportedOnThisReport()

	/**
	 * The component names given are the ones the repair pass resolves against.
	 *
	 * @return void
	 */
	public function testTheGivenComponentNamesAreKnownToTheRepair(): void {
		$report = new OasValidationReport();
		$exact = ['$ref' => '#/components/schemas/Zaak'];
		$cased = ['$ref' => '#/components/schemas/zaak'];

		$repair = $report->referenceRepair(['Zaak']);
		$repair->repair($exact, 'a');
		$repair->repair($cased, 'b');

		$this->assertSame('#/components/schemas/Zaak', $exact['$ref']);
		$this->assertSame('#/components/schemas/Zaak', $cased['$ref']);
		$this->assertTrue($report->isEmpty());
	}//end testTheGivenComponentNamesAreKnownToTheRepair()

	/**
	 * Each call hands out a fresh pass over its own names, on the same report.
	 *
	 * @return void
	 */
	public function testEachPassUsesItsOwnNamesAndTheSameReport(): void {
		$report = new OasValidationReport();
		$first = ['$ref' => '#/components/schemas/Zaak'];
		$second = ['$ref' => '#/components/schemas/Zaak'];

		$report->referenceRepair(['Zaak'])->repair($first, 'one');
		$report->referenceRepair(['Besluit'])->repair($second, 'two');

		$this->assertSame('#/components/schemas/Zaak', $first['$ref']);
		$this->assertCount(1, $report->getErrors());
		$this->assertSame('two.$ref', $report->getErrors()[0]['path']);
	}//end testEachPassUsesItsOwnNamesAndTheSameReport()
}//end class
