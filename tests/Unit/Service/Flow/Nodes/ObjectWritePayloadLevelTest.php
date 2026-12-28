<?php

/**
 * A payload level names its keys by their dotted path and nests under a key for the same plan and item.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWritePayloadLevel;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWritePlan;
use OCP\IUser;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Flow\Nodes\ObjectWritePayloadLevel
 * @uses \OCA\OpenRegister\Service\Flow\Nodes\ObjectWritePlan
 * @uses \OCA\OpenRegister\Db\Register
 * @uses \OCA\OpenRegister\Db\Schema
 */
class ObjectWritePayloadLevelTest extends TestCase {

	/**
	 * The top level for a plan and an item.
	 *
	 * @return ObjectWritePayloadLevel
	 */
	private function top(): ObjectWritePayloadLevel {
		$plan = new ObjectWritePlan(config: [], owner: $this->createMock(IUser::class), register: new Register(), schema: new Schema());

		return new ObjectWritePayloadLevel(plan: $plan, json: ['name' => 'Ada']);
	}//end top()

	public function testAtTheTopAKeyIsItsOwnPath(): void {
		$this->assertSame('address', $this->top()->pathOf(key: 'address'));
		$this->assertSame('0', $this->top()->pathOf(key: 0));
	}//end testAtTheTopAKeyIsItsOwnPath()

	public function testANestedLevelPrefixesItsKeysAndKeepsThePlanAndItem(): void {
		$top    = $this->top();
		$nested = $top->nested(key: 'address')->nested(key: 'geo');

		$this->assertSame('address.geo.', $nested->prefix);
		$this->assertSame('address.geo.lat', $nested->pathOf(key: 'lat'));
		$this->assertSame($top->plan, $nested->plan);
		$this->assertSame(['name' => 'Ada'], $nested->json);
		$this->assertSame('', $top->prefix);
	}//end testANestedLevelPrefixesItsKeysAndKeepsThePlanAndItem()
}//end class
