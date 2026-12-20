<?php

/**
 * The reserved `skip` timer outcome skips the subject and is not an error.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-approval-consolidation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Service\Task\TaskService;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Asserts what an enforcing timer outcome maps to.
 */
class TimerOutcomeSkipTest extends TestCase {

	/**
	 * What `$outcome` maps to.
	 *
	 * @param string $outcome The declared outcome.
	 *
	 * @return array{0: string, 1: string, 2: string} State, recorded outcome, audited action.
	 */
	private function target(string $outcome): array {
		$service = (new ReflectionClass(TaskService::class))->newInstanceWithoutConstructor();
		$method  = new \ReflectionMethod(TaskService::class, 'timerOutcomeTarget');

		return $method->invoke($service, $outcome);
	}//end target()

	/**
	 * `skip` completes the task as skipped; `error` is the failing outcome.
	 *
	 * @return void
	 */
	public function testTheSkipOutcomeSkips(): void {
		$this->assertSame([Task::STATE_COMPLETED, 'skipped', 'skip'], $this->target('skip'));

		$error = $this->target('error');
		$this->assertSame('failed', $error[1]);
		$this->assertNotSame($error, $this->target('skip'), 'skip must not be recorded as an error');
	}//end testTheSkipOutcomeSkips()
}//end class
