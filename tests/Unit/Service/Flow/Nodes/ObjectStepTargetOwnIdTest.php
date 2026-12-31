<?php

/**
 * ObjectStepTarget::ownId: the item's own uuid, else its envelope id, else nothing.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\Nodes\ObjectStepTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectStepTarget::class)]
final class ObjectStepTargetOwnIdTest extends TestCase {

	/**
	 * The own uuid wins, trimmed.
	 *
	 * @return void
	 */
	public function testTheOwnUuidWins(): void {
		self::assertSame('u-1', ObjectStepTarget::ownId(['uuid' => ' u-1 ', '@self' => ['id' => 'e-1']]));
	}//end testTheOwnUuidWins()

	/**
	 * A blank own uuid falls back to the envelope id, trimmed and as text.
	 *
	 * @return void
	 */
	public function testTheEnvelopeIdIsTheFallback(): void {
		self::assertSame('e-1', ObjectStepTarget::ownId(['uuid' => '  ', '@self' => ['id' => ' e-1']]));
		self::assertSame('42', ObjectStepTarget::ownId(['@self' => ['id' => 42]]));
	}//end testTheEnvelopeIdIsTheFallback()

	/**
	 * Without an own uuid or a scalar envelope id there is no id.
	 *
	 * @return void
	 */
	public function testNoIdGivesTheEmptyString(): void {
		self::assertSame('', ObjectStepTarget::ownId([]));
		self::assertSame('', ObjectStepTarget::ownId(['@self' => 'e-1']));
		self::assertSame('', ObjectStepTarget::ownId(['@self' => ['id' => ['x']]]));
	}//end testNoIdGivesTheEmptyString()

	/**
	 * A configured target still comes first in uuidOf, and without one uuidOf reads ownId.
	 *
	 * @return void
	 */
	public function testUuidOfFallsBackToOwnId(): void {
		self::assertSame('e-1', ObjectStepTarget::uuidOf(['@self' => ['id' => 'e-1']], ''));
		self::assertSame('fixed', ObjectStepTarget::uuidOf(['uuid' => 'u-1'], 'fixed'));
	}//end testUuidOfFallsBackToOwnId()
}//end class
