<?php

/**
 * JourneyStepCommit carries the step's writes, answers, submitter and reference unchanged.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Form
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Form;

use OCA\OpenRegister\Service\Form\FormSubmitter;
use OCA\OpenRegister\Service\Form\JourneyStepCommit;
use OCA\OpenRegister\Service\Form\JourneyStepInput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * JourneyStepCommit carries the step's writes, answers, submitter and reference unchanged.
 */
#[CoversClass(JourneyStepCommit::class)]
#[UsesClass(FormSubmitter::class)]
#[UsesClass(JourneyStepInput::class)]
final class JourneyStepCommitTest extends TestCase {
	public function testCarriesEveryPart(): void {
		$submitter = new FormSubmitter(scope: 'journey-1');
		$commit    = new JourneyStepCommit(
			input: new JourneyStepInput(journeyId: 'journey-1', stepId: 'step-2', answers: ['naam' => 'Jan'], reference: 'ref-9'),
			writes: [['schema' => 'zaak']],
			submitter: $submitter,
		);

		self::assertSame('journey-1', $commit->journeyId);
		self::assertSame('step-2', $commit->stepId);
		self::assertSame([['schema' => 'zaak']], $commit->writes);
		self::assertSame(['naam' => 'Jan'], $commit->answers);
		self::assertSame($submitter, $commit->submitter);
		self::assertSame('ref-9', $commit->reference);
	}

	public function testReferenceDefaultsToNull(): void {
		$commit = new JourneyStepCommit(new JourneyStepInput('j', 's', []), [], new FormSubmitter());

		self::assertNull($commit->reference);
	}
}
