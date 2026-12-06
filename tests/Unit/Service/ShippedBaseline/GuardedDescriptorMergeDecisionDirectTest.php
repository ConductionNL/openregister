<?php

/**
 * Direct tests of GuardedDescriptorMerge::decidedVia and noteReplaced.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ShippedBaseline
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/reimport-real-register-configuration/specs/register-descriptor-admin/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ShippedBaseline;

use OCA\OpenRegister\Service\ShippedBaseline\DescriptorParts;
use OCA\OpenRegister\Service\ShippedBaseline\DivergenceComparator;
use OCA\OpenRegister\Service\ShippedBaseline\GuardedDescriptorMerge;
use OCA\OpenRegister\Service\ShippedBaseline\ShippedAuthorizationDecision;
use PHPUnit\Framework\TestCase;

/**
 * The merge reports the decision in effect and notes replaced blocks on it.
 */
class GuardedDescriptorMergeDecisionDirectTest extends TestCase {

	/**
	 * A merge over the given decision.
	 *
	 * @param ShippedAuthorizationDecision|null $decision The decision, or none.
	 *
	 * @return GuardedDescriptorMerge The merge.
	 */
	private function merge(?ShippedAuthorizationDecision $decision): GuardedDescriptorMerge {
		$parts = new DescriptorParts();
		return new GuardedDescriptorMerge(parts: $parts, comparator: new DivergenceComparator(parts: $parts), decision: $decision);
	}//end merge()

	/**
	 * Without a decision object there is nobody who decided.
	 *
	 * @return void
	 */
	public function testWithoutADecisionNothingDecided(): void {
		$merge = $this->merge(decision: null);

		$this->assertNull($merge->decidedVia());

		// Noting a replacement without a decision is a quiet no-op.
		$merge->noteReplaced(slug: 'case', roots: ['authorization']);
		$this->assertNull($merge->decidedVia());
	}//end testWithoutADecisionNothingDecided()

	/**
	 * A decision object outside its run decides nothing.
	 *
	 * @return void
	 */
	public function testADecisionOutsideItsRunDecidesNothing(): void {
		$this->assertNull($this->merge(decision: new ShippedAuthorizationDecision())->decidedVia());
	}//end testADecisionOutsideItsRunDecidesNothing()

	/**
	 * Inside the run the merge names what decided, and forgets it after.
	 *
	 * @return void
	 */
	public function testInsideTheRunTheMergeNamesWhatDecided(): void {
		$decision = new ShippedAuthorizationDecision();
		$merge    = $this->merge(decision: $decision);

		$seen = $decision->run(via: 'import', operation: static fn (): ?string => $merge->decidedVia());

		$this->assertSame('import', $seen);
		$this->assertNull($merge->decidedVia(), 'The decision ends with its run.');
	}//end testInsideTheRunTheMergeNamesWhatDecided()

	/**
	 * A replaced block is recorded on the decision, per root, with its schema.
	 *
	 * @return void
	 */
	public function testNoteReplacedRecordsOnTheDecision(): void {
		$decision = new ShippedAuthorizationDecision();
		$merge    = $this->merge(decision: $decision);

		$decision->run(
			via: 'import',
			operation: static function () use ($merge): void {
				$merge->noteReplaced(slug: 'case', roots: ['authorization', 'properties.note.authorization']);
			}
		);

		$this->assertSame(
			[
				['schema' => 'case', 'path' => 'authorization'],
				['schema' => 'case', 'path' => 'properties.note.authorization'],
			],
			$decision->replaced()
		);
	}//end testNoteReplacedRecordsOnTheDecision()
}//end class
