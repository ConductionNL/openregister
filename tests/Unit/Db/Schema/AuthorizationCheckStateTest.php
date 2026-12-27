<?php

/**
 * The pending flag of a schema's authorization block.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\Schema;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Schema\AuthorizationCheckState;
use PHPUnit\Framework\TestCase;

/**
 * The pending flag of a schema's authorization block.
 *
 * @covers \OCA\OpenRegister\Db\Schema\AuthorizationCheckState
 *
 * @uses \OCA\OpenRegister\Db\Schema
 * @uses \OCA\OpenRegister\Db\Schema\TopLevelAnnotationFold
 */
class AuthorizationCheckStateTest extends TestCase {
	public function testANewStateIsNotPending(): void {
		$this->assertFalse((new AuthorizationCheckState())->isPending());
	}

	public function testHoldMakesItPendingAndAcceptClearsIt(): void {
		$state = new AuthorizationCheckState();
		$state->hold();
		$this->assertTrue($state->isPending());
		$state->accept();
		$this->assertFalse($state->isPending());
	}

	public function testHydratingAnAuthorizationBlockHoldsTheSchemasState(): void {
		$schema = (new Schema())->hydrate(['title' => 'x', 'authorization' => ['read' => ['public']]]);
		$this->assertTrue($schema->getAuthorizationCheck()->isPending());
	}

	public function testHydratingWithoutAnAuthorizationBlockLeavesItSettled(): void {
		$schema = (new Schema())->hydrate(['title' => 'x']);
		$this->assertFalse($schema->getAuthorizationCheck()->isPending());
	}
}
