<?php

/**
 * Unit tests: who may see, change and re-share a flow, and who sets its credential identity.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\Flow\FlowSelection;
use OCA\OpenRegister\Db\Flow\FlowViewer;
use OCA\OpenRegister\Db\FlowMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Db\FlowRunMapper;
use OCA\OpenRegister\Db\FlowRunStepMapper;
use OCA\OpenRegister\Db\FlowStateMapper;
use OCA\OpenRegister\Exception\FlowEditRefused;
use OCA\OpenRegister\Exception\FlowRunRefused;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\Flow\FlowAccess;
use OCA\OpenRegister\Service\Flow\FlowDefinitionStore;
use OCA\OpenRegister\Service\Flow\FlowDeletionSweep;
use OCA\OpenRegister\Service\Flow\FlowLookupSource;
use OCA\OpenRegister\Service\Flow\FlowObjectReader;
use OCA\OpenRegister\Service\Flow\FlowRunAdvancer;
use OCA\OpenRegister\Service\Flow\FlowRunAuthorization;
use OCA\OpenRegister\Service\Flow\FlowRunDispatch;
use OCA\OpenRegister\Service\Flow\FlowRunQueueOptions;
use OCA\OpenRegister\Service\Flow\FlowRunService;
use OCA\OpenRegister\Service\Flow\FlowService;
use OCA\OpenRegister\Service\Flow\FlowServicePlatform;
use OCA\OpenRegister\Service\Flow\FlowTriggerIndex;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * FlowService under flow sharing (shared-credentials-and-flows, groups 6 and 7).
 *
 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
 */
final class FlowServiceSharingTest extends TestCase {

	/**
	 * The stored flow: anja's, in org-a, shared to read with bram and to run with carla.
	 *
	 * @var Flow
	 */
	private Flow $flow;

	/**
	 * The mapper double.
	 *
	 * @var FlowMapper&MockObject
	 */
	private FlowMapper $mapper;

	/**
	 * Build the stored flow and the mapper.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->flow = new Flow();
		$this->flow->setUuid('flow-1');
		$this->flow->setOwner('anja');
		$this->flow->setOrganisation('org-a');
		$this->flow->setLifecycleStatus('draft');
		$this->flow->applyShares([
			['type' => 'user', 'id' => 'bram', 'permission' => 'read'],
			['type' => 'user', 'id' => 'carla', 'permission' => 'run'],
		]);

		$this->mapper = $this->createMock(FlowMapper::class);
		$this->mapper->method('findByUuid')->willReturn($this->flow);
		$this->mapper->method('update')->willReturnArgument(0);
	}//end setUp()

	/**
	 * The service for one signed-in caller.
	 *
	 * @param string $uid          The caller.
	 * @param bool   $isAdmin      Whether they administer the instance.
	 * @param string $organisation The caller's active organisation.
	 * @param FlowRunService|null   $runs   The run service, a mock when null.
	 * @param FlowLookupSource|null $source The store switch, table only when null.
	 *
	 * @return FlowService
	 */
	private function service(
		string $uid,
		bool $isAdmin = false,
		string $organisation = 'org-a',
		?FlowRunService $runs = null,
		?FlowLookupSource $source = null
	): FlowService {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$access = $this->createMock(FlowAccess::class);
		$access->method('currentUser')->willReturn($user);
		$access->method('callerIsAdmin')->willReturn($isAdmin);
		$access->method('may')->willReturn(true);
		$access->method('groupIdsOf')->willReturn([]);

		return new FlowService(
			new FlowDefinitionStore($this->mapper, $this->createMock(FlowTriggerIndex::class), $source),
			new FlowRunDispatch(($runs ?? $this->createMock(FlowRunService::class)), $this->createMock(FlowRunAdvancer::class), new FlowRunAuthorization(access: $access)),
			new FlowDeletionSweep($this->createMock(FlowRunMapper::class), $this->createMock(FlowRunStepMapper::class), $this->createMock(FlowStateMapper::class)),
			new FlowServicePlatform($session, $this->createMock(LoggerInterface::class), $this->organisation($organisation))
		);
	}//end service()

