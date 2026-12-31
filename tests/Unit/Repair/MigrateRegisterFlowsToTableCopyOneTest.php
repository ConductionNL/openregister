<?php

/**
 * Tests MigrateRegisterFlowsToTable::copyOne(), the per-write copy (openregister#2905).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Repair\MigrateRegisterFlowsToTable;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A flow written in the register after the last upgrade reaches the flow table.
 */
class MigrateRegisterFlowsToTableCopyOneTest extends TestCase {
	/**
	 * @var FlowMapper&MockObject
	 */
	private FlowMapper&MockObject $flowMapper;

	/**
	 * @var MigrateRegisterFlowsToTable
	 */
	private MigrateRegisterFlowsToTable $step;

	/**
	 * Build the step with a mocked flow table.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->flowMapper = $this->createMock(FlowMapper::class);
		$this->step       = new MigrateRegisterFlowsToTable(
			$this->flowMapper,
			$this->createMock(ObjectService::class),
			$this->createMock(LoggerInterface::class)
		);
	}

	/**
	 * A register object as the save path hands it to the listener.
	 *
	 * @param array<string, mixed> $data The object's payload.
	 *
	 * @return ObjectEntity The entity.
	 */
	private function written(array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('flow-uuid-1');
		$entity->setOwner('jan');
		$entity->setOrganisation('org-1');
		$entity->setObject($data);
		return $entity;
	}

	/**
	 * A new register flow is inserted with its uuid, owner and organisation, disabled.
	 *
	 * @return void
	 */
	public function testANewRegisterFlowIsInsertedDisabledWithItsUuidAndTenant(): void {
		$this->flowMapper->method('findByUuid')->willThrowException(new DoesNotExistException('none'));
		$captured = null;
		$this->flowMapper->expects($this->once())->method('insert')
			->willReturnCallback(function (Flow $flow) use (&$captured): Flow {
				$captured = $flow;
				return $flow;
			});
		$this->flowMapper->expects($this->never())->method('update');

		$tally = $this->step->copyOne($this->written(['name' => 'Register flow', 'nodes' => [['id' => 'a']], 'enabled' => true]));

		$this->assertSame(1, $tally->moved);
		$this->assertSame('flow-uuid-1', $captured->getUuid());
		$this->assertSame('Register flow', $captured->getName());
		$this->assertSame('jan', $captured->getOwner());
		$this->assertSame('org-1', $captured->getOrganisation());
		$this->assertFalse($captured->getEnabled());
	}

	/**
	 * An edit refreshes the definition but keeps enabled, owner and organisation.
	 *
	 * @return void
	 */
	public function testAnEditRefreshesTheDefinitionAndKeepsEnabledAndTenant(): void {
		$existing = new Flow();
		$existing->setUuid('flow-uuid-1');
		$existing->setName('Old name');
		$existing->setEnabled(true);
		$existing->setOwner('piet');
		$existing->setOrganisation('org-1');
		$this->flowMapper->method('findByUuid')->willReturn($existing);
		$this->flowMapper->expects($this->never())->method('insert');
		$this->flowMapper->expects($this->once())->method('update')->willReturnArgument(0);

		$tally = $this->step->copyOne($this->written(['name' => 'New name', 'description' => 'edited', 'nodes' => [['id' => 'a']], 'enabled' => false]));

		$this->assertSame(1, $tally->already);
		$this->assertSame('New name', $existing->getName());
		$this->assertSame('edited', $existing->getDescription());
		$this->assertTrue($existing->getEnabled());
		$this->assertSame('piet', $existing->getOwner());
	}

	/**
	 * An object that carries the row's own definition leaves the row unwritten.
	 *
	 * @return void
	 */
	public function testAnUnchangedDefinitionDoesNotWriteTheRow(): void {
		$existing = new Flow();
		$existing->setUuid('flow-uuid-1');
		$existing->setName('Same name');
		$existing->setNodes([['id' => 'a']]);
		$existing->resetUpdatedFields();
		$this->flowMapper->method('findByUuid')->willReturn($existing);
		$this->flowMapper->expects($this->never())->method('insert');
		$this->flowMapper->expects($this->never())->method('update');

		$tally = $this->step->copyOne($this->written(['name' => 'Same name', 'nodes' => [['id' => 'a']]]));

		$this->assertSame(1, $tally->already);
		$this->assertSame(0, $tally->failed);
		$this->assertNull($existing->getUpdated());
	}

	/**
	 * An object that is not a flow definition is never written to the table.
	 *
	 * @return void
	 */
	public function testAnObjectWithoutNodesEdgesOrTriggerIsNotCopied(): void {
		$this->flowMapper->expects($this->never())->method('findByUuid');
		$this->flowMapper->expects($this->never())->method('insert');

		$tally = $this->step->copyOne($this->written(['name' => 'Not a flow']));

		$this->assertSame(1, $tally->notFlows);
	}

	/**
	 * A failing lookup counts as failed and writes nothing.
	 *
	 * @return void
	 */
	public function testAFailingLookupWritesNothing(): void {
		$this->flowMapper->method('findByUuid')->willThrowException(new RuntimeException('db down'));
		$this->flowMapper->expects($this->never())->method('insert');
		$this->flowMapper->expects($this->never())->method('update');

		$tally = $this->step->copyOne($this->written(['name' => 'Register flow', 'nodes' => [['id' => 'a']]]));

		$this->assertSame(1, $tally->failed);
	}
}
