<?php

/**
 * Unit tests for the TaskGuards bundle and how TaskService reads it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\OpenRegister\Service\Task\TaskAuthorizationService;
use OCA\OpenRegister\Service\Task\TaskDecisionGuards;
use OCA\OpenRegister\Service\Task\TaskIntakeGuards;
use OCA\OpenRegister\Service\Task\TaskGuards;
use OCA\OpenRegister\Service\Task\TaskLifecycleServices;
use OCA\OpenRegister\Service\Task\TaskMandateGuard;
use OCA\OpenRegister\Service\Task\TaskSequenceDecisionGuard;
use OCA\OpenRegister\Service\Task\TaskService;
use OCA\OpenRegister\Service\Task\TaskSubjectAccessGuard;
use OCA\OpenRegister\Service\Task\TaskSubstitution;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * The bundle carries each guard unchanged, and TaskService keeps them as before.
 */
final class TaskGuardsTest extends TestCase
{
	/**
	 * An empty bundle means every guard is absent.
	 *
	 * @return void
	 */
	public function testEmptyBundleHoldsNoGuard(): void
	{
		$guards = new TaskGuards();

		$this->assertNull($guards->sequenceGuard);
		$this->assertNull($guards->subjects);
		$this->assertNull($guards->mandates);
		$this->assertNull($guards->substitution);
	}//end testEmptyBundleHoldsNoGuard()

	/**
	 * TaskService takes each guard from the bundle, and none without one.
	 *
	 * @return void
	 */
	public function testServiceKeepsTheBundledGuards(): void
	{
		$sequence     = $this->createMock(TaskSequenceDecisionGuard::class);
		$subjects     = $this->createMock(TaskSubjectAccessGuard::class);
		$mandates     = $this->createMock(TaskMandateGuard::class);
		$substitution = $this->createMock(TaskSubstitution::class);

		$authorization = $this->createMock(TaskAuthorizationService::class);
		$services      = (new \ReflectionClass(TaskLifecycleServices::class))->newInstanceWithoutConstructor();

		$with = new TaskService(
			authorization: $authorization,
			services: $services,
			guards: new TaskGuards(decisions: new TaskDecisionGuards(sequenceGuard: $sequence, mandates: $mandates), intake: new TaskIntakeGuards(subjects: $subjects, substitution: $substitution))
		);
		$without = new TaskService(authorization: $authorization, services: $services);

		$expected = ['sequenceGuard' => $sequence, 'subjects' => $subjects, 'mandates' => $mandates, 'substitution' => $substitution];
		foreach ($expected as $name => $guard) {
			$property = new ReflectionProperty(TaskService::class, $name);
			$this->assertSame($guard, $property->getValue($with), $name);
			$this->assertNull($property->getValue($without), $name);
		}
	}//end testServiceKeepsTheBundledGuards()

	/**
	 * Each half of the bundle fills only its own two guards.
	 *
	 * @return void
	 */
	public function testEachHalfFillsOnlyItsOwnGuards(): void
	{
		$sequence     = $this->createMock(TaskSequenceDecisionGuard::class);
		$mandates     = $this->createMock(TaskMandateGuard::class);
		$subjects     = $this->createMock(TaskSubjectAccessGuard::class);
		$substitution = $this->createMock(TaskSubstitution::class);

		$decided = new TaskGuards(decisions: new TaskDecisionGuards(sequenceGuard: $sequence, mandates: $mandates));
		$this->assertSame([$sequence, $mandates], [$decided->sequenceGuard, $decided->mandates]);
		$this->assertSame([null, null], [$decided->subjects, $decided->substitution]);

		$intake = new TaskGuards(intake: new TaskIntakeGuards(subjects: $subjects, substitution: $substitution));
		$this->assertSame([$subjects, $substitution], [$intake->subjects, $intake->substitution]);
		$this->assertSame([null, null], [$intake->sequenceGuard, $intake->mandates]);
	}//end testEachHalfFillsOnlyItsOwnGuards()
}//end class
