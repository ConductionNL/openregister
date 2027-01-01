<?php

/**
 * UndeclaredPropertyConditions reads a schema once and logs a key once, for a schema named by object.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Rbac\UndeclaredPropertyConditions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Rbac\UndeclaredPropertyConditions::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\NestedMatchPath::class)]
final class UndeclaredPropertyConditionsRepeatTest extends TestCase {

	/**
	 * Two evaluations of one rule read the schema once and warn once; both refuse.
	 *
	 * @return void
	 */
	public function testARepeatedRuleReadsAndWarnsOnce(): void {
		$schema = new Schema();
		$schema->setProperties(['title' => ['type' => 'string']]);

		$mapper = $this->createMock(SchemaMapperInterface::class);
		$mapper->expects($this->once())->method('find')->with('5', [], false, false)->willReturn($schema);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(SchemaMapperInterface::class)->willReturn($mapper);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with(
				'[ConditionMatcher] A rule names a property its schema does not declare; the condition matches no record',
				['schema' => '5', 'key' => 'status.code']
			);

		$conditions = new UndeclaredPropertyConditions($container, $logger);
		$object     = ['@self' => ['schema' => ['id' => 5]], 'title' => 'x'];

		$this->assertTrue($conditions->refuses(['status.code' => 'open'], $object));
		$this->assertTrue($conditions->refuses(['status.code' => 'closed'], $object));
		$this->assertFalse($conditions->refuses(['title' => 'x'], $object));
	}//end testARepeatedRuleReadsAndWarnsOnce()
}//end class
