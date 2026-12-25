<?php

/**
 * FlowService edges no other test entered.
 *
 * Without an active organisation a caller counts and is shared no flows; an
 * administrator's shared list is read as their own viewer, with their groups
 * when those can be read and without them when they cannot; a published flow
 * refuses a definition change while a rename still saves, whether or not the
 * webhook secrets service can be had; the owner may lend their credentials.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\Flow\FlowSelection;
use OCA\OpenRegister\Db\Flow\FlowViewer;
use OCA\OpenRegister\Db\FlowMapper;
use OCA\OpenRegister\Db\FlowRunMapper;
use OCA\OpenRegister\Db\FlowRunStepMapper;
use OCA\OpenRegister\Db\FlowStateMapper;
use OCA\OpenRegister\Exception\FlowEditRefused;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\Flow\FlowAccess;
use OCA\OpenRegister\Service\Flow\FlowDefinitionStore;
use OCA\OpenRegister\Service\Flow\FlowDeletionSweep;
use OCA\OpenRegister\Service\Flow\FlowRunAdvancer;
use OCA\OpenRegister\Service\Flow\FlowRunAuthorization;
use OCA\OpenRegister\Service\Flow\FlowRunDispatch;
use OCA\OpenRegister\Service\Flow\FlowRunService;
use OCA\OpenRegister\Service\Flow\FlowService;
use OCA\OpenRegister\Service\Flow\FlowServicePlatform;
use OCA\OpenRegister\Service\Flow\FlowTriggerIndex;
use OCA\OpenRegister\Service\Flow\FlowLifecycleRefused;
use OCA\OpenRegister\Service\Flow\FlowNodePreflight;
use OCA\OpenRegister\Service\Flow\FlowWebhookSecrets;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

final class FlowServiceEdgesTest extends TestCase {

	private Flow $flow;

	/** @var FlowMapper&MockObject */
	private FlowMapper $mapper;

	/** @var array<string, object|\Throwable> What the container answers per id. */
	private array $services = [];

	protected function setUp(): void {
		$this->flow = new Flow();
		$this->flow->setUuid('flow-1');
		$this->flow->setOwner('anja');
		$this->flow->setOrganisation('org-a');
		$this->flow->setLifecycleStatus('draft');

		$this->mapper = $this->createMock(FlowMapper::class);
		$this->mapper->method('findByUuid')->willReturn($this->flow);
		$this->mapper->method('update')->willReturnArgument(0);
	}//end setUp()

	private function organisations(?string $uuid): object {
		return new class ($uuid) {
			public function __construct(private readonly ?string $uuid) {
			}

			public function getActiveOrganisation(): ?object {
				if ($this->uuid === null) {
					return null;
				}

				return new class ($this->uuid) {
					public function __construct(private readonly string $uuid) {
					}

					public function getUuid(): string {
						return $this->uuid;
					}
				};
			}
		};
	}//end organisations()

	private function service(?string $uid, bool $isAdmin = false, ?string $organisation = 'org-a', bool $session = true): FlowService {
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($session ? $user : null);

		$access = $this->createMock(FlowAccess::class);
		$access->method('currentUser')->willReturn($user);
		$access->method('callerIsAdmin')->willReturn($isAdmin);
		$access->method('may')->willReturn(true);
		$access->method('groupIdsOf')->willReturn([]);

		$services = $this->services + [\OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface::class => $this->organisations($organisation)];
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($services): object {
				$answer = ($services[$id] ?? new \RuntimeException('not available: '.$id));
				if ($answer instanceof \Throwable) {
					throw $answer;
				}

				return $answer;
			}
		);

		return new FlowService(
			new FlowDefinitionStore($this->mapper, $this->createMock(FlowTriggerIndex::class)),
			new FlowRunDispatch($this->createMock(FlowRunService::class), $this->createMock(FlowRunAdvancer::class), new FlowRunAuthorization(access: $access)),
			new FlowDeletionSweep($this->createMock(FlowRunMapper::class), $this->createMock(FlowRunStepMapper::class), $this->createMock(FlowStateMapper::class)),
			new FlowServicePlatform($userSession, $this->createMock(LoggerInterface::class), $container)
		);
	}//end service()

	/**
	 * @return \ArrayObject<int, FlowSelection> The selections the mapper was asked for.
	 */
	private function recordSelections(): \ArrayObject {
		$selections = new \ArrayObject();
		$this->mapper->method('findAllFlows')->willReturnCallback(
			static function (FlowSelection $selection) use ($selections): array {
				$selections[] = $selection;
				return [];
			}
		);
		$this->mapper->method('countFlows')->willReturn(5);

		return $selections;
	}//end recordSelections()

	public function testWithoutAnActiveOrganisationNothingIsCountedOrShared(): void {
		$selections = $this->recordSelections();
		$service    = $this->service(uid: 'bram', organisation: null);

		$this->assertSame(0, $service->count());
		$this->assertSame([], $service->sharedWithCaller(query: new ListQuery(limit: 10, offset: 0)));
		$this->assertCount(0, $selections, 'the mapper is not asked');
	}//end testWithoutAnActiveOrganisationNothingIsCountedOrShared()

	public function testAnAdministratorsSharedListIsReadAsTheirOwnViewer(): void {
		$selections = $this->recordSelections();
		$groups     = $this->createMock(FlowAccess::class);
		$groups->method('groupIdsOf')->willReturn(['beheer', 'team-zaken']);
		$this->services[FlowAccess::class] = $groups;

		$this->service(uid: 'beheerder', isAdmin: true)->sharedWithCaller(query: new ListQuery(limit: 10));

		$this->assertCount(1, $selections);
		$this->assertEquals(new FlowViewer(uid: 'beheerder', groupIds: ['beheer', 'team-zaken'], seesUnowned: false), $selections[0]->viewer);
		$this->assertTrue($selections[0]->sharedOnly);
	}//end testAnAdministratorsSharedListIsReadAsTheirOwnViewer()

	public function testAnAdministratorWhoseGroupsCannotBeReadIsAViewerWithoutGroups(): void {
		$selections = $this->recordSelections();
		$this->services[FlowAccess::class] = new \RuntimeException('group backend offline');

		$this->service(uid: 'beheerder', isAdmin: true)->sharedWithCaller(query: new ListQuery(limit: 10));

		$this->assertEquals(new FlowViewer(uid: 'beheerder', groupIds: [], seesUnowned: false), $selections[0]->viewer);
	}//end testAnAdministratorWhoseGroupsCannotBeReadIsAViewerWithoutGroups()

	public function testAnAdministratorWithoutASessionUserIsSharedNothing(): void {
		$selections = $this->recordSelections();

		// The access check knows the administrator; the session names nobody, so no viewer can be built.
		$this->assertSame([], $this->service(uid: 'beheerder', isAdmin: true, session: false)->sharedWithCaller(query: new ListQuery(limit: 10)));
		$this->assertCount(0, $selections);
	}//end testAnAdministratorWithoutASessionUserIsSharedNothing()

	public function testAPublishedFlowRefusesADefinitionChangeButTakesARename(): void {
		$this->flow->setLifecycleStatus('published');
		$this->flow->setName('Intake');
		$this->services[FlowNodePreflight::class] = $this->createMock(FlowNodePreflight::class);

		$saved = $this->service(uid: 'anja')->save(data: ['name' => 'Intake (nieuw)'], uuid: 'flow-1');
		$this->assertSame('Intake (nieuw)', $saved->getName(), 'a rename is no change to the process');

		$this->mapper->expects($this->never())->method('update');
		try {
			$this->service(uid: 'anja')->save(data: ['nodes' => [['id' => 'n1', 'type' => 'test.wait']]], uuid: 'flow-1');
			$this->fail('a published flow took a new graph');
		} catch (FlowLifecycleRefused $e) {
			$this->assertSame('flow-1', $e->getFlowId());
			$this->assertSame('published', $e->getState());
		}
	}//end testAPublishedFlowRefusesADefinitionChangeButTakesARename()

	public function testASaveRefusesAnExpressionInAnOpenRegisterNodeTemplate(): void {
		$this->mapper->expects($this->never())->method('update');
		$this->mapper->expects($this->never())->method('insert');

		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('config "fields.status"');
		$this->service(uid: 'anja')->save(
			data: ['nodes' => [['id' => 'w', 'type' => 'openregister.object-write', 'config' => ['fields' => ['status' => "{{ done ? 'closed' : 'open' }}"]]]]],
			uuid: 'flow-1'
		);
	}//end testASaveRefusesAnExpressionInAnOpenRegisterNodeTemplate()

	public function testAWebhookSecretsServiceOfTheWrongKindIsIgnored(): void {
		$this->services[FlowWebhookSecrets::class] = new \stdClass();

		$saved = $this->service(uid: 'anja')->save(data: ['name' => 'Renamed'], uuid: 'flow-1');

		$this->assertSame('Renamed', $saved->getName());
	}//end testAWebhookSecretsServiceOfTheWrongKindIsIgnored()

	public function testTheOwnerLendsTheirCredentials(): void {
		$saved = $this->service(uid: 'anja')->save(data: ['credentialIdentity' => 'owner'], uuid: 'flow-1');

		$this->assertSame('owner', $saved->effectiveCredentialIdentity());
	}//end testTheOwnerLendsTheirCredentials()

	public function testTheOwnerStoresPinsNormalisedOnTheDraft(): void {
		$this->flow->setNodes([['id' => 'fetch', 'type' => 'http']]);
		$this->mapper->expects($this->once())->method('update')->with($this->flow);

		$saved = $this->service(uid: 'anja')->updatePins(uuid: 'flow-1', pins: ['fetch' => ['status' => 200]]);

		$this->assertSame($this->flow, $saved);
		$this->assertSame(['status' => 200], $saved->getPins()['fetch'][0]['json']);
		$this->assertNotNull($saved->getUpdated(), 'the draft records when it changed');
	}//end testTheOwnerStoresPinsNormalisedOnTheDraft()

	public function testAPinForAStepTheFlowLacksIsRefusedAndNothingIsStored(): void {
		$this->flow->setNodes([['id' => 'fetch', 'type' => 'http']]);
		$this->mapper->expects($this->never())->method('update');

		$this->expectException(InvalidArgumentException::class);
		$this->service(uid: 'anja')->updatePins(uuid: 'flow-1', pins: ['ghost' => ['status' => 200]]);
	}//end testAPinForAStepTheFlowLacksIsRefusedAndNothingIsStored()
}//end class