	/**
	 * A container whose organisation service names the given organisation as active.
	 *
	 * @param string $uuid The active organisation.
	 *
	 * @return ContainerInterface
	 */
	private function organisation(string $uuid = 'org-a'): ContainerInterface {
		$organisations = new class ($uuid) {

			/**
			 * Remember the active organisation.
			 *
			 * @param string $uuid The active organisation.
			 */
			public function __construct(private readonly string $uuid) {
			}

			/**
			 * The active organisation.
			 *
			 * @return object
			 */
			public function getActiveOrganisation(): object {
				return new class ($this->uuid) {

					/**
					 * Remember the uuid.
					 *
					 * @param string $uuid The uuid.
					 */
					public function __construct(private readonly string $uuid) {
					}

					/**
					 * The uuid.
					 *
					 * @return string
					 */
					public function getUuid(): string {
						return $this->uuid;
					}
				};
			}
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($organisations);

		return $container;
	}//end organisation()

	/**
	 * Owner and recipients find it; a stranger gets "no such flow"; an administrator sees it.
	 *
	 * @return void
	 */
	public function testWhoFindsTheFlow(): void {
		foreach (['anja', 'bram', 'carla'] as $uid) {
			$this->assertSame('flow-1', $this->service(uid: $uid)->find('flow-1')->getUuid(), $uid);
		}

		$this->assertSame('flow-1', $this->service(uid: 'beheerder', isAdmin: true)->find('flow-1')->getUuid());

		$this->expectException(DoesNotExistException::class);
		$this->service(uid: 'dirk')->find('flow-1');
	}//end testWhoFindsTheFlow()

	/**
	 * A share does not cross a tenant boundary: a recipient named in the share
	 * list whose active organisation is another one neither finds nor runs it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md#scenario-a-share-cannot-cross-a-tenant-boundary
	 */
	public function testAShareCannotCrossATenantBoundary(): void {
		// Control: the same recipient inside the flow's organisation finds it.
		$this->assertSame('flow-1', $this->service(uid: 'carla')->find('flow-1')->getUuid());

		try {
			$this->service(uid: 'carla', organisation: 'org-b')->find('flow-1');
			$this->fail('A recipient in another organisation found the flow.');
		} catch (DoesNotExistException) {
			// Not visible.
		}

		$this->expectException(DoesNotExistException::class);
		$this->service(uid: 'carla', organisation: 'org-b')->run('flow-1');
	}//end testAShareCannotCrossATenantBoundary()

	/**
	 * The list query carries the caller's viewer, and none for an administrator.
	 *
	 * @return void
	 */
	public function testTheListCarriesTheViewer(): void {
		$selections = [];
		$this->mapper->method('findAllFlows')->willReturnCallback(
			function (FlowSelection $selection) use (&$selections): array {
				$selections[] = $selection;
				return [];
			}
		);

		$this->service(uid: 'bram')->findAll();
		$this->service(uid: 'beheerder', isAdmin: true)->findAll();
		$this->service(uid: 'bram')->sharedWithCaller(query: new ListQuery(limit: 10, offset: 0));

		$this->assertEquals(new FlowViewer(uid: 'bram', groupIds: [], seesUnowned: true), $selections[0]->viewer);
		$this->assertFalse($selections[0]->sharedOnly);
		$this->assertNull($selections[1]->viewer, 'an administrator sees every flow');
		$this->assertTrue($selections[2]->sharedOnly);
		$this->assertSame('org-a', $selections[2]->organisation, 'a share never crosses a tenant');
	}//end testTheListCarriesTheViewer()

	/**
	 * 🔴 A recipient, read or run, can neither save nor delete nor re-share the flow (6.3).
	 *
	 * @return void
	 */
	public function testARecipientCannotEditDeleteOrReshare(): void {
		foreach (['bram', 'carla'] as $uid) {
			foreach (
				[
					'save' => fn (FlowService $s) => $s->save(data: ['name' => 'Taken over'], uuid: 'flow-1'),
					'delete' => fn (FlowService $s) => $s->delete(uuid: 'flow-1'),
					'shares' => fn (FlowService $s) => $s->updateShares(uuid: 'flow-1', entries: [['type' => 'user', 'id' => $uid, 'permission' => 'run']]),
				] as $what => $call
			) {
				try {
					$call($this->service(uid: $uid));
					$this->fail($uid . ' could ' . $what);
				} catch (FlowEditRefused $e) {
					$this->assertStringContainsString('owner', $e->getMessage());
				}
			}
		}

		$this->assertSame('read', $this->flow->getSharedWith()[0]['permission'], 'nothing was written');
	}//end testARecipientCannotEditDeleteOrReshare()

	/**
	 * A read share does not run the flow and queues nothing; a run share queues a run recorded as the recipient's.
	 *
	 * @return void
	 */
	public function testOnlyARunShareTriggersTheFlow(): void {
		$runs = $this->createMock(FlowRunService::class);
		$runs->expects($this->once())->method('queueRun')->willReturnCallback(
			function (string $flowId, FlowRunQueueOptions $options): FlowRun {
				$this->assertSame('flow-1', $flowId);
				$this->assertSame('carla', $options->user, 'the run records the triggering recipient');
				$run = new FlowRun();
				$run->setUuid('run-1');
				$run->setTriggeredBy($options->user);
				return $run;
			}
		);

		try {
			$this->service(uid: 'bram', runs: $runs)->run('flow-1');
			$this->fail('a read share ran the flow');
		} catch (FlowRunRefused) {
			// Refused before anything is queued.
		}

		$this->assertSame('carla', $this->service(uid: 'carla', runs: $runs)->run('flow-1')->getTriggeredBy());
	}//end testOnlyARunShareTriggersTheFlow()

	/**
	 * The owner replaces the list; revoking is a PUT without that principal (6.4, 6.5).
	 *
	 * @return void
	 */
	public function testTheOwnerGrantsAndRevokes(): void {
		$stored = $this->service(uid: 'anja')->updateShares(uuid: 'flow-1', entries: [['type' => 'user', 'id' => 'carla', 'permission' => 'run']]);

		$this->assertSame([['type' => 'user', 'id' => 'carla', 'permission' => 'run']], $stored->getSharedWith());
		$this->assertSame(',carla,', $stored->getSharedUsers());

		$this->expectException(DoesNotExistException::class);
		$this->service(uid: 'bram')->find('flow-1');
	}//end testTheOwnerGrantsAndRevokes()

	/**
	 * A malformed list is refused before anything is written.
	 *
	 * @return void
	 */
	public function testAMalformedShareListIsRefused(): void {
		$this->mapper->expects($this->never())->method('update');

		$this->expectException(InvalidArgumentException::class);
		$this->service(uid: 'anja')->updateShares(uuid: 'flow-1', entries: [['type' => 'user', 'id' => '']]);
	}//end testAMalformedShareListIsRefused()

	/**
	 * 🔴 Only the owner sets credentialIdentity: not a recipient, not even an administrator (7.2).
	 *
	 * @return void
	 */
	public function testOnlyTheOwnerSetsTheCredentialIdentity(): void {
		try {
			$this->service(uid: 'beheerder', isAdmin: true)->save(data: ['credentialIdentity' => 'owner'], uuid: 'flow-1');
			$this->fail('an administrator lent the owner\'s credential');
		} catch (FlowEditRefused $e) {
			$this->assertSame('runner', $this->flow->effectiveCredentialIdentity());
		}

		$this->assertSame('runner', $this->service(uid: 'beheerder', isAdmin: true)->save(data: ['name' => 'Renamed', 'credentialIdentity' => 'runner'], uuid: 'flow-1')->effectiveCredentialIdentity(), 'sending the current value is not a change');
	}//end testOnlyTheOwnerSetsTheCredentialIdentity()

	/**
	 * An unknown credentialIdentity value is refused.
	 *
	 * @return void
	 */
	public function testAnUnknownCredentialIdentityIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->service(uid: 'anja')->save(data: ['credentialIdentity' => 'admin'], uuid: 'flow-1');
	}//end testAnUnknownCredentialIdentityIsRefused()
	/**
	 * A store switch that reads the `flow` objects through this object store.
	 *
	 * @param ObjectOperationsInterface $objects The object store.
	 *
	 * @return FlowLookupSource
	 */
	private function objectSource(ObjectOperationsInterface $objects): FlowLookupSource {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueBool')->willReturn(true);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn(new FlowObjectReader(objects: $objects));

		return new FlowLookupSource($this->mapper, $config, $container);
	}//end objectSource()

