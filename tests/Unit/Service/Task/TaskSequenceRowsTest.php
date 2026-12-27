<?php

/**
 * Tests for the row a new task sequence starts as.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Task
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\OpenRegister\Db\TaskSequence;
use OCA\OpenRegister\Service\Task\ResolvedChain;
use OCA\OpenRegister\Service\Task\SequenceAnchor;
use OCA\OpenRegister\Service\Task\SequenceProvenance;
use OCA\OpenRegister\Service\Task\TaskSequenceRows;
use PHPUnit\Framework\TestCase;

/**
 * TaskSequenceRows opens a running sequence from the chain's template, its anchor and its provenance.
 */
final class TaskSequenceRowsTest extends TestCase {

	/**
	 * A template with a schema, a version and two positions.
	 *
	 * @return array<string, mixed>
	 */
	private static function template(): array {
		return [
			'templateId'      => 'intake',
			'templateVersion' => 3,
			'schemaId'        => '12',
			'name'            => 'intake-chain',
			'positions'       => [['order' => 2, 'title' => 'Check'], ['order' => 3, 'title' => 'Decide']],
		];
	}//end template()

	/**
	 * The template, the anchor and the provenance are copied onto a running sequence.
	 *
	 * @return void
	 */
	public function testOpenCopiesTheTemplateAnchorAndProvenance(): void {
		$sequence = (new TaskSequenceRows())->open(
			chain: new ResolvedChain(template: self::template()),
			anchor: new SequenceAnchor(
				objectUuid: 'obj-1',
				requesterId: 'anna',
				registerId: 5,
				provenance: new SequenceProvenance(runUuid: 'run-1', nodeId: 'node-1')
			)
		);

		self::assertMatchesRegularExpression(pattern: '/^[0-9a-f-]{36}$/', string: (string) $sequence->getUuid());
		self::assertSame(expected: 'intake', actual: $sequence->getTemplateId());
		self::assertSame(expected: 3, actual: $sequence->getTemplateVersion());
		self::assertSame(expected: self::template(), actual: $sequence->getTemplateSnapshot());
		self::assertSame(expected: 12, actual: $sequence->getSchemaId());
		self::assertSame(expected: 'intake-chain', actual: $sequence->getChainKey());
		self::assertNull(actual: $sequence->getResolvedTier());
		self::assertSame(expected: 2, actual: $sequence->getPositionCursor());
		self::assertSame(expected: 'obj-1', actual: $sequence->getAnchorObjectUuid());
		self::assertSame(expected: 5, actual: $sequence->getRegisterId());
		self::assertSame(expected: 'anna', actual: $sequence->getRequesterId());
		self::assertSame(expected: 'run-1', actual: $sequence->getRunUuid());
		self::assertSame(expected: 'node-1', actual: $sequence->getNodeId());
		self::assertSame(expected: TaskSequence::STATUS_RUNNING, actual: $sequence->getStatus());
		self::assertNotNull(actual: $sequence->getOpenedAt());
	}//end testOpenCopiesTheTemplateAnchorAndProvenance()

	/**
	 * Tier positions win over the template's, and a bare template falls back to the defaults.
	 *
	 * @return void
	 */
	public function testTierPositionsAndDefaults(): void {
		$tiered = (new TaskSequenceRows())->open(
			chain: new ResolvedChain(template: self::template(), tierPositions: [['order' => 7]]),
			anchor: new SequenceAnchor(objectUuid: 'obj-2')
		);
		self::assertSame(expected: ['positions' => [['order' => 7]]], actual: $tiered->getResolvedTier());
		self::assertSame(expected: 7, actual: $tiered->getPositionCursor());

		$bare = (new TaskSequenceRows())->open(chain: new ResolvedChain(template: []), anchor: new SequenceAnchor(objectUuid: 'obj-3'));
		self::assertSame(expected: '', actual: $bare->getTemplateId());
		self::assertSame(expected: 1, actual: $bare->getTemplateVersion());
		self::assertNull(actual: $bare->getSchemaId());
		self::assertSame(expected: 1, actual: $bare->getPositionCursor());
		self::assertNull(actual: $bare->getRunUuid());
		self::assertNull(actual: $bare->getNodeId());
	}//end testTierPositionsAndDefaults()
}//end class
