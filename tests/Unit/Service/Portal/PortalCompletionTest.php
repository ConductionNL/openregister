<?php

/**
 * Unit tests for PortalCompletion.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Portal
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Portal;

use OCA\OpenRegister\Service\Portal\PortalCompletion;
use OCA\OpenRegister\Service\Portal\PortalTaskServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * What a portal user hands in when completing a task, and the outcome it resolves to.
 */
#[CoversClass(PortalCompletion::class)]
final class PortalCompletionTest extends TestCase {
	public function testAnEmptyCompletionDefaultsToTheSubmittedOutcome(): void {
		$completion = new PortalCompletion();

		$this->assertSame(PortalTaskServiceInterface::DEFAULT_OUTCOME, $completion->outcome());
		$this->assertSame([], $completion->answers);
		$this->assertNull($completion->comment);
		$this->assertSame([], $completion->files);
	}

	public function testAGivenOutcomeIsReturned(): void {
		$this->assertSame('approved', (new PortalCompletion(outcome: 'approved'))->outcome());
	}

	public function testOutcomeIsTrimmed(): void {
		$this->assertSame('rejected', (new PortalCompletion(outcome: "  rejected \n"))->outcome());
	}

	public function testABlankOutcomeFallsBackToTheDefault(): void {
		$this->assertSame(PortalTaskServiceInterface::DEFAULT_OUTCOME, (new PortalCompletion(outcome: "   \t"))->outcome());
		$this->assertSame(PortalTaskServiceInterface::DEFAULT_OUTCOME, (new PortalCompletion(outcome: ''))->outcome());
	}

	public function testAnswersCommentAndFilesAreKept(): void {
		$completion = new PortalCompletion(answers: ['q1' => 'yes'], comment: 'done', files: ['a.pdf']);

		$this->assertSame(['q1' => 'yes'], $completion->answers);
		$this->assertSame('done', $completion->comment);
		$this->assertSame(['a.pdf'], $completion->files);
	}
}
