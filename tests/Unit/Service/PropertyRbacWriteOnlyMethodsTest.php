<?php

/**
 * PropertyRbacHandler's writeOnly methods: strip on read, find what a write left out, restore it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/row-field-level-security/spec.md#requirement-writeonly-properties-must-never-be-returned-on-any-read
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\FieldRulesSourceInterface;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\PropertyRbacCaller;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\PropertyRbacRules;
use OCA\OpenRegister\Service\Rbac\OmittedWriteOnly;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\OpenRegister\Service\PropertyRbacHandler
 * @covers \OCA\OpenRegister\Service\PropertyRbacWriteOnlyMethods
 * @uses   \OCA\OpenRegister\Service\PropertyRbacRules
 * @uses   \OCA\OpenRegister\Service\PropertyWriteOnlyRules
 * @uses   \OCA\OpenRegister\Service\Rbac\OmittedWriteOnly
 */
final class PropertyRbacWriteOnlyMethodsTest extends TestCase {

	private PropertyRbacHandler $handler;

	private Schema $schema;

	protected function setUp(): void {
		$this->handler = new PropertyRbacHandler(
			caller: new PropertyRbacCaller($this->createMock(IUserSession::class), $this->createMock(IGroupManager::class)),
			rules: new PropertyRbacRules(
				conditionMatcher: $this->createMock(ConditionMatcher::class),
				stateFieldRules: $this->createMock(FieldRulesSourceInterface::class)
			),
			logger: $this->createMock(LoggerInterface::class)
		);
		$this->schema = new Schema();
		$this->schema->setProperties(
			[
				'name'   => ['type' => 'string'],
				'apiKey' => ['type' => 'string', 'writeOnly' => true],
				'secret' => ['type' => 'string', 'writeOnly' => true],
			]
		);
	}//end setUp()

	public function testAReadLosesEveryWriteOnlyPropertyAndKeepsTheRest(): void {
		$stripped = $this->handler->stripWriteOnlyProperties(
			schema: $this->schema,
			object: ['name' => 'Webhook', 'apiKey' => 'sk-1', 'secret' => 's-1']
		);

		$this->assertSame(['name' => 'Webhook'], $stripped);
	}//end testAReadLosesEveryWriteOnlyPropertyAndKeepsTheRest()

	public function testASchemaWithoutWriteOnlyPropertiesLeavesTheObjectAlone(): void {
		$plain = new Schema();
		$plain->setProperties(['name' => ['type' => 'string']]);

		$this->assertSame(['name' => 'Webhook'], $this->handler->stripWriteOnlyProperties(schema: $plain, object: ['name' => 'Webhook']));
	}//end testASchemaWithoutWriteOnlyPropertiesLeavesTheObjectAlone()

	public function testAWriteThatLeavesOutAWriteOnlyPropertyNamesIt(): void {
		$omitted = $this->handler->collectOmittedWriteOnlyPaths(schema: $this->schema, incoming: ['name' => 'Webhook', 'secret' => 'new']);

		$this->assertSame(['apiKey'], $omitted);
	}//end testAWriteThatLeavesOutAWriteOnlyPropertyNamesIt()

	public function testTheStoredValueOfAnOmittedWriteOnlyPropertyIsRestored(): void {
		$restored = $this->handler->restoreWriteOnlyValues(
			prepared: ['name' => 'Renamed', 'secret' => 'new'],
			omitted: new OmittedWriteOnly(stored: ['name' => 'Webhook', 'apiKey' => 'sk-1', 'secret' => 's-1'], paths: ['apiKey'])
		);

		$this->assertSame('sk-1', $restored['apiKey']);
		$this->assertSame('new', $restored['secret'], 'a value the write sent is kept');
		$this->assertSame('Renamed', $restored['name']);
	}//end testTheStoredValueOfAnOmittedWriteOnlyPropertyIsRestored()

	public function testNothingStoredMeansNothingIsRestored(): void {
		$restored = $this->handler->restoreWriteOnlyValues(
			prepared: ['name' => 'Webhook'],
			omitted: new OmittedWriteOnly(stored: ['name' => 'Webhook'], paths: ['apiKey'])
		);

		$this->assertArrayNotHasKey('apiKey', $restored);
	}//end testNothingStoredMeansNothingIsRestored()
}//end class
