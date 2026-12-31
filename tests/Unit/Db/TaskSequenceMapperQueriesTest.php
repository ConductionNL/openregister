<?php

/**
 * The sequence mapper's access paths: by uuid, the single running sequence
 * per anchor, and an anchor's history newest-first
 * (flow-approval-consolidation task 1.2).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\TaskMapper;
use OCA\OpenRegister\Db\TaskSequence;
use OCA\OpenRegister\Db\TaskSequenceMapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\TaskSequenceMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\TaskSequence::class)]
#[CoversClass(\OCA\OpenRegister\Db\TaskMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\Task::class)]
#[UsesClass(\OCA\OpenRegister\Db\LinkColumn::class)]
#[UsesClass(\OCA\OpenRegister\Db\TypedFieldsJson::class)]
class TaskSequenceMapperQueriesTest extends TestCase {
	use FluentQueryBuilderTrait;

	private function row(string $uuid, string $status): array {
		return [
			'id' => 1,
			'uuid' => $uuid,
			'template_id' => 'tpl-1',
			'status' => $status,
			'anchor_object_uuid' => 'obj-1',
			'position_cursor' => 1,
		];
	}//end row()

	public function testFindRunningFiltersOnStatusAnchorAndTemplate(): void {
		$mapper = new TaskSequenceMapper(db: $this->connectionWith(rows: [$this->row('seq-1', 'running')]));

		$found = $mapper->findRunning(anchorObjectUuid: 'obj-1', templateId: 'tpl-1');

		self::assertSame('seq-1', $found->getUuid());
		$predicates = array_filter($this->calls, static fn (array $call): bool => $call[0] === 'expr.eq');
		$columns = array_map(static fn (array $call): mixed => $call[1], $predicates);
		self::assertContains('anchor_object_uuid', $columns);
		self::assertContains('template_id', $columns);
		self::assertContains('status', $columns, 'only the RUNNING sequence answers the gate');
	}//end testFindRunningFiltersOnStatusAnchorAndTemplate()

	public function testFindRunningWithNoRowIsNull(): void {
		$mapper = new TaskSequenceMapper(db: $this->connectionWith(rows: []));

		self::assertNull($mapper->findRunning(anchorObjectUuid: 'obj-1', templateId: 'tpl-1'));
	}//end testFindRunningWithNoRowIsNull()

	public function testFindNewestForAnchorOrdersByOpenTimeDescending(): void {
		$mapper = new TaskSequenceMapper(db: $this->connectionWith(rows: [$this->row('seq-2', 'rejected'), $this->row('seq-1', 'rejected')]));

		$newest = $mapper->findNewestForAnchor(anchorObjectUuid: 'obj-1', templateId: 'tpl-1');

		self::assertSame('seq-2', $newest->getUuid());
		$orderings = array_filter($this->calls, static fn (array $call): bool => in_array($call[0], ['orderBy', 'addOrderBy'], true));
		self::assertNotSame([], $orderings, 'history must be explicitly ordered, never id-lucky');
	}//end testFindNewestForAnchorOrdersByOpenTimeDescending()

	public function testFindNewestForTemplateDoesNotFilterOnAnAnchor(): void {
		$mapper = new TaskSequenceMapper(db: $this->connectionWith(rows: [$this->row('seq-9', 'rejected')]));

		$newest = $mapper->findNewestForTemplate(templateId: 'tpl-1');

		self::assertSame('seq-9', $newest->getUuid());

		// The whole point of this finder: it aggregates ACROSS anchors, so an
		// anchor predicate would silently answer a different question than the
		// caller asked. Its siblings all constrain the anchor; this one must not.
		$predicates = array_filter($this->calls, static fn (array $call): bool => $call[0] === 'expr.eq');
		$columns = array_map(static fn (array $call): mixed => $call[1], $predicates);
		self::assertContains('template_id', $columns);
		self::assertNotContains('anchor_object_uuid', $columns, 'a template-wide finder must not constrain the anchor');

		// One row off the index, not a scan the caller trims.
		$limits = array_filter($this->calls, static fn (array $call): bool => $call[0] === 'setMaxResults');
		self::assertNotSame([], $limits, 'the newest row must be taken by the query, not in PHP');
	}//end testFindNewestForTemplateDoesNotFilterOnAnAnchor()

	public function testFindNewestForTemplateWithNoRunIsNull(): void {
		$mapper = new TaskSequenceMapper(db: $this->connectionWith(rows: []));

		self::assertNull($mapper->findNewestForTemplate(templateId: 'tpl-1'));
	}//end testFindNewestForTemplateWithNoRunIsNull()

	public function testATerminalStatusReadsAsTerminal(): void {
		$sequence = new TaskSequence();
		$sequence->setStatus(TaskSequence::STATUS_REJECTED);

		self::assertTrue($sequence->isTerminal());
		$sequence->setStatus(TaskSequence::STATUS_RUNNING);
		self::assertFalse($sequence->isTerminal());
		self::assertArrayHasKey('positionCursor', $sequence->jsonSerialize());
	}//end testATerminalStatusReadsAsTerminal()

	public function testFindBySequenceReadsInOrdinalOrder(): void {
		$mapper = new TaskMapper(db: $this->connectionWith(rows: []));

		$mapper->findBySequence(sequenceUuid: 'seq-1');

		$ordered = array_filter($this->calls, static fn (array $call): bool => $call[0] === 'orderBy' && $call[1] === 'sequence_position');
		self::assertNotSame([], $ordered, 'ordinal order is the only order a sequence has');
	}//end testFindBySequenceReadsInOrdinalOrder()
}//end class