	/**
	 * Read from the objects, the owner opens the flow and the table is not asked.
	 *
	 * @return void
	 */
	public function testTheOwnerOpensAFlowReadFromItsObject(): void {
		$object = new ObjectEntity();
		$object->setUuid('flow-9');
		$object->setOwner('anja');
		$object->setOrganisation('org-a');
		$object->setObject(['name' => 'From the object']);
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects(self::once())->method('find')->with('flow-9', self::anything(), true, true)->willReturn($object);
		$this->mapper->expects(self::never())->method('findByUuid');

		$flow = $this->service(uid: 'anja', source: $this->objectSource($objects))->find('flow-9');

		$this->assertSame('From the object', $flow->getName());
	}//end testTheOwnerOpensAFlowReadFromItsObject()

	/**
	 * Read from the objects, a share edit is written to the flow's table row, not to the row-less flow built from the object.
	 *
	 * @return void
	 */
	public function testAShareEditWithTheObjectSourceWritesTheTableRow(): void {
		$this->flow->setId(5);
		$object = new ObjectEntity();
		$object->setUuid('flow-1');
		$object->setOwner('anja');
		$object->setOrganisation('org-a');
		$object->setObject(['name' => 'From the object']);
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturn($object);
		$mapper = $this->createMock(FlowMapper::class);
		$mapper->method('findByUuid')->willReturn($this->flow);
		$mapper->expects(self::once())->method('update')->with(self::callback(static fn (Flow $flow): bool => $flow->getId() === 5))->willReturnArgument(0);
		$this->mapper = $mapper;
		$source = $this->objectSource($objects);

		$stored = $this->service(uid: 'anja', source: $source)->updateShares(uuid: 'flow-1', entries: [['type' => 'user', 'id' => 'carla', 'permission' => 'run']]);

		$this->assertSame(5, $stored->getId());
		$this->assertSame(',carla,', $stored->getSharedUsers());
	}//end testAShareEditWithTheObjectSourceWritesTheTableRow()

