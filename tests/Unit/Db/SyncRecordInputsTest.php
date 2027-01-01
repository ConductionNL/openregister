<?php

/**
 * Tests of SyncRecordInputs: its two factories build the execution and failure carriers from what they get.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Error;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Db\SyncExecution;
use OCA\OpenRegister\Db\SyncFailure;
use OCA\OpenRegister\Db\SyncRecordInputs;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\SyncRecordInputs::class)]
#[CoversClass(\OCA\OpenRegister\Db\SyncExecution::class)]
#[CoversClass(\OCA\OpenRegister\Db\SyncFailure::class)]
#[UsesClass(\OCA\OpenRegister\Db\Source::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class SyncRecordInputsTest extends TestCase {

	/**
	 * The execution factory keeps the very source and the execution id.
	 *
	 * @return void
	 */
	public function testExecutionKeepsSourceAndId(): void {
		$source    = new Source();
		$execution = SyncRecordInputs::execution($source, 'exec-7');

		$this->assertInstanceOf(SyncExecution::class, $execution);
		$this->assertSame($source, $execution->source);
		$this->assertSame('exec-7', $execution->executionId);

		$this->expectException(Error::class);
		$execution->executionId = 'exec-8';
	}

	/**
	 * The failure factory keeps the status and the message.
	 *
	 * @return void
	 */
	public function testFailureKeepsStatusAndMessage(): void {
		$failure = SyncRecordInputs::failure('error', 'Remote answered 500');

		$this->assertInstanceOf(SyncFailure::class, $failure);
		$this->assertSame('error', $failure->status);
		$this->assertSame('Remote answered 500', $failure->message);
	}
}//end class
