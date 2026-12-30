<?php

/**
 * CaseRepetition grows the next realisation of a completed repeating item, once, until its rule is spent.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Case
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-cases/spec.md#requirement-stages-nest-and-complete-by-a-written-rule
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Case;

use OCA\OpenRegister\Db\CaseItem;
use OCA\OpenRegister\Db\CaseItemAudit;
use OCA\OpenRegister\Db\CaseItemAuditMapperInterface;
use OCA\OpenRegister\Db\CaseItemMapperInterface;
use OCA\OpenRegister\Service\Case\CasePlanStateMachine;
use OCA\OpenRegister\Service\Case\CasePlanStore;
use OCA\OpenRegister\Service\Case\CasePlanTree;
use OCA\OpenRegister\Service\Case\CaseRepetition;
use OCA\OpenRegister\Service\Case\CaseTransitionCause;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class CaseRepetitionTest extends TestCase {

	/**
	 * Rows the mapper was asked to insert.
	 *
	 * @var array<int, CaseItem>
	 */
	private array $inserted = [];

	/**
	 * The causes recorded for created rows.
	 *
	 * @var array<int, CaseTransitionCause>
	 */
	private array $causes = [];

	private function caseRepetition(): CaseRepetition {
		$items = $this->createMock(CaseItemMapperInterface::class);
		$items->method('insert')->willReturnCallback(
			function (CaseItem $row): CaseItem {
				$this->inserted[] = $row;

				return $row;
			}
		);
		$store = new CasePlanStore($items, $this->createMock(CaseItemAuditMapperInterface::class), $this->createMock(IDBConnection::class), $this->createMock(LoggerInterface::class));
		$machine = $this->createMock(CasePlanStateMachine::class);
		$machine->method('store')->willReturn($store);
		$machine->method('recordCreationOf')->willReturnCallback(
			function (CaseItem $item, CaseTransitionCause $why): void {
				$this->causes[] = $why;
			}
		);

		return new CaseRepetition($machine);
	}

	private function row(int $id, string $state, int $count, ?array $rule = ['max' => 3]): CaseItem {
		$row = new CaseItem();
		$row->setId($id);
		$row->setUuid('uuid-' . $id);
		$row->setItemKey('assessment');
		$row->setName('Assessment');
		$row->setObjectUuid('obj-1');
		$row->setState($state);
		$row->setRealisationCount($count);
		$row->setRepetition($rule);
		$row->setRequired(true);
		$row->setCandidateGroups(['kcc']);

		return $row;
	}

	public function testACompletedRepeatingItemGrowsItsNextRealisation(): void {
		$made = $this->caseRepetition()->repeat(new CasePlanTree([$this->row(1, CaseItem::STATE_COMPLETED, 1)]));

		$this->assertSame(1, $made);
		$this->assertCount(1, $this->inserted);
		$next = $this->inserted[0];
		$this->assertSame(2, $next->getRealisationCount());
		$this->assertSame(CaseItem::STATE_AVAILABLE, $next->getState());
		$this->assertSame('assessment', $next->getItemKey());
		$this->assertSame(['max' => 3], $next->getRepetition());
		$this->assertSame(['kcc'], $next->getCandidateGroups());
		$this->assertTrue($next->getRequired());
		$this->assertSame(CaseItemAudit::CAUSE_REALISATION, $this->causes[0]->cause);
		$this->assertSame('uuid-1', $this->causes[0]->causeRef);
	}

	public function testASpentRuleAnUnfinishedRowAndARowWithoutARuleGrowNothing(): void {
		$tree = new CasePlanTree(
			[
				$this->row(1, CaseItem::STATE_COMPLETED, 3),
			]
		);
		$this->assertSame(0, $this->caseRepetition()->repeat($tree));
		$this->assertSame(0, $this->caseRepetition()->repeat(new CasePlanTree([$this->row(2, CaseItem::STATE_ACTIVE, 1)])));
		$this->assertSame(0, $this->caseRepetition()->repeat(new CasePlanTree([$this->row(3, CaseItem::STATE_COMPLETED, 1, null)])));
		$this->assertSame([], $this->inserted);
	}

	public function testAnExistingNextRealisationIsNotCreatedTwice(): void {
		$tree = new CasePlanTree(
			[
				$this->row(1, CaseItem::STATE_COMPLETED, 1),
				$this->row(2, CaseItem::STATE_ACTIVE, 2),
			]
		);

		$this->assertSame(0, $this->caseRepetition()->repeat($tree));
		$this->assertSame([], $this->inserted);
	}
}
