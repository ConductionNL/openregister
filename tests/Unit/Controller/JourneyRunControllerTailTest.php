<?php

/**
 * Tail test for JourneyRunController: a step or answers of the wrong shape reach the run as absent.
 *
 * A `step` that is not a string is read as no step, and `answers` that are not
 * an object are read as no answers; the run service then judges the step.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-saved-journey-must-be-its-draft-objects-and-must-commit-a-step-all-or-none
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\JourneyRunController;
use OCA\OpenRegister\Controller\Support\JourneyRunGuard;
use OCA\OpenRegister\Controller\Support\JourneyRunServices;
use OCA\OpenRegister\Controller\Support\JourneyRunSubject;
use OCA\OpenRegister\Service\Form\FormSubmitter;
use OCA\OpenRegister\Service\Form\JourneyRunService;
use OCA\OpenRegister\Service\Form\JourneyStepInput;
use OCP\IRequest;
use OCP\IUserSession;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(JourneyRunController::class)]
#[UsesClass(FormSubmitter::class)]
#[UsesClass(JourneyStepInput::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\JourneyRunGuard::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\JourneyRunServices::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\JourneyRunSubject::class)]
final class JourneyRunControllerTailTest extends TestCase {

	public function testAStepThatIsNotAStringAndAnswersThatAreNotAnObjectReachTheRunAsAbsent(): void {
		$params = ['step' => ['about'], 'answers' => 'name=Jan'];
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default));
		$request->method('getHeader')->willReturn('');

		$runs = $this->createMock(JourneyRunService::class);
		$runs->expects($this->once())->method('answer')
			->with(new JourneyStepInput(journeyId: 'open', stepId: '', answers: [], reference: null), $this->isInstanceOf(FormSubmitter::class))
			->willReturn(['journey' => 'open', 'step' => 'about']);

		$controller = new JourneyRunController(
			request: $request,
			services: new JourneyRunServices(
				run: new JourneyRunSubject(
					runs: $runs,
					userSession: $this->createMock(IUserSession::class)
				),
				guard: new JourneyRunGuard(
					throttler: $this->createMock(IThrottler::class),
					logger: $this->createMock(LoggerInterface::class)
				)
			)
		);

		$response = $controller->answer('open');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['journey' => 'open', 'step' => 'about'], $response->getData());
	}
}
