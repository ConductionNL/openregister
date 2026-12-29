<?php

/**
 * The audience and the closure check travel together into the timeline service.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Timeline;

use OCA\OpenRegister\Kernel\Contracts\EntryClosureCheckInterface;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineAudience;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineEntryGuards;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * Tests for TimelineEntryGuards.
 */
final class TimelineEntryGuardsTest extends TestCase {

	public function testWithoutAClosureCheckNoObjectIsClosed(): void {
		$audience = new TimelineAudience(userSession: $this->createMock(originalClassName: IUserSession::class), groups: null);
		$guards = new TimelineEntryGuards(audience: $audience);

		$this->assertSame(expected: $audience, actual: $guards->audience);
		$this->assertNull(actual: $guards->closures);
	}

	public function testTheClosureCheckTravelsWithTheAudience(): void {
		$audience = new TimelineAudience(userSession: $this->createMock(originalClassName: IUserSession::class), groups: null);
		$closures = $this->createMock(originalClassName: EntryClosureCheckInterface::class);
		$guards = new TimelineEntryGuards(audience: $audience, closures: $closures);

		$this->assertSame(expected: $closures, actual: $guards->closures);
	}
}
