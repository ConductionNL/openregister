<?php

/**
 * Which tenant-lifecycle step each organisation action takes.
 *
 * Suspend and deprovision hand the organisation to their own step and answer
 * it. Activate depends on where the organisation stands: one still being
 * provisioned is provisioned with the signed-in user as its administrator
 * (`admin` without a session), any other is reactivated, and an organisation
 * without a status counts as active.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/tenant-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\OrganisationController;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\TenantUsageMapper;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\OrganisationUsageService;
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
use Psr\Log\LoggerInterface;

/**
 * Lifecycle dispatch of OrganisationController's suspend, activate and deprovision.
 */
#[CoversClass(\OCA\OpenRegister\Controller\OrganisationController::class)]
#[UsesClass(\OCA\OpenRegister\Db\Organisation::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ControllerSession::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\OrganisationAuditing::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\OrganisationControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\OrganisationDomain::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\OrganisationMappers::class)]
class OrganisationControllerLifecycleDispatchTest extends TestCase {

	/**
	 * The organisation store, mocked.
	 *
	 * @var OrganisationMapper&MockObject
	 */
	private OrganisationMapper&MockObject $organisationMapper;

	/**
	 * The lifecycle service, mocked.
	 *
	 * @var TenantLifecycleService&MockObject
	 */
	private TenantLifecycleService&MockObject $lifecycle;

	/**
	 * The session, mocked.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $userSession;

	/**
	 * The controller under test.
	 *
	 * @var OrganisationController
	 */
	private OrganisationController $controller;

	/**
	 * Build the controller over a mocked lifecycle service.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->organisationMapper = $this->createMock(OrganisationMapper::class);
		$this->lifecycle          = $this->createMock(TenantLifecycleService::class);
		$this->userSession        = $this->createMock(IUserSession::class);

		$this->controller = OrganisationControllerFactory::create(
			'openregister',
			$this->createMock(IRequest::class),
			$this->createMock(OrganisationService::class),
			$this->organisationMapper,
			$this->createMock(LoggerInterface::class),
			$this->lifecycle,
			$this->createMock(TenantUsageMapper::class),
			$this->userSession,
			$this->createMock(IGroupManager::class),
			$this->createMock(OrganisationUsageService::class)
		);
	}//end setUp()

	/**
	 * An organisation in this status, found under `org-1`.
	 *
	 * @param string|null $status The status.
	 *
	 * @return Organisation
	 */
	private function found(?string $status): Organisation {
		$organisation = new Organisation();
		$organisation->setUuid('org-1');
		$organisation->setStatus($status);
		$this->organisationMapper->method('findByUuid')->with('org-1')->willReturn($organisation);

		return $organisation;
	}//end found()

	/**
	 * The organisation after a step, in that status.
	 *
	 * @param string $status The status after the step.
	 *
	 * @return Organisation
	 */
	private static function after(string $status): Organisation {
		$organisation = new Organisation();
		$organisation->setUuid('org-1');
		$organisation->setStatus($status);

		return $organisation;
	}//end after()

	/**
	 * Suspend hands the organisation to the suspend step and answers what it returns.
	 *
	 * @return void
	 */
	public function testSuspendAnswersTheSuspendedOrganisation(): void {
		$organisation = $this->found('active');
		$suspended    = self::after('suspended');
		$this->lifecycle->expects($this->once())->method('suspend')->with($organisation)->willReturn($suspended);

		$response = $this->controller->suspend('org-1');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame($suspended, $response->getData());
	}//end testSuspendAnswersTheSuspendedOrganisation()

	/**
	 * Deprovision hands the organisation to the deprovision step and answers what it returns.
	 *
	 * @return void
	 */
	public function testDeprovisionAnswersTheDeprovisioningOrganisation(): void {
		$organisation = $this->found('suspended');
		$leaving      = self::after('deprovisioning');
		$this->lifecycle->expects($this->once())->method('deprovision')->with($organisation)->willReturn($leaving);

		$response = $this->controller->deprovision('org-1');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame($leaving, $response->getData());
	}//end testDeprovisionAnswersTheDeprovisioningOrganisation()

	/**
	 * Activating an organisation still being provisioned provisions it, with the caller as administrator.
	 *
	 * @return void
	 */
	public function testActivatingAProvisioningOrganisationProvisionsItForTheCaller(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('beheerder');
		$this->userSession->method('getUser')->willReturn($user);
		$organisation = $this->found('provisioning');
		$active       = self::after('active');
		$this->lifecycle->expects($this->once())->method('provision')->with($organisation, 'beheerder')->willReturn($active);
		$this->lifecycle->expects($this->never())->method('reactivate');

		$response = $this->controller->activate('org-1');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame($active, $response->getData());
	}//end testActivatingAProvisioningOrganisationProvisionsItForTheCaller()

	/**
	 * Without a session the provisioning administrator is `admin`.
	 *
	 * @return void
	 */
	public function testProvisioningWithoutASessionNamesAdmin(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$organisation = $this->found('provisioning');
		$this->lifecycle->expects($this->once())->method('provision')->with($organisation, 'admin')->willReturn(self::after('active'));

		$this->assertSame(200, $this->controller->activate('org-1')->getStatus());
	}//end testProvisioningWithoutASessionNamesAdmin()

	/**
	 * Activating a suspended organisation reactivates it; it is not provisioned again.
	 *
	 * @return void
	 */
	public function testActivatingASuspendedOrganisationReactivatesIt(): void {
		$organisation = $this->found('suspended');
		$active       = self::after('active');
		$this->lifecycle->expects($this->once())->method('reactivate')->with($organisation)->willReturn($active);
		$this->lifecycle->expects($this->never())->method('provision');

		$response = $this->controller->activate('org-1');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame($active, $response->getData());
	}//end testActivatingASuspendedOrganisationReactivatesIt()

	/**
	 * An organisation without a status counts as active: activating it reactivates, never provisions.
	 *
	 * @return void
	 */
	public function testAnOrganisationWithoutStatusIsReactivated(): void {
		$this->found(null);
		$this->lifecycle->expects($this->once())->method('reactivate')->willReturn(self::after('active'));
		$this->lifecycle->expects($this->never())->method('provision');

		$this->assertSame(200, $this->controller->activate('org-1')->getStatus());
	}//end testAnOrganisationWithoutStatusIsReactivated()
}//end class
