<?php

declare(strict_types=1);

/**
 * Two authorization-rbac scenarios that had no asserting test.
 *
 * - "Role-holder succeeds": a member who holds the schema-write role for the
 *   organisation updates a schema there. The decision is the real one (entity
 *   RBAC enforced, the organisation's authorization config read, the user's
 *   groups matched); only the next step after the guard is stubbed, so the test
 *   proves the update gets past RBAC rather than that the guard was called.
 *   The counterpart (same organisation, no role) is refused before that step,
 *   so a guard that allows everyone cannot pass this file.
 * - "Internal bypass is explicit, not global": every `$_rbac` switch on the
 *   register and schema mappers defaults to enforcing, and the mutations take
 *   no switch at all, so skipping RBAC is always something a call site writes.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://OpenRegister.app
 *
 * @spec openspec/specs/authorization-rbac/spec.md
 */

namespace OCA\OpenRegister\Tests\Unit\Db;

use Exception;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperServices;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\SchemaMapper\SchemaMapperServices;
use OCA\OpenRegister\Db\Tenancy\TenancyServices;
use OCA\OpenRegister\Service\Schemas\PropertyValidatorHandler;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionMethod;

/**
 * Role-holder updates and the default RBAC posture of the register and schema mappers.
 */
class AuthorizationRbacScenariosTest extends TestCase {
	/** @var OrganisationMapper&MockObject */
	private OrganisationMapper $organisationMapper;

	/** @var IUserSession&MockObject */
	private IUserSession $userSession;

	/** @var IGroupManager&MockObject */
	private IGroupManager $groupManager;

	protected function setUp(): void {
		parent::setUp();
		$this->organisationMapper = $this->createMock(OrganisationMapper::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
	}

	/**
	 * A schema mapper signed in as a non-admin member of an organisation whose
	 * config gives schema updates and deletes to the `editors` group, with entity RBAC enforced.
	 *
	 * The organisation scope check that follows the RBAC guard is stubbed: it is
	 * the marker that the update got past RBAC.
	 *
	 * @param array<int, string> $groups the signed-in user's groups
	 *
	 * @return SchemaMapper&MockObject the mapper under test
	 */
	private function schemaMapperAsMemberIn(array $groups): SchemaMapper&MockObject {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->method('isAdmin')->willReturn(false);
		$this->groupManager->method('getUserGroupIds')->willReturn($groups);

		$this->organisationMapper->method('isEntityRbacEnforcementEnabled')->willReturn(true);
		$this->organisationMapper->method('getActiveOrganisationWithFallback')->willReturn('org-uuid-1');
		$organisation = new Organisation();
		$organisation->setUuid('org-uuid-1');
		$organisation->setUsers(['alice']);
		$organisation->setAuthorization(['schema' => ['update' => ['editors'], 'delete' => ['editors']]]);
		$this->organisationMapper->method('findByUuid')->willReturn($organisation);

		return $this->getMockBuilder(SchemaMapper::class)
			->onlyMethods(['verifyOrganisationAccess'])
			->setConstructorArgs(
				[
					$this->createMock(IDBConnection::class),
					new TenancyServices($this->organisationMapper, $this->userSession, $this->groupManager),
					$this->createMock(IAppConfig::class),
					new SchemaMapperServices(
						$this->createMock(IEventDispatcher::class),
						$this->createMock(PropertyValidatorHandler::class),
						$this->createMock(LoggerInterface::class)
					),
				]
			)
			->getMock();
	}

	/**
	 * A schema in the organisation, as an update would receive it.
	 *
	 * @return Schema the schema
	 */
	private function schemaInTheOrganisation(): Schema {
		$schema = new Schema();
		$schema->setId(7);
		$schema->setOrganisation('org-uuid-1');
		return $schema;
	}

	/**
	 * Scenario "Role-holder succeeds": the editor's update passes the RBAC guard.
	 *
	 * @return void
	 */
	public function testAMemberHoldingTheSchemaWriteRoleUpdatesASchemaInTheirOrganisation(): void {
		$mapper = $this->schemaMapperAsMemberIn(['users', 'editors']);
		$mapper->expects($this->once())
			->method('verifyOrganisationAccess')
			->willThrowException(new Exception('reached-past-rbac-guard'));

		$this->expectExceptionMessage('reached-past-rbac-guard');
		$mapper->update($this->schemaInTheOrganisation());
	}

	/**
	 * The counterpart: the same member without the role is refused with 403
	 * before anything after the guard runs.
	 *
	 * @return void
	 */
	public function testTheSameMemberWithoutTheRoleIsRefusedBeforeTheUpdateProceeds(): void {
		$mapper = $this->schemaMapperAsMemberIn(['users']);
		$mapper->expects($this->never())->method('verifyOrganisationAccess');

		$this->expectExceptionCode(403);
		$this->expectExceptionMessage('Access denied: You do not have permission to update schema entities.');
		$mapper->update($this->schemaInTheOrganisation());
	}

	/**
	 * Scenario "Org member without write role is denied": a member of the
	 * organisation who lacks the register-write role is refused with 403 on
	 * create, update and delete, and the database is never touched.
	 *
	 * Membership alone is what the organisation scope check admits, so this
	 * guards the RBAC check that must stand in front of it.
	 *
	 * @param string $action The mapper method and RBAC action.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/authorization-rbac/spec.md#scenario-org-member-without-write-role-is-denied
	 */
	#[DataProvider('registerWrites')]
	public function testAMemberWithoutTheRegisterWriteRoleIsRefusedAndNothingIsWritten(string $action): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->method('isAdmin')->willReturn(false);
		$this->groupManager->method('getUserGroupIds')->willReturn(['users']);
		$this->organisationMapper->method('isEntityRbacEnforcementEnabled')->willReturn(true);
		$this->organisationMapper->method('getActiveOrganisationWithFallback')->willReturn('org-uuid-1');
		$organisation = new Organisation();
		$organisation->setUuid('org-uuid-1');
		$organisation->setUsers(['alice']);
		$organisation->setAuthorization(['register' => ['create' => ['editors'], 'update' => ['editors'], 'delete' => ['editors']]]);
		$this->organisationMapper->method('findByUuid')->willReturn($organisation);

		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->never())->method('getQueryBuilder');
		$mapper = new RegisterMapper(
			$db,
			new TenancyServices($this->organisationMapper, $this->userSession, $this->groupManager),
			$this->createMock(IAppConfig::class),
			new RegisterMapperServices(
				$this->createMock(SchemaMapper::class),
				$this->createMock(ContainerInterface::class),
				$this->createMock(IEventDispatcher::class),
				$this->createMock(LoggerInterface::class)
			)
		);
		$register = new Register();
		$register->setOrganisation('org-uuid-1');
		if ($action !== 'create') {
			$register->setId(3);
		}

