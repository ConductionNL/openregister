<?php

/**
 * Unit tests for ArchivalDesks.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\ArchivalDesks;
use OCP\IUser;
use ReflectionProperty;

/**
 * ArchivalDesks builds every archival collaborator over one shared access object.
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
class ArchivalDesksTest extends ArchivalSupportTestCase {

	/**
	 * Every desk that checks the caller holds the very access object the desks expose.
	 *
	 * @return void
	 */
	public function testEveryDeskSharesTheOneAccessObject(): void {
		$desks = new ArchivalDesks(services: $this->services());

		foreach ([$desks->views, $desks->reviewDesk, $desks->assignments, $desks->queue, $desks->nominationDesk] as $desk) {
			$held = (new ReflectionProperty($desk, 'access'))->getValue($desk);
			$this->assertSame($desks->access, $held, get_class($desk) . ' got an access object of its own');
		}
	}//end testEveryDeskSharesTheOneAccessObject()

	/**
	 * The shared access object reads the caller from the session the services carry.
	 *
	 * @return void
	 */
	public function testTheAccessObjectReadsTheSessionsUser(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('reviewer-1');
		$this->userSession->method('getUser')->willReturn($user);

		$desks = new ArchivalDesks(services: $this->services());

		$this->assertSame('reviewer-1', $desks->access->currentUserId());
	}//end testTheAccessObjectReadsTheSessionsUser()

	/**
	 * Two desks objects never share an access object, so one request's caller cannot leak into another.
	 *
	 * @return void
	 */
	public function testEachDesksObjectBuildsItsOwnAccess(): void {
		$first  = new ArchivalDesks(services: $this->services());
		$second = new ArchivalDesks(services: $this->services());

		$this->assertNotSame($first->access, $second->access);
		$this->assertNotSame($first->creation, $second->creation);
	}//end testEachDesksObjectBuildsItsOwnAccess()
}//end class
