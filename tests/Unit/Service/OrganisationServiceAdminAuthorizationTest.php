<?php

/**
 * OrganisationService: the admin group put into and found in an organisation's
 * authorization, and a new organisation claiming the unset default.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Service\Organisation\OrganisationPlatformServices;
use OCA\OpenRegister\Service\Organisation\OrganisationUserServices;
use OCA\OpenRegister\Service\OrganisationService;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\ISession;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\OrganisationService::class)]
#[UsesClass(\OCA\OpenRegister\Db\Organisation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Organisation\OrganisationPlatformServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Organisation\OrganisationUserServices::class)]
final class OrganisationServiceAdminAuthorizationTest extends TestCase {

	/**
	 * A service built without its constructor, with the given collaborators set.
	 *
	 * @param array<string, object> $collaborators Property name => collaborator
	 *
	 * @return OrganisationService
	 */
	private function service(array $collaborators = []): OrganisationService {
		$reflection = new \ReflectionClass(OrganisationService::class);
		$service = $reflection->newInstanceWithoutConstructor();
		$reflection->getProperty('users')->setValue($service, new OrganisationUserServices(
			userSession: $this->createMock(IUserSession::class),
			session: $this->createMock(ISession::class),
			groupManager: ($collaborators['groupManager'] ?? $this->createMock(IGroupManager::class)),
			userManager: $this->createMock(IUserManager::class)
		));
		$reflection->getProperty('platform')->setValue($service, new OrganisationPlatformServices(
			config: $this->createMock(IConfig::class),
			appConfig: ($collaborators['appConfig'] ?? $this->createMock(IAppConfig::class)),
			logger: ($collaborators['logger'] ?? $this->createMock(LoggerInterface::class))
		));

		return $service;
	}//end service()

	/**
	 * Invoke a private method.
	 *
	 * @param OrganisationService $service The service
	 * @param string              $method  The method
	 * @param mixed               ...$args The arguments
	 *
	 * @return mixed
	 */
	private function call(OrganisationService $service, string $method, mixed ...$args): mixed {
		return (new \ReflectionMethod(OrganisationService::class, $method))->invoke($service, ...$args);
	}//end call()

	/**
	 * The admin group joins every CRUD list and special permission list once, in place, and nothing else.
	 *
	 * @return void
	 */
	public function testTheAdminGroupJoinsEveryListOnce(): void {
		$organisation = new Organisation();
		$organisation->setAuthorization(
			[
				'schema'   => ['create' => ['editors'], 'read' => ['admin', 'users'], 'publish' => ['x']],
				'object'   => ['read' => 'public', 'delete' => []],
				'register' => 'admin',
				'agent_use' => ['staff'],
				'llm_use'  => ['admin'],
				'other'    => ['users'],
			]
		);

		$this->call($this->service(), 'addAdminGroupToAuthorization', $organisation);

		$this->assertSame(
			[
				'schema'   => ['create' => ['editors', 'admin'], 'read' => ['admin', 'users'], 'publish' => ['x']],
				'object'   => ['read' => 'public', 'delete' => ['admin']],
				'register' => 'admin',
				'agent_use' => ['staff', 'admin'],
				'llm_use'  => ['admin'],
				'other'    => ['users'],
			],
			$organisation->getAuthorization()
		);
	}//end testTheAdminGroupJoinsEveryListOnce()

	/**
	 * The admin group in a special permission list counts; in a list that is not one, it does not.
	 *
	 * @return void
	 */
	public function testTheAdminGroupInASpecialPermissionCounts(): void {
		$service = $this->service();
		$this->assertTrue($this->call($service, 'hasAdminGroupInAuthorization', ['llm_use' => ['admin']]));
		$this->assertFalse(
			$this->call(
				$service,
				'hasAdminGroupInAuthorization',
				['llm_use' => 'admin', 'schema' => ['publish' => ['admin']], 'other' => ['admin']]
			)
		);
		$this->assertFalse($this->call($service, 'hasAdminGroupInAuthorization', []));
	}//end testTheAdminGroupInASpecialPermissionCounts()

	/**
	 * Who may make a new organisation the default while none is set.
	 *
	 * @return array<string, array{0: string, 1: string|null, 2: bool, 3: bool}>
	 */
	public static function defaultClaims(): array {
		return [
			'system, unset'        => ['', null, false, true],
			'admin, unset'         => ['', 'alice', true, true],
			'regular user, unset'  => ['', 'bob', false, false],
			'admin, already set'   => ['existing', 'alice', true, false],
			'system, already set'  => ['existing', null, false, false],
		];
	}//end defaultClaims()

	/**
	 * A new organisation becomes the default only when none is set and the system or an admin made it.
	 *
	 * @param string      $current   The current default organisation setting
	 * @param string|null $creatorId The creating user's id
	 * @param bool        $isAdmin   Whether the creator is an admin
	 * @param bool        $claims    Whether the new organisation becomes the default
	 *
	 * @return void
	 */
	#[DataProvider('defaultClaims')]
	public function testANewOrganisationClaimsAnUnsetDefault(string $current, ?string $creatorId, bool $isAdmin, bool $claims): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->with('openregister', 'defaultOrganisation', '')->willReturn($current);
		$appConfig->expects($claims ? $this->once() : $this->never())
			->method('setValueString')
			->with('openregister', 'defaultOrganisation', 'new-uuid');
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('isAdmin')->willReturn($isAdmin);

		$created = new Organisation();
		$created->setUuid('new-uuid');

		$service = $this->service(['appConfig' => $appConfig, 'groupManager' => $groupManager]);
		$this->call($service, 'claimDefaultWhenUnset', $created, $creatorId);
	}//end testANewOrganisationClaimsAnUnsetDefault()
}//end class
