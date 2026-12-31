<?php

/**
 * ToolLogOptionsTest: a tool call logs at info with the default message unless told otherwise.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Mcp\Tool
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp\Tool;

use OCA\OpenRegister\Mcp\Tool\ToolCallTrail;
use OCA\OpenRegister\Mcp\Tool\ToolLogOptions;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Mcp\Tool\ToolLogOptions::class)]
#[CoversClass(\OCA\OpenRegister\Mcp\Tool\ToolCallTrail::class)]
class ToolLogOptionsTest extends TestCase {

	/**
	 * Without arguments a call logs at info with an empty message.
	 *
	 * @return void
	 */
	public function testDefaultsAreInfoAndEmptyMessage(): void {
		$options = new ToolLogOptions();

		$this->assertSame('info', $options->level);
		$this->assertSame('', $options->message);
	}//end testDefaultsAreInfoAndEmptyMessage()

	/**
	 * A given level and message are kept as they are.
	 *
	 * @return void
	 */
	public function testGivenLevelAndMessageAreKept(): void {
		$options = new ToolLogOptions(level: 'error', message: 'Function failed');

		$this->assertSame('error', $options->level);
		$this->assertSame('Function failed', $options->message);
	}//end testGivenLevelAndMessageAreKept()

	/**
	 * The trail hands out the very session and logger it was built with.
	 *
	 * @return void
	 */
	public function testTheTrailKeepsItsCollaborators(): void {
		$session = $this->createMock(IUserSession::class);
		$logger  = $this->createMock(LoggerInterface::class);
		$trail   = new ToolCallTrail(userSession: $session, logger: $logger);

		$this->assertSame($session, $trail->userSession);
		$this->assertSame($logger, $trail->logger);
	}//end testTheTrailKeepsItsCollaborators()
}//end class
