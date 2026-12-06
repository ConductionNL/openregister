<?php

/**
 * Direct tests for FlowService::listFlows and FlowService::issuedWebhookSecrets.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\Flow\FlowSelection;
use OCA\OpenRegister\Db\Flow\FlowViewer;
use OCA\OpenRegister\Db\FlowMapper;
use OCA\OpenRegister\Db\FlowRunMapper;
use OCA\OpenRegister\Db\FlowRunStepMapper;
use OCA\OpenRegister\Db\FlowStateMapper;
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
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\OpenRegister\Service\Flow\FlowService
 * @uses   \OCA\OpenRegister\Service\Flow\FlowCaller
 * @uses   \OCA\OpenRegister\Db\Flow\FlowSelection
 * @uses   \OCA\OpenRegister\Db\Flow\FlowViewer
 */
final class FlowServiceListAndSecretsDirectTest extends TestCase {

	/**
	 * The list asks the mapper with the caller's tenant, the filters, the viewer and the page.
	 *
	 * @return void
	 */
	public function testListFlowsReadsTheCallersTenantWithTheFilters(): void {
		$flow   = new Flow();
		$asked  = [];
		$mapper = $this->createMock(FlowMapper::class);
		$mapper->expects($this->once())->method('findAllFlows')->willReturnCallback(
			static function (FlowSelection $selection, ListQuery $query) use (&$asked, $flow): array {
				$asked = [$selection, $query];
				return [$flow];
			}
		);

		$result = $this->service(mapper: $mapper, organisation: 'org-a')->listFlows(
			query: new ListQuery(limit: 25, filters: ['app' => 'dossiq', 'applicationSlug' => 'intake', 'enabled' => true])
		);

		$this->assertSame([$flow], $result);
		[$selection, $query] = $asked;
		$this->assertSame('dossiq', $selection->app);
		$this->assertSame('intake', $selection->applicationSlug);
		$this->assertSame('org-a', $selection->organisation);
		$this->assertTrue($selection->enabled);
		$this->assertEquals(new FlowViewer(uid: 'bram', groupIds: [], seesUnowned: true), $selection->viewer);
		$this->assertFalse($selection->sharedOnly);
		$this->assertSame(25, $query->limit);
		$this->assertSame(0, $query->offset, 'no offset reads from the start');
	}//end testListFlowsReadsTheCallersTenantWithTheFilters()

	/**
	 * Without a resolvable tenant the list is empty and the mapper is never asked.
	 *
	 * @return void
	 */
	public function testListFlowsWithoutATenantListsNothing(): void {
		$mapper = $this->createMock(FlowMapper::class);
		$mapper->expects($this->never())->method('findAllFlows');

		$this->assertSame([], $this->service(mapper: $mapper, organisation: null)->listFlows(query: new ListQuery(limit: 10, offset: 5)));
	}//end testListFlowsWithoutATenantListsNothing()

	/**
	 * A service that saved nothing has issued no webhook secret, and asking twice stays empty.
	 *
	 * @return void
	 */
	public function testIssuedWebhookSecretsIsEmptyBeforeAnySave(): void {
		$service = $this->service(mapper: $this->createMock(FlowMapper::class), organisation: 'org-a');

		$this->assertSame([], $service->issuedWebhookSecrets());
		$this->assertSame([], $service->issuedWebhookSecrets());
	}//end testIssuedWebhookSecretsIsEmptyBeforeAnySave()

	/**
	 * The service as bram, a non-administrator, in the given tenant.
	 *
	 * @param FlowMapper  $mapper       The flow mapper.
	 * @param string|null $organisation The active organisation uuid, or null for none.
	 *
	 * @return FlowService
	 */
	private function service(FlowMapper $mapper, ?string $organisation): FlowService {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('bram');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$access = $this->createMock(FlowAccess::class);
		$access->method('currentUser')->willReturn($user);
		$access->method('callerIsAdmin')->willReturn(false);
		$access->method('may')->willReturn(true);
		$access->method('groupIdsOf')->willReturn([]);

		$organisations = new class($organisation) {

			/**
			 * @param string|null $uuid The active organisation uuid.
			 */
			public function __construct(private readonly ?string $uuid) {
			}

			/**
			 * The active organisation, or null.
			 *
			 * @return object|null
			 */
			public function getActiveOrganisation(): ?object {
				if ($this->uuid === null) {
					return null;
				}

				return new class($this->uuid) {

					/**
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

		return new FlowService(
			new FlowDefinitionStore($mapper, $this->createMock(FlowTriggerIndex::class)),
			new FlowRunDispatch($this->createMock(FlowRunService::class), $this->createMock(FlowRunAdvancer::class), new FlowRunAuthorization(access: $access)),
			new FlowDeletionSweep($this->createMock(FlowRunMapper::class), $this->createMock(FlowRunStepMapper::class), $this->createMock(FlowStateMapper::class)),
			new FlowServicePlatform($session, $this->createMock(LoggerInterface::class), $container)
		);
	}//end service()
}//end class
