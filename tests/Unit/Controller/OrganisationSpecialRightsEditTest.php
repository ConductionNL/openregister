<?php

/**
 * Who may change an organisation's special rights.
 *
 * Decision 239: every special right, not only `grant_manage`, is changed by an
 * administrator or the organisation's owner; a member edits the rest of the
 * organisation (REQ-OSR-005). `PUT /api/organisations/{uuid}` is an ordinary
 * Controller, so the 403 asserted here is the status the caller gets
 * (OCSMiddleware only rewrites an OCSController's status).
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\OrganisationController;
use OCA\OpenRegister\Tests\Unit\Controller\Support\OrganisationControllerFactory;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\TenantUsageMapper;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\OrganisationUsageService;
use OCA\OpenRegister\Service\Rbac\GrantChangeAuditor;
use OCA\OpenRegister\Service\TenantLifecycleService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\OCSController;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * @spec openspec/specs/organisation-special-rights/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Controller\OrganisationController::class)]
#[UsesClass(\OCA\OpenRegister\Db\Organisation::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ControllerSession::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\OrganisationAuditing::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\OrganisationControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\OrganisationDomain::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\OrganisationEdit::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\OrganisationMappers::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\SpecialRightChange::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Organisation\OrganisationJson::class)]
class OrganisationSpecialRightsEditTest extends TestCase {

	private IRequest&MockObject $request;

	private OrganisationService&MockObject $organisationService;

	private OrganisationMapper&MockObject $organisationMapper;

	private Organisation $organisation;

	private OrganisationController $controller;

	/**
	 * The stored block every test starts from, with the retired `object_publish`
	 * and `dashboard_view` still in it, as an organisation saved before
	 * decisions 247 and 248 has.
	 *
	 * @var array<string, mixed>
	 */
	private const STORED = [
		'object' => ['create' => [], 'read' => ['staff'], 'update' => [], 'delete' => []],
		'object_publish' => ['*'],
		'agent_use' => ['admin', '*'],
		'dashboard_view' => ['*'],
		'llm_use' => ['ai-users'],
		'grant_manage' => [],
	];

	protected function setUp(): void {
		parent::setUp();

		$this->request = $this->createMock(IRequest::class);
		$this->organisationService = $this->createMock(OrganisationService::class);
		$this->organisationService->method('hasAccessToOrganisation')->willReturn(true);
		$this->organisationMapper = $this->createMock(OrganisationMapper::class);

		$this->organisation = new Organisation();
		$this->organisation->setUuid('org-1');
		$this->organisation->setName('Gemeente');
		$this->organisation->setOwner('owner');
		$this->organisation->setAuthorization(self::STORED);
		$this->organisationMapper->method('findByUuid')->willReturn($this->organisation);
		$this->organisationMapper->method('save')->willReturnArgument(0);
		$this->organisationMapper->method('update')->willReturnArgument(0);

		$this->controller = OrganisationControllerFactory::create(
			'openregister',
			$this->request,
			$this->organisationService,
			$this->organisationMapper,
			new NullLogger(),
			$this->createMock(TenantLifecycleService::class),
			$this->createMock(TenantUsageMapper::class),
			$this->createMock(IUserSession::class),
			$this->createMock(IGroupManager::class),
			$this->createMock(OrganisationUsageService::class),
			$this->createMock(GrantChangeAuditor::class)
		);
	}//end setUp()

	/**
	 * The stored block with one key replaced.
	 *
	 * @param string $key The key.
	 * @param mixed $value The new value.
	 *
	 * @return array<string, mixed> The block.
	 */
	private static function storedWith(string $key, mixed $value): array {
		$block = self::STORED;
		$block[$key] = $value;

		return $block;
	}//end storedWith()

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function changes(): array {
		$withoutLlm = self::STORED;
		unset($withoutLlm['llm_use']);

		return [
			'narrowing agent_use' => [self::storedWith('agent_use', ['admin']), 'agent_use'],
			'opening llm_use to everyone' => [self::storedWith('llm_use', ['ai-users', '*']), 'llm_use'],
			'leaving llm_use out, which reopens it' => [$withoutLlm, 'llm_use'],
			'giving grant_manage' => [self::storedWith('grant_manage', ['my-team']), 'grant_manage'],
		];
	}//end changes()

	/**
	 *
	 * @param array<string, mixed> $authorization The block a member sends.
	 * @param string $right The right it changes.
	 */
	#[DataProvider('changes')]
	public function testAMemberIsRefusedWith403(array $authorization, string $right): void {
		$this->organisationService->method('isOrganisationAdmin')->willReturn(false);
		$this->request->method('getParams')->willReturn(['authorization' => $authorization]);
		$this->organisationMapper->expects($this->never())->method('save');
		$this->organisationMapper->expects($this->never())->method('update');

		$response = $this->controller->update('org-1');

		$this->assertSame(403, $response->getStatus(), $right);
		$this->assertSame(self::STORED, $this->organisation->getAuthorization());
	}//end testAMemberIsRefusedWith403()

	/**
	 * The refusal names the special right the member tried to change.
	 */
	public function testTheRefusalNamesTheKeyItWouldChange(): void {
		$this->organisationService->method('isOrganisationAdmin')->willReturn(false);
		$this->request->method('getParams')->willReturn(['authorization' => self::storedWith('llm_use', ['staff'])]);

		$response = $this->controller->update('org-1');

		$this->assertSame(403, $response->getStatus());
		$this->assertStringContainsString('llm_use', $response->getData()['error']);
		$this->assertStringNotContainsString('agent_use', $response->getData()['error']);
	}//end testTheRefusalNamesTheKeyItWouldChange()

	/**
	 * A member who sends a new name and the special rights unchanged renames the organisation.
	 */
	public function testAMemberRenamesTheOrganisationWhileTheSpecialRightsStayLocked(): void {
		$this->organisationService->method('isOrganisationAdmin')->willReturn(false);
		$this->request->method('getParams')->willReturn(['name' => 'Gemeente Utrecht', 'authorization' => self::STORED]);

		$response = $this->controller->update('org-1');

		$this->assertNotSame(403, $response->getStatus());
		$this->assertSame('Gemeente Utrecht', $this->organisation->getName());
		$this->assertSame(self::STORED, $this->organisation->getAuthorization());
	}//end testAMemberRenamesTheOrganisationWhileTheSpecialRightsStayLocked()

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function administratorOnlyChanges(): array {
		return [
			'a quota' => [['storageQuota' => 5000], 'storageQuota'],
			'the nested quota block' => [['quota' => ['objects' => 10]], 'objectQuota'],
			'deactivating it' => [['active' => false], 'active'],
			'its groups' => [['groups' => ['other-team']], 'groups'],
			'another parent' => [['parent' => 'org-9'], 'parent'],
			'a rule of the authorization block' => [['authorization' => self::storedWith('read', ['everyone'])], 'authorization'],
			'an unset quota set to 0, which PHP counts equal to null' => [['storageQuota' => 0], 'storageQuota'],
			'a group in a rule replaced by true, which PHP counts equal to the name' => [
				['authorization' => array_replace(self::STORED, ['object' => ['create' => [], 'read' => [true], 'update' => [], 'delete' => []]])],
				'authorization',
			],
		];
	}//end administratorOnlyChanges()

	/**
	 * A member may not change the quotas, active state, groups, parent or authorization rules.
	 *
	 * @param array<string, mixed> $request The request a member sends.
	 * @param string $field The field named in the refusal.
	 */
	#[DataProvider('administratorOnlyChanges')]
	public function testAMemberIsRefusedTheAdministratorOnlyFields(array $request, string $field): void {
		$this->organisationService->method('isOrganisationAdmin')->willReturn(false);
		$this->request->method('getParams')->willReturn($request);
		$this->organisationMapper->expects($this->never())->method('update');

		$response = $this->controller->update('org-1');

		$this->assertSame(403, $response->getStatus());
		$this->assertStringContainsString($field, $response->getData()['error']);
	}//end testAMemberIsRefusedTheAdministratorOnlyFields()

	/**
	 * An edit form that sends the stored quotas, active state and groups back unchanged is no change of them.
	 */
	public function testAMemberMaySendTheAdministratorFieldsBackUnchanged(): void {
		$this->organisationService->method('isOrganisationAdmin')->willReturn(false);
		$this->request->method('getParams')->willReturn(
			[
				'name' => 'Gemeente Utrecht',
				'active' => $this->organisation->isActive(),
				'groups' => $this->organisation->getGroups(),
				'authorization' => self::STORED,
			]
		);

		$this->assertNotSame(403, $this->controller->update('org-1')->getStatus());
	}//end testAMemberMaySendTheAdministratorFieldsBackUnchanged()

	/**
	 * A rename without any authorization block, and a block whose holders only changed order, are no change of a special right.
	 */
	public function testAMemberMayRenameWithoutAnAuthorizationBlockAndReorderHolders(): void {
		$this->organisationService->method('isOrganisationAdmin')->willReturn(false);
		$this->request->method('getParams')->willReturn(['name' => 'Gemeente Utrecht']);
		$this->assertNotSame(403, $this->controller->update('org-1')->getStatus());

		$reordered = new Organisation();
		$reordered->setUuid('org-2');
		$reordered->setName('Provincie');
		$reordered->setAuthorization(self::storedWith('agent_use', ['*', 'admin']));
		$mapper = $this->createMock(OrganisationMapper::class);
		$mapper->method('findByUuid')->willReturn($reordered);
		$mapper->method('save')->willReturnArgument(0);
		$mapper->method('update')->willReturnArgument(0);
		$controller = OrganisationControllerFactory::create(
			'openregister',
			$this->request,
			$this->organisationService,
			$mapper,
			new NullLogger(),
			$this->createMock(TenantLifecycleService::class),
			$this->createMock(TenantUsageMapper::class),
			$this->createMock(IUserSession::class),
			$this->createMock(IGroupManager::class),
			$this->createMock(OrganisationUsageService::class),
			$this->createMock(GrantChangeAuditor::class)
		);
		$this->assertNotSame(403, $controller->update('org-2')->getStatus());
	}//end testAMemberMayRenameWithoutAnAuthorizationBlockAndReorderHolders()

	/**
	 *
	 * @param array<string, mixed> $authorization The block the owner or an administrator sends.
	 */
	#[DataProvider('changes')]
	public function testTheOwnerOrAnAdministratorChangesIt(array $authorization, string $right): void {
		$this->organisationService->method('isOrganisationAdmin')->with('org-1')->willReturn(true);
		$this->request->method('getParams')->willReturn(['authorization' => $authorization]);

		$response = $this->controller->update('org-1');

		$this->assertNotSame(403, $response->getStatus());
		$this->assertSame($authorization, $this->organisation->getAuthorization());
	}//end testTheOwnerOrAnAdministratorChangesIt()

	public function testTheEndpointIsAPlainControllerSoThe403ReachesTheCaller(): void {
		$this->assertTrue(is_subclass_of(OrganisationController::class, Controller::class));
		$this->assertFalse(is_subclass_of(OrganisationController::class, OCSController::class));
	}//end testTheEndpointIsAPlainControllerSoThe403ReachesTheCaller()
}//end class
