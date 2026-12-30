<?php

/**
 * OrganisationService helpers: the admin group named on an entity action, and a merged row without uuid.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Service\OrganisationService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\OrganisationService::class)]
#[UsesClass(\OCA\OpenRegister\Db\Organisation::class)]
final class OrganisationServiceAuthorizationHelpersTest extends TestCase {

	/**
	 * Invoke a private method on a service built without collaborators.
	 *
	 * @param string $method The method
	 * @param mixed  $arg    The argument
	 *
	 * @return mixed
	 */
	private function call(string $method, mixed $arg): mixed {
		$service = (new \ReflectionClass(OrganisationService::class))->newInstanceWithoutConstructor();
		return (new \ReflectionMethod(OrganisationService::class, $method))->invoke($service, $arg);
	}//end call()

	/**
	 * The admin group on any entity action counts; on none, it does not.
	 *
	 * @return void
	 */
	public function testTheAdminGroupOnAnEntityActionCounts(): void {
		$this->assertTrue($this->call('hasAdminGroupInAuthorization', ['schema' => ['read' => ['users'], 'update' => ['admin']]]));
		$this->assertFalse($this->call('hasAdminGroupInAuthorization', ['schema' => ['read' => ['users']], 'object' => 'admin']));
	}//end testTheAdminGroupOnAnEntityActionCounts()

	/**
	 * A row marked merged but without a uuid of its own is kept as it is.
	 *
	 * @return void
	 */
	public function testAMergedRowWithoutUuidIsKept(): void {
		$organisation = new Organisation();
		$organisation->setMergedInto('survivor-uuid');
		$organisation->setUuid('');

		$this->assertSame($organisation, $this->call('followMerge', $organisation));
	}//end testAMergedRowWithoutUuidIsKept()
}//end class
