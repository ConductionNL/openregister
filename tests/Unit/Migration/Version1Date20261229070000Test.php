<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Unit test for the step that drops the retired chat engine's message and conversation tables.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20261229070000;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * The message and conversation tables are dropped in that order, and a schema without them is left alone.
 *
 * @covers \OCA\OpenRegister\Migration\Version1Date20261229070000
 *
 * @spec openspec/changes/chat-engine-remains/specs/chat-ai/spec.md#requirement-the-retired-chat-engine-leaves-nothing-behind
 */
class Version1Date20261229070000Test extends TestCase {

	/**
	 * The step drops the messages table first, then the conversations it points at.
	 *
	 * @return void
	 */
	public function testTheMessageAndConversationTablesAreDroppedInOrder(): void {
		$dropped = [];
		$schema  = $this->createMock(originalClassName: ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(true);
		$schema->expects($this->exactly(2))->method('dropTable')->willReturnCallback(
			function (string $table) use (&$dropped, &$schema): ISchemaWrapper {
				$dropped[] = $table;
				return $schema;
			}
		);

		$step = new Version1Date20261229070000();
		$output = $this->createMock(originalClassName: IOutput::class);
		$this->assertSame(expected: $schema, actual: $step->changeSchema($output, static fn () => $schema, []));
		$this->assertSame(expected: ['openregister_messages', 'openregister_conversations'], actual: $dropped);
	}//end testTheMessageAndConversationTablesAreDroppedInOrder()

	/**
	 * A schema without the table is returned unchanged.
	 *
	 * @return void
	 */
	public function testASchemaWithoutTheTableIsLeftAlone(): void {
		$gone = $this->createMock(originalClassName: ISchemaWrapper::class);
		$gone->method('hasTable')->willReturn(false);
		$gone->expects($this->never())->method('dropTable');

		$step = new Version1Date20261229070000();
		$output = $this->createMock(originalClassName: IOutput::class);
		$this->assertSame(expected: $gone, actual: $step->changeSchema($output, static fn () => $gone, []));
	}//end testASchemaWithoutTheTableIsLeftAlone()
}//end class
