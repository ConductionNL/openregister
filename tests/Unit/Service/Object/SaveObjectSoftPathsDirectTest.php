<?php

/**
 * SaveObject's optional steps and guards that must not turn a failure into a wider write.
 *
 * `@self.geo` is client-writable descriptive data (an array or an explicit null, nothing else);
 * an administrator check that cannot be answered answers "not an administrator"; a service the
 * container cannot give is skipped, and an archive action date that cannot be recalculated
 * leaves the prepared object as it is; the shared master data guard refuses nothing when the
 * caller has no resolvable organisation, and asks about the register and the schema otherwise.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\RecordRetentionStampsInterface;
use OCA\OpenRegister\Service\Object\CacheHandlerInterface;
use OCA\OpenRegister\Service\Object\SaveObject;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectUpdateRun;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectWriteTarget;
use OCA\OpenRegister\Service\Object\SaveObject\SaveObjectRuntime;
use OCA\OpenRegister\Service\Object\SaveObject\SaveObjectTenancy;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use OCA\OpenRegister\Service\RecordUpdate;
use OCA\OpenRegister\Service\SharedMasterDataService;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Object\SaveObject::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectWriteTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SaveObjectRuntime::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SaveObjectTenancy::class)]
#[UsesClass(\OCA\OpenRegister\Service\RecordUpdate::class)]
#[UsesClass(\OCA\OpenRegister\Service\DeclaredRow::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectUpdateRun::class)]
final class SaveObjectSoftPathsDirectTest extends TestCase {

	/**
	 * Debug lines logged.
	 *
	 * @var array<int, string>
	 */
	private array $debug = [];

	/**
	 * A SaveObject with only the given collaborators set.
	 *
	 * @param ContainerInterface|null $container The runtime container.
	 * @param IUserSession|null $session The user session.
	 * @param OrganisationServiceInterface|null $organisations The organisation service.
	 * @param IGroupManager|null $groups The group manager.
	 *
	 * @return SaveObject The service.
	 */
	private function saver(
		?ContainerInterface $container = null,
		?IUserSession $session = null,
		?OrganisationServiceInterface $organisations = null,
		?IGroupManager $groups = null,
	): SaveObject {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('debug')->willReturnCallback(
			function (string $message): void {
				$this->debug[] = $message;
			}
		);

		$values = [
			'logger' => $logger,
			'runtime' => new SaveObjectRuntime(cacheHandler: $this->createMock(CacheHandlerInterface::class), container: $container),
			'userSession' => ($session ?? $this->createMock(IUserSession::class)),
			'tenancy' => new SaveObjectTenancy(
				organisationService: ($organisations ?? $this->createMock(OrganisationServiceInterface::class)),
				groupManager: $groups
			),
		];

		$saver = (new ReflectionClass(SaveObject::class))->newInstanceWithoutConstructor();
		\Closure::bind(
			function (array $values): void {
				foreach ($values as $name => $value) {
					$this->$name = $value;
				}
			},
			$saver,
			SaveObject::class
		)($values);

		return $saver;
	}//end saver()

	/**
	 * Call a private method.
	 *
	 * @param SaveObject|null $saver The service, or null for a static method.
	 * @param string $method The method.
	 * @param mixed ...$args Its arguments, by name.
	 *
	 * @return mixed What it returns.
	 */
	private function call(?SaveObject $saver, string $method, mixed ...$args): mixed {
		return (new ReflectionMethod(SaveObject::class, $method))->invoke($saver, ...$args);
	}//end call()

	/**
	 * A container that gives one service, or throws.
	 *
	 * @param string $id The id it answers.
	 * @param mixed $answer The service, or a Throwable.
	 *
	 * @return ContainerInterface The container.
	 */
	private function container(string $id, mixed $answer): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $asked) use ($id, $answer): mixed {
				if ($answer instanceof \Throwable) {
					throw $answer;
				}

				return ($asked === $id) ? $answer : null;
			}
		);

		return $container;
	}//end container()

	// ------------------------------------------------------------------ geo

	/**
	 * `@self.geo` takes an array or an explicit null; any other value and its absence leave it.
	 *
	 * @return void
	 */
	public function testSelfGeoTakesAnArrayOrNull(): void {
		$object = new ObjectEntity();

		$this->call(null, 'applySelfGeo', objectEntity: $object, selfData: ['geo' => ['type' => 'Point', 'coordinates' => [5.1, 52.1]]]);
		$this->assertSame(['type' => 'Point', 'coordinates' => [5.1, 52.1]], $object->getGeo());

		$this->call(null, 'applySelfGeo', objectEntity: $object, selfData: ['geo' => 'POINT(5 52)']);
		$this->assertSame(['type' => 'Point', 'coordinates' => [5.1, 52.1]], $object->getGeo());

		$this->call(null, 'applySelfGeo', objectEntity: $object, selfData: []);
		$this->assertSame(['type' => 'Point', 'coordinates' => [5.1, 52.1]], $object->getGeo());

		$this->call(null, 'applySelfGeo', objectEntity: $object, selfData: ['geo' => null]);
		$this->assertEmpty($object->getGeo());
	}//end testSelfGeoTakesAnArrayOrNull()

	// ---------------------------------------------------------------- admin

	/**
	 * The caller is an administrator only when the group manager says so.
	 *
	 * @return void
	 */
	public function testCallerIsAdmin(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('anja');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$admins = $this->createMock(IGroupManager::class);
		$admins->method('isAdmin')->with('anja')->willReturn(true);
		$this->assertTrue($this->call($this->saver(session: $session, groups: $admins), 'callerIsAdmin'));

		$this->assertFalse($this->call($this->saver(session: $session), 'callerIsAdmin'));
		$this->assertFalse($this->call($this->saver(groups: $admins), 'callerIsAdmin'));
	}//end testCallerIsAdmin()

	/**
	 * A group manager that cannot answer makes nobody an administrator.
	 *
	 * @return void
	 */
	public function testAnUnanswerableAdminCheckIsNotAdmin(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('anja');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willThrowException(new RuntimeException('ldap down'));

		$this->assertFalse($this->call($this->saver(session: $session, groups: $groups), 'callerIsAdmin'));
	}//end testAnUnanswerableAdminCheckIsNotAdmin()

	// ---------------------------------------------------- archive action date

	/**
	 * A prepared update is handed to the retention service for its archive action date.
	 *
	 * @return void
	 */
	public function testTheArchiveActionDateIsRecalculated(): void {
		$prepared = new ObjectEntity();
		$recalculated = new ObjectEntity();
		$run = new ObjectUpdateRun();
		$run->schema = new Schema();
		$run->oldObject = new ObjectEntity();
		$run->oldObject->setObject(['status' => 'open']);
		$retention = $this->createMock(RecordRetentionStampsInterface::class);
		$retention->expects($this->once())->method('recalculateActionDate')
			->with($this->callback(static fn (RecordUpdate $u): bool => $u->object === $prepared && $u->schema === $run->schema && $u->previousData['status'] === 'open'))
			->willReturn($recalculated);

		$saver = $this->saver(container: $this->container(RecordRetentionStampsInterface::class, $retention));

		$this->assertSame($recalculated, $this->call($saver, 'recalculateArchiveDate', run: $run, preparedObject: $prepared));
	}//end testTheArchiveActionDateIsRecalculated()

	/**
	 * Without a retention service, or when it fails, the prepared object is kept as it is.
	 *
	 * @return void
	 */
	public function testAnArchiveActionDateThatCannotBeRecalculatedKeepsTheObject(): void {
		$prepared = new ObjectEntity();
		$run = new ObjectUpdateRun();
		$run->schema = new Schema();
		$run->oldObject = new ObjectEntity();

		$unavailable = $this->saver(container: $this->container(RecordRetentionStampsInterface::class, new RuntimeException('not registered')));
		$this->assertSame($prepared, $this->call($unavailable, 'recalculateArchiveDate', run: $run, preparedObject: $prepared));
		$this->assertSame(['[SaveObject] RetentionService not available: not registered'], $this->debug);

		$this->debug = [];
		$foreign = $this->saver(container: $this->container(RecordRetentionStampsInterface::class, new \stdClass()));
		$this->assertSame($prepared, $this->call($foreign, 'recalculateArchiveDate', run: $run, preparedObject: $prepared));
		$this->assertSame([], $this->debug);

		$retention = $this->createMock(RecordRetentionStampsInterface::class);
		$retention->method('recalculateActionDate')->willThrowException(new RuntimeException('bad selectielijst'));
		$failing = $this->saver(container: $this->container(RecordRetentionStampsInterface::class, $retention));
		$this->assertSame($prepared, $this->call($failing, 'recalculateArchiveDate', run: $run, preparedObject: $prepared));
		$this->assertSame(['[SaveObject] Skipping archive action date recalculation: bad selectielijst'], $this->debug);

		$this->assertSame($prepared, $this->call($this->saver(), 'recalculateArchiveDate', run: $run, preparedObject: $prepared));
	}//end testAnArchiveActionDateThatCannotBeRecalculatedKeepsTheObject()

	// ----------------------------------------------------- shared master data

	/**
	 * Without a resolvable or any active organisation the shared master data guard asks nothing.
	 *
	 * @return void
	 */
	public function testTheSharedMasterDataGuardNeedsAnActiveOrganisation(): void {
		$shared = $this->createMock(SharedMasterDataService::class);
		$shared->expects($this->never())->method('assertWritable');
		$container = $this->container(SharedMasterDataService::class, $shared);
		$target = new ObjectWriteTarget(registerId: 3, schemaId: 8, uuid: 'u-1');

		$failing = $this->createMock(OrganisationServiceInterface::class);
		$failing->method('getUserActiveOrganisations')->willThrowException(new RuntimeException('no session'));
		$this->call($this->saver(container: $container, organisations: $failing), 'refuseSharedMasterDataWrite', target: $target);

		$none = $this->createMock(OrganisationServiceInterface::class);
		$none->method('getUserActiveOrganisations')->willReturn([]);
		$this->call($this->saver(container: $container, organisations: $none), 'refuseSharedMasterDataWrite', target: $target);
	}//end testTheSharedMasterDataGuardNeedsAnActiveOrganisation()

	/**
	 * With an active organisation the guard asks about the register and then the schema.
	 *
	 * @return void
	 */
	public function testTheSharedMasterDataGuardAsksAboutRegisterAndSchema(): void {
		$asked = [];
		$shared = $this->createMock(SharedMasterDataService::class);
		$shared->expects($this->exactly(2))->method('assertWritable')->willReturnCallback(
			function ($row, array $orgs) use (&$asked): void {
				$asked[] = [$row->table, $row->id, $orgs];
			}
		);
		$organisations = $this->createMock(OrganisationServiceInterface::class);
		$organisations->method('getUserActiveOrganisations')->willReturn(['org-1']);

		$this->call(
			$this->saver(container: $this->container(SharedMasterDataService::class, $shared), organisations: $organisations),
			'refuseSharedMasterDataWrite',
			target: new ObjectWriteTarget(registerId: 3, schemaId: 8, uuid: 'u-1')
		);

		$this->assertSame(
			[[SharedMasterDataService::REGISTERS, 3, ['org-1']], [SharedMasterDataService::SCHEMAS, 8, ['org-1']]],
			$asked
		);
	}//end testTheSharedMasterDataGuardAsksAboutRegisterAndSchema()
}//end class
