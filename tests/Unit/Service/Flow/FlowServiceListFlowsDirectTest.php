<?php

/**
 * Direct unit tests for FlowService::listFlows and issuedWebhookSecrets.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapper;
use OCA\OpenRegister\Db\FlowRunMapper;
use OCA\OpenRegister\Db\FlowRunStepMapper;
use OCA\OpenRegister\Db\FlowStateMapper;
use OCA\OpenRegister\Db\Flow\FlowSelection;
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
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionProperty;

/**
 * ListFlows called with a ListQuery directly: absent filters read as "any",
 * an absent offset starts at zero, the sort and search are not passed on,
 * and no active organisation lists nothing. IssuedWebhookSecrets answers
 * the last save's secrets once.
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowAdoption::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowSave::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowSaveTarget::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow\FlowSelection::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowDefinitionStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowDeletionSweep::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunDispatch::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowServicePlatform::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow\FlowViewer::class)]
final class FlowServiceListFlowsDirectTest extends TestCase {

	/**
	 * What the mapper was asked.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $calls = [];

	/**
	 * A service whose caller has this active organisation (null for none).
	 *
	 * @param string|null $organisation The active organisation uuid.
	 *
	 * @return FlowService
	 */
	private function service(?string $organisation): FlowService {
		$flow = new Flow();
		$flow->setUuid('flow-1');

		$mapper = $this->createMock(FlowMapper::class);
		$mapper->method('findAllFlows')->willReturnCallback(
			function (FlowSelection $selection, ListQuery $query) use ($flow): array {
				$this->calls[] = [
					'app'             => $selection->app,
					'applicationSlug' => $selection->applicationSlug,
					'organisation'    => $selection->organisation,
					'enabled'         => $selection->enabled,
					'limit'           => $query->limit,
					'offset'          => $query->offset,
					'sort'            => $query->sort,
					'search'          => $query->search,
					'filters'         => $query->filters,
				];

				return [$flow];
			}
		);

		$organisations = new class ($organisation) {

			/**
			 * Hold the uuid.
			 *
			 * @param string|null $uuid The active organisation uuid.
			 */
			public function __construct(private ?string $uuid) {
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

				return new class ($this->uuid) {

					/**
					 * Hold the uuid.
					 *
					 * @param string $uuid The uuid.
					 */
					public function __construct(private string $uuid) {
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
			new FlowRunDispatch(
				$this->createMock(FlowRunService::class),
				$this->createMock(FlowRunAdvancer::class),
				new FlowRunAuthorization(access: $this->createMock(FlowAccess::class))
			),
			new FlowDeletionSweep(
				$this->createMock(FlowRunMapper::class),
				$this->createMock(FlowRunStepMapper::class),
				$this->createMock(FlowStateMapper::class)
			),
			new FlowServicePlatform($this->createMock(IUserSession::class), $this->createMock(LoggerInterface::class), $container)
		);
	}//end service()

	/**
	 * Absent filters read as any, an absent offset as zero, and only the page
	 * reaches the mapper's query.
	 *
	 * @return void
	 */
	public function testAbsentFiltersAndOffsetReadAsAnyFromTheStart(): void {
		$flows = $this->service(organisation: 'org-a')->listFlows(
			new ListQuery(limit: 7, offset: null, filters: [], sort: ['name' => 'ASC'], search: 'x')
		);

		$this->assertCount(1, $flows);
		$this->assertSame(
			[[
				'app'             => null,
				'applicationSlug' => null,
				'organisation'    => 'org-a',
				'enabled'         => null,
				'limit'           => 7,
				'offset'          => 0,
				'sort'            => [],
				'search'          => null,
				'filters'         => [],
			]],
			$this->calls
		);
	}//end testAbsentFiltersAndOffsetReadAsAnyFromTheStart()

	/**
	 * Each filter reaches the selection under its own name.
	 *
	 * @return void
	 */
	public function testEachFilterReachesTheSelection(): void {
		$this->service(organisation: 'org-b')->listFlows(
			new ListQuery(limit: 3, offset: 9, filters: ['app' => 'dossiq', 'applicationSlug' => 'slug', 'enabled' => false])
		);

		$this->assertSame('dossiq', $this->calls[0]['app']);
		$this->assertSame('slug', $this->calls[0]['applicationSlug']);
		$this->assertFalse($this->calls[0]['enabled']);
		$this->assertSame(9, $this->calls[0]['offset']);
		$this->assertSame('org-b', $this->calls[0]['organisation']);
	}//end testEachFilterReachesTheSelection()

	/**
	 * Without an active organisation nothing is listed and the mapper is not asked.
	 *
	 * @return void
	 */
	public function testNoActiveOrganisationListsNothing(): void {
		$this->assertSame([], $this->service(organisation: null)->listFlows(new ListQuery()));
		$this->assertSame([], $this->calls);
	}//end testNoActiveOrganisationListsNothing()

	/**
	 * The secrets the last save issued are answered once; a second call answers none.
	 *
	 * @return void
	 */
	public function testIssuedWebhookSecretsAreAnsweredOnce(): void {
		$service = $this->service(organisation: 'org-a');
		$this->assertSame([], $service->issuedWebhookSecrets());

		$issued = ['node-1' => ['address' => 'https://x/hook/abc', 'secret' => 's3cret']];
		(new ReflectionProperty(FlowService::class, 'issuedWebhookSecrets'))->setValue($service, $issued);

		$this->assertSame($issued, $service->issuedWebhookSecrets());
		$this->assertSame([], $service->issuedWebhookSecrets());
	}//end testIssuedWebhookSecretsAreAnsweredOnce()
}//end class
