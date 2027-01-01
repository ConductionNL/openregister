<?php

/**
 * OrganisationService puts the admin group's users on an organisation, and on a new default one.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Service\Organisation\OrganisationPlatformServices;
use OCA\OpenRegister\Service\Organisation\OrganisationUserServices;
use OCA\OpenRegister\Service\OrganisationService;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\ISession;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\OrganisationService::class)]
#[UsesClass(\OCA\OpenRegister\Db\Organisation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Organisation\OrganisationPlatformServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Organisation\OrganisationUserServices::class)]
final class OrganisationServiceAdminUsersTest extends TestCase {

	/**
	 * A service whose admin group holds alice, with the given default organisation uuid.
	 *
	 * @param OrganisationMapperInterface $mapper     The organisation mapper
	 * @param string                      $defaultOrg The stored default organisation uuid
	 *
	 * @return OrganisationService
	 */
	private function service(OrganisationMapperInterface $mapper, string $defaultOrg=''): OrganisationService {
		$alice = $this->createMock(IUser::class);
		$alice->method('getUID')->willReturn('alice');
		$group = $this->createMock(IGroup::class);
		$group->method('getUsers')->willReturn([$alice]);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('get')->with('admin')->willReturn($group);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn($defaultOrg);

		return new OrganisationService(
			organisationMapper: $mapper,
			users: new OrganisationUserServices(
				userSession: $this->createMock(IUserSession::class),
				session: $this->createMock(ISession::class),
				groupManager: $groups,
				userManager: $this->createMock(IUserManager::class)
			),
			platform: new OrganisationPlatformServices(
				config: $this->createMock(IConfig::class),
				appConfig: $appConfig,
				logger: $this->createMock(LoggerInterface::class)
			)
		);
	}//end service()

	/**
	 * The admin users are added to the organisation.
	 *
	 * @return void
	 */
	public function testAdminUsersAreAdded(): void {
		$organisation = new Organisation();
		$organisation->setUuid('org-1');

		$result = (new \ReflectionMethod(OrganisationService::class, 'addAdminUsersToOrganisation'))
			->invoke($this->service($this->createMock(OrganisationMapperInterface::class), 'org-1'), $organisation);

		$this->assertTrue($result->hasUser('alice'));
	}//end testAdminUsersAreAdded()

	/**
	 * A new default organisation gets the admin users and is stored.
	 *
	 * @return void
	 */
	public function testANewDefaultOrganisationGetsTheAdmins(): void {
		$mapper = $this->createMock(OrganisationMapperInterface::class);
		$mapper->expects($this->once())->method('update')
			->with($this->callback(static fn (Organisation $org): bool => $org->hasUser('alice')))
			->willReturnArgument(0);

		$organisation = new Organisation();
		$organisation->setUuid('org-default');

		$result = (new \ReflectionMethod(OrganisationService::class, 'grantAdminsOnNewDefaultOrganisation'))
			->invoke($this->service($mapper), $organisation);

		$this->assertTrue($result->hasUser('alice'));
	}//end testANewDefaultOrganisationGetsTheAdmins()
}//end class
