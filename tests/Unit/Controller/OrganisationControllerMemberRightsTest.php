<?php

/**
 * OrganisationController: who may manage an organisation's members, and a grant list that is no list.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\OrganisationController;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\TenantUsageMapper;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\OrganisationUsageService;
use OCA\OpenRegister\Service\Rbac\OrganisationSpecialRightsInterface;
use OCA\OpenRegister\Service\TenantLifecycleService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\OrganisationControllerFactory;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Controller\OrganisationController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\OrganisationMappers::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\OrganisationDomain::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\OrganisationAuditing::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\OrganisationControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ControllerSession::class)]
#[UsesClass(\OCA\OpenRegister\Db\Organisation::class)]
class OrganisationControllerMemberRightsTest extends TestCase {

	private IUserSession&MockObject $session;

	private OrganisationMapper&MockObject $organisations;

	/**
	 * Fresh doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->session       = $this->createMock(IUserSession::class);
		$this->organisations = $this->createMock(OrganisationMapper::class);
	}//end setUp()

	/**
	 * The controller under test, for a caller who is no administrator.
	 *
	 * @return OrganisationController The controller.
	 */
	private function controller(): OrganisationController {
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn(false);

		return OrganisationControllerFactory::create(
			'openregister',
			$this->createMock(IRequest::class),
			$this->createMock(OrganisationService::class),
			$this->organisations,
			new NullLogger(),
			$this->createMock(TenantLifecycleService::class),
			$this->createMock(TenantUsageMapper::class),
			$this->session,
			$groups,
			$this->createMock(OrganisationUsageService::class)
		);
	}//end controller()

	/**
	 * Whether the caller may manage the members of an organisation.
	 *
	 * @return bool
	 */
	private function mayManage(): bool {
		return (new ReflectionMethod(OrganisationController::class, 'canManageOrganisationMembers'))->invoke($this->controller(), 'org-1');
	}//end mayManage()

	/**
	 * Nobody signed in manages nobody, and the organisation is not looked up.
	 *
	 * @return void
	 */
	public function testNobodySignedInManagesNoMembers(): void {
		$this->session->method('getUser')->willReturn(null);
		$this->organisations->expects($this->never())->method('findByUuid');

		$this->assertFalse($this->mayManage());
	}//end testNobodySignedInManagesNoMembers()

	/**
	 * An organisation without an owner is managed by no ordinary member.
	 *
	 * @return void
	 */
	public function testAnOwnerlessOrganisationIsManagedByNoMember(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('anna');
		$this->session->method('getUser')->willReturn($user);
		$organisation = new Organisation();
		$organisation->setOwner('');
		$this->organisations->expects($this->once())->method('findByUuid')->with('org-1')->willReturn($organisation);

		$this->assertFalse($this->mayManage());
	}//end testAnOwnerlessOrganisationIsManagedByNoMember()

	/**
	 * A grant-manage entry that is no list grants nobody.
	 *
	 * @return void
	 */
	public function testAGrantListThatIsNoListIsEmpty(): void {
		$organisation = new class {
			/**
			 * The stored authorization.
			 *
			 * @return array<string, mixed>
			 */
			public function getAuthorization(): array {
				return [OrganisationSpecialRightsInterface::GRANT_MANAGE => 'everyone'];
			}//end getAuthorization()
		};

		$this->assertSame([], (new ReflectionMethod(OrganisationController::class, 'grantManageOf'))->invoke($this->controller(), $organisation));
	}//end testAGrantListThatIsNoListIsEmpty()
}//end class
