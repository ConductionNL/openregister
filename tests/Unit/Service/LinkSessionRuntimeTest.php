<?php

/**
 * The user session and logger that link services share.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use Error;
use OCA\OpenRegister\Service\LinkSessionRuntime;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * LinkSessionRuntime hands out exactly the session and logger it was built with.
 */
#[CoversClass(LinkSessionRuntime::class)]
final class LinkSessionRuntimeTest extends TestCase {

	/**
	 * The session and logger are the very instances given to the constructor.
	 *
	 * @return void
	 */
	public function testItCarriesTheSessionAndTheLogger(): void {
		$session = $this->createMock(originalClassName: IUserSession::class);
		$logger  = $this->createMock(originalClassName: LoggerInterface::class);

		$runtime = new LinkSessionRuntime(userSession: $session, logger: $logger);

		$this->assertSame(expected: $session, actual: $runtime->userSession);
		$this->assertSame(expected: $logger, actual: $runtime->logger);
	}//end testItCarriesTheSessionAndTheLogger()

	/**
	 * The session and logger cannot be swapped once the runtime is made.
	 *
	 * @return void
	 */
	public function testTheSessionCannotBeReplaced(): void {
		$runtime = new LinkSessionRuntime(
			userSession: $this->createMock(originalClassName: IUserSession::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);

		$this->expectException(exception: Error::class);
		$runtime->userSession = $this->createMock(originalClassName: IUserSession::class);
	}//end testTheSessionCannotBeReplaced()
}//end class
