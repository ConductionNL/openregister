<?php

/**
 * Unit tests for CasePlanRead and the pass state built from it.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Case
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Case;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Case\CaseCascadeRun;
use OCA\OpenRegister\Service\Case\CasePassState;
use OCA\OpenRegister\Service\Case\CasePlanRead;
use OCA\OpenRegister\Service\Case\CasePlanTree;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Case\CasePlanRead
 * @covers \OCA\OpenRegister\Service\Case\CasePassState
 */
class CasePlanReadTest extends TestCase {

	public function testItCarriesTheSameTreeAndTheAnchorsData(): void {
		$tree = new CasePlanTree(items: []);

		$read = new CasePlanRead(tree: $tree, object: ['status' => 'open']);

		$this->assertSame($tree, $read->tree);
		$this->assertSame(['status' => 'open'], $read->object);
	}

	public function testAPassStateTakesThePlanAndDataFromTheReadAndTheEventFromTheRun(): void {
		$tree = new CasePlanTree(items: []);
		$run  = new CaseCascadeRun('obj-1', 'besluit.genomen', ['besluit' => 'toegekend'], 'alice');

		$state = new CasePassState(read: new CasePlanRead(tree: $tree, object: ['status' => 'dicht']), run: $run);

		$this->assertSame($tree, $state->tree);
		$this->assertSame(['status' => 'dicht'], $state->object);
		$this->assertSame($run->event, $state->event);
		$this->assertSame($run->payload, $state->payload);
		$this->assertSame($run->actor, $state->actor);
	}
}
