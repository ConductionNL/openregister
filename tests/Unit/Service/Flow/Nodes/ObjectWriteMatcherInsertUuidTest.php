<?php

/**
 * ObjectWriteMatcher::insertUuid(): the uuid a single uuid match names for an insert, or none.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteMatcher;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWritePlan;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteTemplate;
use OCP\IL10N;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteMatcher::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectWritePlan::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteTemplate::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class ObjectWriteMatcherInsertUuidTest extends TestCase {

	private const UUID = '0b6f1f2a-6a4c-4c3e-9d6e-6c3b2a1f0e9d';

	private function matcher(): ObjectWriteMatcher {
		return new ObjectWriteMatcher($this->createMock(ObjectOperationsInterface::class), new ObjectWriteTemplate(), $this->createMock(IL10N::class));
	}//end matcher()

	private function plan(array $pairs): ObjectWritePlan {
		$register = new Register();
		$register->setId(1);
		$schema = new Schema();
		$schema->setId(2);
		$plan = new ObjectWritePlan(config: [], owner: $this->createMock(IUser::class), register: $register, schema: $schema);
		$plan->pairs = $pairs;

		return $plan;
	}//end plan()

	public function testASingleUuidPairNamesTheUuid(): void {
		$this->assertSame(self::UUID, $this->matcher()->insertUuid($this->plan([['property' => 'uuid', 'value' => '{{ id }}']]), ['id' => ' '.self::UUID.' ']));
		$this->assertSame(self::UUID, $this->matcher()->insertUuid($this->plan([['property' => '@self.uuid', 'value' => self::UUID]]), []));
	}//end testASingleUuidPairNamesTheUuid()

	public function testAnythingElseNamesNoUuid(): void {
		$cases = [
			'two pairs'           => [[['property' => 'uuid', 'value' => self::UUID], ['property' => 'name', 'value' => 'x']], []],
			'another property'    => [[['property' => 'sourceId', 'value' => self::UUID]], []],
			'an unresolved value' => [[['property' => 'uuid', 'value' => '{{ missing }}']], []],
			'a list value'        => [[['property' => 'uuid', 'value' => '{{ ids }}']], ['ids' => [self::UUID]]],
			'not a uuid'          => [[['property' => 'uuid', 'value' => 'case-1']], []],
		];

		foreach ($cases as $label => [$pairs, $json]) {
			$this->assertSame('', $this->matcher()->insertUuid($this->plan($pairs), $json), $label);
		}
	}//end testAnythingElseNamesNoUuid()
}//end class
