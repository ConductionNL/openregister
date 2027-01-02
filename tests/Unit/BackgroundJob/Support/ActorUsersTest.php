<?php

/**
 * Unit tests for ActorUsers and how ActorForwardingServices exposes it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\BackgroundJob\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob\Support;

use OCA\OpenRegister\BackgroundJob\Support\ActorForwardingServices;
use OCA\OpenRegister\BackgroundJob\Support\ActorUsers;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The bundle keeps the session and the manager apart, and the forwarding services expose each under its old name.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class ActorUsersTest extends TestCase {
	public function testTheForwardingServicesExposeTheSessionAndManagerTheyWereGiven(): void {
		$session  = $this->createMock(IUserSession::class);
		$manager  = $this->createMock(IUserManager::class);
		$services = new ActorForwardingServices(
			users: new ActorUsers(session: $session, manager: $manager),
			organisation: $this->createMock(OrganisationServiceInterface::class),
			logger: $this->createMock(LoggerInterface::class),
		);

		$this->assertSame($session, $services->userSession);
		$this->assertSame($manager, $services->userManager);
		$this->assertNull($services->entryStore);
	}
}
