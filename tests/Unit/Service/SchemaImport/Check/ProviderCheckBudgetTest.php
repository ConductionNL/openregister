<?php

declare(strict_types=1);

/**
 * ProviderCheckBudget Unit Tests.
 *
 * The per-provider request budget of an import check run and the error that stops a provider.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Check
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
 */

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Check;

use OCA\OpenRegister\Service\SchemaImport\Check\ProviderCheckBudget;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ProviderCheckBudget.
 */
class ProviderCheckBudgetTest extends TestCase {

	/**
	 * A budget allows exactly its limit of requests and counts only the allowed ones.
	 *
	 * @return void
	 */
	public function testSpendsUpToTheLimit(): void {
		$budget = new ProviderCheckBudget(limit: 2);

		$this->assertTrue($budget->spend());
		$this->assertTrue($budget->spend());
		$this->assertFalse($budget->spend());
		$this->assertFalse($budget->spend());
		$this->assertSame(2, $budget->spent());
	}//end testSpendsUpToTheLimit()

	/**
	 * The default budget is thirty requests.
	 *
	 * @return void
	 */
	public function testDefaultLimit(): void {
		$budget  = new ProviderCheckBudget();
		$allowed = 0;
		for ($i = 0; $i < 40; $i++) {
			if ($budget->spend() === true) {
				$allowed++;
			}
		}

		$this->assertSame(ProviderCheckBudget::DEFAULT_LIMIT, $allowed);
		$this->assertSame(30, ProviderCheckBudget::DEFAULT_LIMIT);
	}//end testDefaultLimit()

	/**
	 * A zero budget allows nothing.
	 *
	 * @return void
	 */
	public function testZeroLimitAllowsNothing(): void {
		$budget = new ProviderCheckBudget(limit: 0);

		$this->assertFalse($budget->spend());
		$this->assertSame(0, $budget->spent());
	}//end testZeroLimitAllowsNothing()

	/**
	 * A provider answers until it is stopped, and then names the error that stopped it.
	 *
	 * @return void
	 */
	public function testStopRemembersTheError(): void {
		$budget = new ProviderCheckBudget();
		$this->assertNull($budget->stoppedBy());

		$budget->stop('rate_limited');
		$this->assertSame('rate_limited', $budget->stoppedBy());
	}//end testStopRemembersTheError()
}//end class
