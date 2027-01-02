<?php

/**
 * BulkWriteGuardsTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Service\Object
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Kernel\Contracts\Core\CurrentFlowRunInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectQuotaInterface;
use OCA\OpenRegister\Service\Object\BulkRowRules;
use OCA\OpenRegister\Service\Object\BulkWriteGuards;
use OCA\OpenRegister\Service\Object\SaveObjects\BulkObjectQuota;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The guards value keeps the flow run and the quota it was given, and the row
 * rules expose them under the names the bulk save reads.
 */
#[CoversClass(BulkWriteGuards::class)]
#[CoversClass(BulkRowRules::class)]
final class BulkWriteGuardsTest extends TestCase {

	/**
	 * Both guards come back as the same instances, on the value and on the rules.
	 *
	 * @return void
	 */
	public function testRowRulesExposeTheGuardsTheyWereGiven(): void {
		$run   = $this->createMock(CurrentFlowRunInterface::class);
		$quota = new BulkObjectQuota($this->createMock(ObjectQuotaInterface::class), new NullLogger());

		$guards = new BulkWriteGuards(runContext: $run, quota: $quota);
		$rules  = new BulkRowRules(guards: $guards);

		$this->assertSame($run, $guards->runContext);
		$this->assertSame($quota, $guards->quota);
		$this->assertSame($run, $rules->runContext);
		$this->assertSame($quota, $rules->quota);
	}//end testRowRulesExposeTheGuardsTheyWereGiven()

	/**
	 * Without guards, the rules have neither a flow run nor a quota.
	 *
	 * @return void
	 */
	public function testRowRulesWithoutGuardsHaveNeither(): void {
		$rules = new BulkRowRules();

		$this->assertNull($rules->runContext);
		$this->assertNull($rules->quota);
		$this->assertNull((new BulkWriteGuards())->runContext);
	}//end testRowRulesWithoutGuardsHaveNeither()
}//end class
