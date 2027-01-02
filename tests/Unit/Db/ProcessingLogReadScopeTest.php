<?php

/**
 * ProcessingLogReadScope: which part of the processing log a read may see.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use Error;
use OCA\OpenRegister\Db\ProcessingLogReadScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The scope defaults to the widest read the mapper allowed: no period, no organisation, no confidential entries.
 */
#[CoversClass(ProcessingLogReadScope::class)]
final class ProcessingLogReadScopeTest extends TestCase {

	/**
	 * A scope built without arguments is unbounded in time, covers every organisation and hides confidential entries.
	 *
	 * @return void
	 */
	public function testTheDefaultsAreTheWidestReadWithoutConfidentialEntries(): void {
		$scope = new ProcessingLogReadScope();

		$this->assertNull(actual: $scope->from);
		$this->assertNull(actual: $scope->to);
		$this->assertNull(actual: $scope->organisationId);
		$this->assertFalse(condition: $scope->includeConfidential);
	}//end testTheDefaultsAreTheWidestReadWithoutConfidentialEntries()

	/**
	 * Every bound it was given is held as given.
	 *
	 * @return void
	 */
	public function testAScopeHoldsThePeriodTheOrganisationAndTheConfidentialFlag(): void {
		$from = new DateTime('2026-01-01');
		$to   = new DateTime('2026-12-31');

		$scope = new ProcessingLogReadScope(from: $from, to: $to, organisationId: 'org-1', includeConfidential: true);

		$this->assertSame(expected: $from, actual: $scope->from);
		$this->assertSame(expected: $to, actual: $scope->to);
		$this->assertSame(expected: 'org-1', actual: $scope->organisationId);
		$this->assertTrue(condition: $scope->includeConfidential);
	}//end testAScopeHoldsThePeriodTheOrganisationAndTheConfidentialFlag()

	/**
	 * A scope cannot be widened after it is built.
	 *
	 * @return void
	 */
	public function testAScopeCannotBeWidenedAfterConstruction(): void {
		$scope = new ProcessingLogReadScope();

		$this->expectException(exception: Error::class);
		$this->expectExceptionMessage(message: 'readonly');

		// @phpstan-ignore-next-line assign.readOnlyProperty
		$scope->includeConfidential = true;
	}//end testAScopeCannotBeWidenedAfterConstruction()
}//end class
