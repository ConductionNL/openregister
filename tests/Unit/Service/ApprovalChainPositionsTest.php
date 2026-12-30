<?php

/**
 * ApprovalChainPositionsTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Service
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\ApprovalChainPositions;
use PHPUnit\Framework\TestCase;

/**
 * Declared approver tiers compile to ordered positions; unusable tiers are skipped.
 */
class ApprovalChainPositionsTest extends TestCase {

	public function testUsableTiersAreNumberedInOrderAndCarryTheirThresholds(): void {
		$positions = (new ApprovalChainPositions())->compile(
			approvers: [
				['role' => 'team-lead', 'min' => 1, 'statusOnApprove' => 'ok'],
				['role' => ' finance ', 'minAmount' => 500, 'statusOnReject' => 'no', 'ignored' => 'x'],
			],
			schemaId: 7
		);

		$this->assertSame(
			[
				['order' => 1, 'role' => 'team-lead', 'min' => 1, 'statusOnApprove' => 'ok'],
				['order' => 2, 'role' => 'finance', 'minAmount' => 500, 'statusOnReject' => 'no'],
			],
			$positions
		);
	}

	public function testATierWithoutARoleOrNotAnArrayIsSkippedAndTheOrderStaysDense(): void {
		$positions = (new ApprovalChainPositions())->compile(
			approvers: ['text', ['role' => ''], ['name' => 'x'], ['role' => 'last']],
			schemaId: 1
		);

		$this->assertSame([['order' => 1, 'role' => 'last']], $positions);
	}

	public function testNoApproversGiveNoPositions(): void {
		$this->assertSame([], (new ApprovalChainPositions())->compile(approvers: [], schemaId: 1));
	}

	/**
	 * A tier with a form keeps its number first, then its role, thresholds and form.
	 *
	 * @return void
	 */
	public function testATierWithAFormIsNumberedFirstAndCarriesItsForm(): void {
		$positions = (new ApprovalChainPositions())->compile(
			approvers: ['not a tier', ['role' => 'board', 'min' => 2, 'form' => ['kind' => 'checklist']]],
			schemaId: 7
		);

		$this->assertCount(expectedCount: 1, haystack: $positions);
		$this->assertSame(expected: ['order', 'role', 'min', 'form'], actual: array_keys($positions[0]));
		$this->assertSame(expected: 1, actual: $positions[0]['order']);
		$this->assertSame(expected: 'checklist', actual: $positions[0]['form']['kind']);
	}
}