		$this->expectExceptionCode(403);
		$this->expectExceptionMessage("Access denied: You do not have permission to {$action} register entities.");
		match ($action) {
			'create' => $mapper->insert($register),
			'update' => $mapper->update($register),
			'delete' => $mapper->delete($register),
		};
	}

	/**
	 * The three register writes the scenario names.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function registerWrites(): array {
		return [
			'create' => ['create'],
			'update' => ['update'],
			'delete' => ['delete'],
		];
	}

	/**
	 * Scenario "Internal bypass is explicit, not global": every public method of
	 * the register and schema mappers that has an `$_rbac` switch enforces RBAC
	 * unless the caller passes `false` itself.
	 *
	 * @return void
	 */
	public function testEveryRbacSwitchOnTheMappersDefaultsToEnforcing(): void {
		$switches = 0;
		foreach ([RegisterMapper::class, SchemaMapper::class] as $class) {
			$reflection = new ReflectionClass($class);
			foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
				if ($method->getDeclaringClass()->getName() !== $class) {
					continue;
				}

				foreach ($method->getParameters() as $parameter) {
					if ($parameter->getName() !== '_rbac') {
						continue;
					}

					$switches++;
					$this->assertTrue(
						$parameter->isDefaultValueAvailable(),
						$class.'::'.$method->getName().'() makes every caller choose an RBAC posture; the default must be to enforce'
					);
					$this->assertTrue(
						$parameter->getDefaultValue(),
						$class.'::'.$method->getName().'() skips RBAC unless asked to enforce it; skipping must be explicit'
					);
				}
			}
		}

		// find, findAll and findMultiple on both mappers at least.
		$this->assertGreaterThanOrEqual(6, $switches, 'the mappers lost their $_rbac switches; this test no longer covers them');
	}

	/**
	 * The mutations take no RBAC switch: a call site cannot turn the write guard
	 * off by argument, so the guard holds for every caller of insert/update/delete.
	 *
	 * @return void
	 */
	public function testTheMutationsOfferNoRbacSwitch(): void {
		foreach ([RegisterMapper::class, SchemaMapper::class] as $class) {
			foreach (['insert', 'update', 'delete'] as $name) {
				$method = new ReflectionMethod($class, $name);
				$this->assertSame($class, $method->getDeclaringClass()->getName(), $class.'::'.$name.'() must be the mapper\'s own guarded override');
				foreach ($method->getParameters() as $parameter) {
					$this->assertStringNotContainsStringIgnoringCase(
						'rbac',
						$parameter->getName(),
						$class.'::'.$name.'() takes $'.$parameter->getName().'; a write must not be able to skip RBAC by argument'
					);
				}
			}
		}
	}

	/**
	 * SchemaMapper::delete()'s `$force` skips the referenced-objects check only:
	 * a forced delete still meets the RBAC guard first.
	 *
	 * @return void
	 */
	public function testAForcedSchemaDeleteStillMeetsTheRbacGuard(): void {
		$mapper = $this->schemaMapperAsMemberIn(['users']);
		$mapper->expects($this->never())->method('verifyOrganisationAccess');

		$this->expectExceptionCode(403);
		$this->expectExceptionMessage('Access denied: You do not have permission to delete schema entities.');
		$mapper->delete($this->schemaInTheOrganisation(), force: true);
	}
}
