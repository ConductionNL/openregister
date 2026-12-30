<?php

/**
 * FlowTriggerMapper: one request reads each index answer once.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\Flow\FlowTriggerSet;
use OCA\OpenRegister\Db\FlowTriggerMapper;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The index reads every object event makes are held until a write through the mapper.
 */
#[CoversClass(\OCA\OpenRegister\Db\FlowTriggerMapper::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow\FlowTriggerSet::class)]
final class FlowTriggerMapperHeldReadsTest extends TestCase {
	use RecordsQueries;

	/**
	 * The selects that ran.
	 *
	 * @return int How many queries executed a read.
	 */
	private function reads(): int {
		return count(
			array_filter(
				array: $this->queries,
				callback: static fn (array $calls): bool => in_array(needle: 'executeQuery()', haystack: $calls, strict: true)
			)
		);
	}//end reads()

	/**
	 * Asking the same questions again reads nothing; a different table is its own question.
	 *
	 * @return void
	 */
	public function testTheSameQuestionIsReadOncePerRequest(): void {
		$this->results = [[['flow_uuid' => 'f-1']], [['flow_uuid' => 'f-1'], ['flow_uuid' => 'f-2']], [['flow_uuid' => 'f-3']]];
		$mapper = new FlowTriggerMapper(db: $this->recordingDb());
		$zaak = new RegisterSchemaRef(register: 'zaken', schema: 'zaak');

		$this->assertSame(expected: ['f-1'], actual: $mapper->flowUuidsSubscribedTo(event: 'object.created', table: $zaak));
		$this->assertSame(expected: ['f-1', 'f-2'], actual: $mapper->representedFlowUuids());
		$this->assertSame(expected: ['f-1'], actual: $mapper->flowUuidsSubscribedTo(event: 'object.created', table: $zaak));
		$this->assertSame(expected: ['f-1', 'f-2'], actual: $mapper->representedFlowUuids());
		$this->assertSame(expected: 2, actual: $this->reads(), message: 'two questions, two reads');

		$besluit = new RegisterSchemaRef(register: 'zaken', schema: 'besluit');
		$this->assertSame(expected: ['f-3'], actual: $mapper->flowUuidsSubscribedTo(event: 'object.created', table: $besluit));
		$this->assertSame(expected: 3, actual: $this->reads(), message: 'another schema is another question');
	}//end testTheSameQuestionIsReadOncePerRequest()

	/**
	 * Replacing or deleting a flow's triggers makes the next question read the index again.
	 *
	 * @return void
	 */
	public function testAWriteReadsTheIndexAgain(): void {
		$this->results = [[['flow_uuid' => 'f-1']], [['flow_uuid' => 'f-1'], ['flow_uuid' => 'f-2']], [['flow_uuid' => 'f-2']]];
		$mapper = new FlowTriggerMapper(db: $this->recordingDb());

		$this->assertSame(expected: ['f-1'], actual: $mapper->representedFlowUuids());
		$mapper->replaceFor(
			set: new FlowTriggerSet(
				flowUuid: 'f-2',
				triggers: [['event' => 'object.created', 'register' => 'zaken', 'schema' => 'zaak']],
				enabled: true
			)
		);
		$this->assertSame(expected: ['f-1', 'f-2'], actual: $mapper->representedFlowUuids(), message: 'read again after a replace');

		$mapper->deleteFor(flowUuid: 'f-1');
		$this->assertSame(expected: ['f-2'], actual: $mapper->representedFlowUuids(), message: 'read again after a delete');
	}//end testAWriteReadsTheIndexAgain()
}//end class
