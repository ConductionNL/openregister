<?php

/**
 * Unit tests for SinkAppendRun, the state AuditSink's append helpers share.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

use Error;
use OCA\OpenRegister\Service\Audit\SinkAppendRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SinkAppendRun::class)]
final class SinkAppendRunTest extends TestCase {
	public function testItKeepsThePathAndTheLine(): void {
		$run = new SinkAppendRun(path: '/var/log/audit.log', line: "entry\n");

		$this->assertSame('/var/log/audit.log', $run->path);
		$this->assertSame("entry\n", $run->line);
	}//end testItKeepsThePathAndTheLine()

	public function testANewRunHasNoError(): void {
		$this->assertNull((new SinkAppendRun(path: '/tmp/a', line: "x\n"))->error);
	}//end testANewRunHasNoError()

	public function testTheLastFailureCanBeRecorded(): void {
		$run        = new SinkAppendRun(path: '/tmp/a', line: "x\n");
		$run->error = 'disk full';

		$this->assertSame('disk full', $run->error);
	}//end testTheLastFailureCanBeRecorded()

	public function testThePathCannotChangeOnceSet(): void {
		$run = new SinkAppendRun(path: '/tmp/a', line: "x\n");

		$this->expectException(Error::class);
		$run->path = '/tmp/b';
	}//end testThePathCannotChangeOnceSet()
}//end class
