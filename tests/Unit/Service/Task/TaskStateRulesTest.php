<?php

/**
 * TaskStateRules answers whether an outcome rejects exactly as TaskState does.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\OpenRegister\Service\Task\TaskState;
use OCA\OpenRegister\Service\Task\TaskStateRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * TaskStateRules answers whether an outcome rejects exactly as TaskState does.
 */
#[CoversClass(TaskStateRules::class)]
#[UsesClass(TaskState::class)]
final class TaskStateRulesTest extends TestCase {
	public function testARejectingOutcomeIsRecognisedWhateverItsCase(): void {
		$rejecting = TaskState::REJECTING_OUTCOMES[0];

		self::assertTrue(TaskStateRules::isRejectingOutcome(outcome: strtoupper($rejecting)));
		self::assertTrue(TaskStateRules::isRejectingOutcome(outcome: ' ' . $rejecting . ' '));
	}

	public function testNoOutcomeOrAnApprovingOneDoesNotReject(): void {
		self::assertFalse(TaskStateRules::isRejectingOutcome(outcome: null));
		self::assertFalse(TaskStateRules::isRejectingOutcome(outcome: 'approved-and-then-some'));
	}
}
