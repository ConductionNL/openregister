<?php

/**
 * CodeRunFailedException: a failed code step carries its message and its runner logs.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-13-flow-code-step-in-a-sidecar/specs/flow-engine/spec.md#requirement-a-code-step-runs-authored-javascript-outside-nextcloud
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\CodeRunFailedException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Tests for CodeRunFailedException.
 */
class CodeRunFailedExceptionTest extends TestCase {

	/**
	 * The message is kept and the logs come back as a list of strings.
	 *
	 * @return void
	 */
	public function testWithLogsKeepsTheMessageAndTheLogsAsAListOfStrings(): void {
		$failure = CodeRunFailedException::withLogs(message: 'The code step timed out.', logs: ['first' => 'started', 'second' => 42]);

		$this->assertInstanceOf(expected: RuntimeException::class, actual: $failure);
		$this->assertSame(expected: 'The code step timed out.', actual: $failure->getMessage());
		$this->assertSame(expected: ['started', '42'], actual: $failure->getLogs());
	}//end testWithLogsKeepsTheMessageAndTheLogsAsAListOfStrings()

	/**
	 * Without logs the failure has an empty log list.
	 *
	 * @return void
	 */
	public function testWithoutLogsTheLogListIsEmpty(): void {
		$this->assertSame(expected: [], actual: CodeRunFailedException::withLogs(message: 'No runner.')->getLogs());
		$this->assertSame(expected: [], actual: (new CodeRunFailedException(message: 'Thrown directly.'))->getLogs());
	}//end testWithoutLogsTheLogListIsEmpty()

}//end class
