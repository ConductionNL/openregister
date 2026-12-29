<?php

/**
 * The Kernel's system user id is the value OpenRegister has always written as `_owner`.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts;

use OCA\OpenRegister\Kernel\Contracts\SystemUserId;
use OCA\OpenRegister\Service\OrganisationService;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Pins the system user id and its alias on OrganisationService.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
class SystemUserIdTest extends TestCase {

	/**
	 * The identifier keeps the value stored rows already carry, and the old name follows it.
	 *
	 * @return void
	 */
	public function testTheSystemUserIdIsTheStoredValueAndTheOldNameFollowsIt(): void {
		self::assertSame('__system__', SystemUserId::DEFAULT_ID);
		self::assertSame(SystemUserId::DEFAULT_ID, OrganisationService::SYSTEM_USER_ID_DEFAULT);
	}//end testTheSystemUserIdIsTheStoredValueAndTheOldNameFollowsIt()

	/**
	 * The class only carries the constant: nobody can build one.
	 *
	 * @return void
	 */
	public function testTheClassCannotBeBuilt(): void {
		self::assertFalse((new ReflectionClass(SystemUserId::class))->isInstantiable());
	}//end testTheClassCannotBeBuilt()
}//end class
