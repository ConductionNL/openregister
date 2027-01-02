<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Unit test for the step that drops the retired chat engine's feedback table.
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

use OCA\OpenRegister\Migration\Version1Date20261229050000;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The feedback table is dropped once, and a schema without it is left alone.
 *
 *
 * @spec openspec/changes/chat-engine-remains/specs/chat-ai/spec.md#requirement-the-retired-chat-engine-leaves-nothing-behind
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20261229050000::class)]
class Version1Date20261229050000Test extends TestCase {

	/**
	 * The step drops the feedback table when it is there.
	 *
	 * @return void
	 */
	public function testTheFeedbackTableIsDropped(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->expects($this->once())->method('hasTable')->with('openregister_feedback')->willReturn(true);
		$schema->expects($this->once())->method('dropTable')->with('openregister_feedback');

		$step = new Version1Date20261229050000();
		$output = $this->createStub(IOutput::class);
		$this->assertSame(expected: $schema, actual: $step->changeSchema($output, static fn () => $schema, []));
	}//end testTheFeedbackTableIsDropped()

	/**
	 * A schema without the table is returned unchanged.
	 *
	 * @return void
	 */
	public function testASchemaWithoutTheTableIsLeftAlone(): void {
		$gone = $this->createMock(ISchemaWrapper::class);
		$gone->method('hasTable')->willReturn(false);
		$gone->expects($this->never())->method('dropTable');

		$step = new Version1Date20261229050000();
		$output = $this->createStub(IOutput::class);
		$this->assertSame(expected: $gone, actual: $step->changeSchema($output, static fn () => $gone, []));
	}//end testASchemaWithoutTheTableIsLeftAlone()
}//end class