	/**
	 * Read from the objects, a flow object of another organisation answers "no such flow".
	 *
	 * @return void
	 */
	public function testAFlowObjectOfAnotherOrganisationDoesNotExist(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willThrowException(new \RuntimeException('Object not found in your organisation'));

		$this->expectException(DoesNotExistException::class);
		$this->service(uid: 'dirk', organisation: 'org-b', source: $this->objectSource($objects))->find('flow-1');
	}//end testAFlowObjectOfAnotherOrganisationDoesNotExist()
	/**
	 * Read from the objects, the list holds what the object store lets the caller read and the viewer sees.
	 *
	 * @return void
	 */
	public function testTheListReadsTheObjectsTheCallerSees(): void {
		$mine = new ObjectEntity();
		$mine->setUuid('flow-mine');
		$mine->setOwner('anja');
		$mine->setOrganisation('org-a');
		$mine->setObject(['name' => 'Mine']);
		$unshared = new ObjectEntity();
		$unshared->setUuid('flow-unshared');
		$unshared->setOwner('erik');
		$unshared->setOrganisation('org-a');
		$unshared->setObject(['name' => 'Not shared with anja']);
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects(self::once())
			->method('searchObjects')
			->with(self::callback(static fn (array $query): bool => $query['_limit'] === 20 && $query['_offset'] === 0), true, true)
			->willReturn([$mine, $unshared]);
		$this->mapper->expects(self::never())->method('findAllFlows');

		$flows = $this->service(uid: 'anja', source: $this->objectSource($objects))->listFlows(new ListQuery(limit: 20));

		$this->assertSame(['flow-mine'], array_map(static fn (Flow $flow): ?string => $flow->getUuid(), $flows));
	}//end testTheListReadsTheObjectsTheCallerSees()
	/**
	 * Read from the objects, the total counts the rows the list shows.
	 *
	 * @return void
	 */
	public function testTheTotalCountsTheListedObjects(): void {
		$mine = new ObjectEntity();
		$mine->setUuid('flow-mine');
		$mine->setOwner('anja');
		$mine->setOrganisation('org-a');
		$unshared = new ObjectEntity();
		$unshared->setUuid('flow-unshared');
		$unshared->setOwner('erik');
		$unshared->setOrganisation('org-a');
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects(self::once())
			->method('searchObjects')
			->with(self::callback(static fn (array $query): bool => $query['_limit'] === 1000 && $query['app'] === 'zaken'), true, true)
			->willReturn([$mine, $unshared]);
		$this->mapper->expects(self::never())->method('countFlows');

		$this->assertSame(1, $this->service(uid: 'anja', source: $this->objectSource($objects))->count('zaken'));
	}//end testTheTotalCountsTheListedObjects()
}//end class
