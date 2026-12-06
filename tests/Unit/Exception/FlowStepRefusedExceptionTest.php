<?php

/**
 * Unit tests for a flow step's refusal with details.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/action-refusal-carries-details/specs/object-actions/spec.md#requirement-a-steps-refusal-can-carry-details-to-the-actions-answer
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Exception;

use OCA\OpenRegister\Exception\FlowStepRefusedException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class FlowStepRefusedExceptionTest extends TestCase {

	/**
	 * The refusal keeps its sentence, its details and a 422 code.
	 *
	 * @return void
	 */
	public function testItCarriesItsMessageAndDetails(): void {
		$refusal = new FlowStepRefusedException('Not yet.', ['blockers' => [['code' => 'x']]]);

		$this->assertSame('Not yet.', $refusal->getMessage());
		$this->assertSame(['blockers' => [['code' => 'x']]], $refusal->getDetails());
		$this->assertSame(422, $refusal->getCode());
	}

	/**
	 * The details are found on the error itself or down its previous chain, and are empty otherwise.
	 *
	 * @return void
	 */
	public function testDetailsOfWalksThePreviousChain(): void {
		$refusal = new FlowStepRefusedException('Not yet.', ['reason' => 'licence']);

		$this->assertSame(['reason' => 'licence'], FlowStepRefusedException::detailsOf($refusal));
		$this->assertSame(['reason' => 'licence'], FlowStepRefusedException::detailsOf(new RuntimeException('outer', 0, new RuntimeException('mid', 0, $refusal))));
		$this->assertSame([], FlowStepRefusedException::detailsOf(new RuntimeException('plain')));
		$this->assertSame([], FlowStepRefusedException::detailsOf(new FlowStepRefusedException('No details.')));
	}
}
