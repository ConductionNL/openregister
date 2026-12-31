<?php

/**
 * Unit tests for TaskSequenceRows: the row a new task sequence opens with.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\OpenRegister\Db\TaskSequence;
use OCA\OpenRegister\Service\Task\ResolvedChain;
use OCA\OpenRegister\Service\Task\SequenceAnchor;
use OCA\OpenRegister\Service\Task\SequenceProvenance;
use OCA\OpenRegister\Service\Task\TaskSequenceRows;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

#[UsesClass(\OCA\OpenRegister\Service\Task\ResolvedChain::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\SequenceAnchor::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\SequenceProvenance::class)]
#[CoversClass(\OCA\OpenRegister\Service\Task\TaskSequenceRows::class)]
final class TaskSequenceRowsTest extends TestCase {

	/**
	 * A sequence opened from a full template carries the template, the anchor and the run that started it.
	 *
	 * @return void
	 */
	public function testOpenCopiesTheTemplateAnchorAndProvenance(): void {
		$template = [
			'templateId' => 'tpl-1',
			'templateVersion' => 3,
			'schemaId' => '7',
			'name' => 'intake',
			'positions' => [['order' => 2], ['order' => 3]],
		];
		$anchor   = new SequenceAnchor('obj-1', 'alice', 5, new SequenceProvenance('run-1', 'node-1'));

		$sequence = (new TaskSequenceRows())->open(new ResolvedChain($template), $anchor);

		$this->assertTrue(Uuid::isValid((string)$sequence->getUuid()));
		$this->assertSame('tpl-1', $sequence->getTemplateId());
		$this->assertSame(3, $sequence->getTemplateVersion());
		$this->assertSame($template, $sequence->getTemplateSnapshot());
		$this->assertSame(7, $sequence->getSchemaId());
		$this->assertSame('intake', $sequence->getChainKey());
		$this->assertNull($sequence->getResolvedTier());
		$this->assertSame(2, $sequence->getPositionCursor());
		$this->assertSame('obj-1', $sequence->getAnchorObjectUuid());
		$this->assertSame(5, $sequence->getRegisterId());
		$this->assertSame('alice', $sequence->getRequesterId());
		$this->assertSame('run-1', $sequence->getRunUuid());
		$this->assertSame('node-1', $sequence->getNodeId());
		$this->assertSame(TaskSequence::STATUS_RUNNING, $sequence->getStatus());
		$this->assertNotNull($sequence->getOpenedAt());
	}//end testOpenCopiesTheTemplateAnchorAndProvenance()

	/**
	 * A tier's positions are recorded and set the cursor; a bare template falls back to its defaults.
	 *
	 * @return void
	 */
	public function testTierPositionsWinAndABareTemplateTakesTheDefaults(): void {
		$chain = new ResolvedChain(['positions' => [['order' => 9]]], [['order' => 4]]);

		$sequence = (new TaskSequenceRows())->open($chain, new SequenceAnchor('obj-2'));

		$this->assertSame(['positions' => [['order' => 4]]], $sequence->getResolvedTier());
		$this->assertSame(4, $sequence->getPositionCursor());
		$this->assertSame('', $sequence->getTemplateId());
		$this->assertSame(1, $sequence->getTemplateVersion());
		$this->assertNull($sequence->getSchemaId());
		$this->assertSame('', $sequence->getChainKey());
		$this->assertNull($sequence->getRunUuid());
		$this->assertNull($sequence->getNodeId());
		$this->assertSame(TaskSequence::STATUS_RUNNING, $sequence->getStatus());
	}//end testTierPositionsWinAndABareTemplateTakesTheDefaults()

	/**
	 * A chain without positions starts at the first position.
	 *
	 * @return void
	 */
	public function testAChainWithoutPositionsStartsAtOne(): void {
		$sequence = (new TaskSequenceRows())->open(new ResolvedChain([]), new SequenceAnchor('obj-3'));

		$this->assertSame(1, $sequence->getPositionCursor());
	}//end testAChainWithoutPositionsStartsAtOne()
}//end class
