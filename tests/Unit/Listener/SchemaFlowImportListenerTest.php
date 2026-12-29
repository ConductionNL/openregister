<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Service\Flow\FlowPublishOptions;
use OCA\OpenRegister\Db\FlowMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Event\SchemaCreatedEvent;
use OCA\OpenRegister\Listener\SchemaFlowImportListener;
use OCA\OpenRegister\Service\Flow\FlowNodeRightRefused;
use OCA\OpenRegister\Kernel\Contracts\Processes\FlowNodeRightsGuardInterface;
use OCA\OpenRegister\Service\Flow\FlowVersionService;
use OCA\OpenRegister\Service\Flow\FlowVersionServiceInterface;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * `x-openregister-flows` materialises into the flow store on schema save.
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */
class SchemaFlowImportListenerTest extends TestCase {
	/**
	 * @var array<int, Flow>
	 */
	private array $inserted = [];

	/**
	 * @var array<int, Flow>
	 */
	private array $updated = [];

	/**
	 * Build the listener over a store pre-loaded with $existing.
	 *
	 * @param array<int, Flow> $existing Flows already in the store.
	 *
	 * @return SchemaFlowImportListener The listener.
	 */
	private function listener(array $existing = [], ?ContainerInterface $container = null): SchemaFlowImportListener {
		$this->inserted = [];
		$this->updated = [];

		$mapper = $this->createMock(FlowMapper::class);
		$mapper->method('findAllFlows')->willReturn($existing);
		$mapper->method('insert')->willReturnCallback(function (Flow $f): Flow {
			$this->inserted[] = $f;
			return $f;
		});
		$mapper->method('update')->willReturnCallback(function (Flow $f): Flow {
			$this->updated[] = $f;
			return $f;
		});

		return new SchemaFlowImportListener($mapper, new \Psr\Log\NullLogger(), $container);
	}

	/**
	 * A container whose OrganisationService answers with $uuid.
	 *
	 * @param string|null $uuid  What `getOrganisationForNewEntity()` resolves
	 *                           to, or null for an instance that can resolve
	 *                           no organisation at all.
	 * @param boolean     $blows Whether resolving it throws, which models an
	 *                           instance where the service is not registered.
	 *
	 * @return ContainerInterface The container.
	 */
	private function container(?string $uuid, bool $blows = false): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);

		if ($blows === true) {
			$container->method('get')->willThrowException(new \RuntimeException('not registered'));
			return $container;
		}

		$service = new class($uuid) {
			public function __construct(private ?string $uuid) {
			}

			/**
			 * The call the listener MUST make.
			 *
			 * Not `getActiveOrganisation()`: this one falls back to the DEFAULT
			 * organisation when there is no session, which is the situation a
			 * schema import actually runs in.
			 */
			public function getOrganisationForNewEntity(): ?string {
				return $this->uuid;
			}

			/**
			 * Present, and deliberately answering NOTHING.
			 *
			 * A session-less import is exactly where this returns null, so a
			 * listener that reached for it would stamp no organisation — and
			 * every test here would still pass if this returned a real value.
			 */
			public function getActiveOrganisation(): ?object {
				return null;
			}
		};

		$container->method('get')->willReturn($service);

		return $container;
	}

	/**
	 * A schema carrying the given declarations.
	 *
	 * @param array<int, mixed> $declared The declared flows.
	 *
	 * @return Schema The schema.
	 */
	private function schema(array $declared): Schema {
		$schema = new Schema();
		$schema->setSlug('case');
		$schema->setConfiguration(['x-openregister-flows' => $declared]);

		return $schema;
	}

	private function fire(SchemaFlowImportListener $listener, Schema $schema): void {
		$listener->handle(new SchemaCreatedEvent($schema));
	}

	public function testADeclaredFlowIsImported(): void {
		$listener = $this->listener();
		$this->fire($listener, $this->schema([
			['name' => 'Triage', 'trigger' => 'object.created', 'nodes' => [['id' => 'a']], 'edges' => []],
		]));

		$this->assertCount(1, $this->inserted);
		$this->assertSame('Triage', $this->inserted[0]->getName());
		$this->assertSame('case', $this->inserted[0]->getTriggerSchema());
		$this->assertSame('object.created', $this->inserted[0]->getTrigger());
		$this->assertSame('openregister', $this->inserted[0]->getApp(), 'a declaration naming no app belongs to openregister');
	}

	public function testADeclaredFlowBelongsToTheAppThatDeclaresIt(): void {
		$listener = $this->listener();
		$this->fire($listener, $this->schema([
			['name' => 'Sync issues', 'app' => 'integriq', 'trigger' => 'object.updated', 'nodes' => [['id' => 'a']], 'edges' => []],
		]));

		$this->assertCount(1, $this->inserted);
		$this->assertSame('integriq', $this->inserted[0]->getApp());
		$this->assertSame('case', $this->inserted[0]->getTriggerSchema());
	}

	/**
	 * THE SAFETY PROPERTY. A schema save is not a person volunteering to run a
	 * graph as themselves, so a declared flow arrives inert.
	 */
	public function testADeclaredFlowArrivesDisabledAndOwnerless(): void {
		$listener = $this->listener();
		$this->fire($listener, $this->schema([
			['name' => 'Triage', 'enabled' => true, 'owner' => 'admin', 'nodes' => [], 'edges' => []],
		]));

		$flow = $this->inserted[0];
		$this->assertFalse((bool)$flow->getEnabled(), 'a declaration must not arrive enabled');
		$this->assertNull($flow->getOwner(), 'a declaration must not name its own owner');
		$this->assertFalse($flow->canDispatch());
	}

	/**
	 * A re-import UPDATES rather than duplicating — a declaration carries no
	 * uuid, so identity is (app, name, trigger schema).
	 */
	public function testAReimportUpdatesRatherThanDuplicating(): void {
		$existing = new Flow();
		$existing->setUuid('u1');
		$existing->setApp('openregister');
		$existing->setName('Triage');
		$existing->setTriggerSchema('case');
		$existing->setEnabled(true);
		$existing->setOwner('alice');

		$listener = $this->listener([$existing]);
		$this->fire($listener, $this->schema([
			['name' => 'Triage', 'nodes' => [['id' => 'b']], 'edges' => []],
		]));

		$this->assertCount(0, $this->inserted, 'a second copy must not be created');
		$this->assertCount(1, $this->updated);
		$this->assertSame([['id' => 'b']], $this->updated[0]->getNodes(), 'the graph is refreshed');
	}

	/**
	 * An app upgrade must not silently re-enable a flow an administrator turned
	 * off, nor re-point whose identity it runs as.
	 */
	public function testAReimportDoesNotResurrectEnabledOrOwner(): void {
		$existing = new Flow();
		$existing->setUuid('u1');
		$existing->setApp('openregister');
		$existing->setName('Triage');
		$existing->setTriggerSchema('case');
		$existing->setEnabled(false);
		$existing->setOwner('alice');

		$listener = $this->listener([$existing]);
		$this->fire($listener, $this->schema([
			['name' => 'Triage', 'enabled' => true, 'owner' => 'mallory', 'nodes' => [], 'edges' => []],
		]));

		$this->assertFalse((bool)$this->updated[0]->getEnabled(), 'an upgrade must not re-enable it');
		$this->assertSame('alice', $this->updated[0]->getOwner(), 'an upgrade must not re-point the owner');
	}

	public function testASchemaWithNoDeclarationImportsNothing(): void {
		$listener = $this->listener();
		$schema = new Schema();
		$schema->setSlug('case');
		$schema->setConfiguration([]);

		$this->fire($listener, $schema);

		$this->assertSame([], $this->inserted);
	}

	/**
	 * One malformed declaration must not stop its siblings arriving, nor fail
	 * the schema save it rode in on.
	 */
	public function testAMalformedDeclarationIsSkippedNotFatal(): void {
		$listener = $this->listener();
		$this->fire($listener, $this->schema([
			['trigger' => 'object.created'],
			['name' => 'Good', 'nodes' => [], 'edges' => []],
		]));

		$this->assertCount(1, $this->inserted);
		$this->assertSame('Good', $this->inserted[0]->getName());
	}

	/**
	 * 🔴 AN IMPORTED FLOW MUST BELONG TO A TENANT.
	 *
	 * Every flow READ is organisation-scoped, so a flow stored with a null
	 * organisation is returned by nothing: it never appears in the flows list,
	 * so it can never be opened, so it can never be adopted — while sitting
	 * perfectly intact in the table. Measured 2026-08-28 against a live
	 * instance: the first shipped `x-openregister-flows` declaration was
	 * invisible to `/api/flows`, next to two seeded flows that carried an
	 * organisation and listed fine.
	 */
	public function testAnImportedFlowIsStampedWithAnOrganisation(): void {
		$listener = $this->listener([], $this->container('org-1'));
		$this->fire($listener, $this->schema([
			['name' => 'Triage', 'nodes' => [], 'edges' => []],
		]));

		$this->assertSame('org-1', $this->inserted[0]->getOrganisation());
	}

	/**
	 * With no container the flow still imports.
	 *
	 * The listener must stay constructible on an instance where
	 * OrganisationService is not registered: refusing the import would turn a
	 * missing optional service into a failed schema save.
	 */
	public function testWithNoContainerTheFlowStillImportsWithoutAnOrganisation(): void {
		$listener = $this->listener();
		$this->fire($listener, $this->schema([
			['name' => 'Triage', 'nodes' => [], 'edges' => []],
		]));

		$this->assertCount(1, $this->inserted);
		$this->assertNull($this->inserted[0]->getOrganisation());
	}

	/**
	 * A container that cannot resolve the service is not fatal either.
	 */
	public function testAnUnresolvableOrganisationServiceIsNotFatal(): void {
		$listener = $this->listener([], $this->container(null, blows: true));
		$this->fire($listener, $this->schema([
			['name' => 'Triage', 'nodes' => [], 'edges' => []],
		]));

		$this->assertCount(1, $this->inserted);
		$this->assertNull($this->inserted[0]->getOrganisation());
	}

	/**
	 * A registered service with NO active organisation resolves to null rather
	 * than to the empty string, which would be a real-looking tenant that owns
	 * nothing.
	 */
	public function testNoActiveOrganisationResolvesToNullNotAnEmptyString(): void {
		$listener = $this->listener([], $this->container(null));
		$this->fire($listener, $this->schema([
			['name' => 'Triage', 'nodes' => [], 'edges' => []],
		]));

		$this->assertNull($this->inserted[0]->getOrganisation());
	}

	/**
	 * An empty uuid is treated as no organisation for the same reason.
	 */
	public function testAnEmptyUuidResolvesToNull(): void {
		$listener = $this->listener([], $this->container(''));
		$this->fire($listener, $this->schema([
			['name' => 'Triage', 'nodes' => [], 'edges' => []],
		]));

		$this->assertNull($this->inserted[0]->getOrganisation());
	}

	/**
	 * 🔴 A RE-IMPORT MUST NOT RE-STAMP THE ORGANISATION.
	 *
	 * The stamp sits in the create branch beside `enabled`/`owner` precisely so
	 * an upgrade running as a different tenant cannot move an already-adopted
	 * flow out from under the organisation using it.
	 */
	public function testAReimportDoesNotMoveAnExistingFlowToAnotherOrganisation(): void {
		$existing = new Flow();
		$existing->setUuid('u1');
		$existing->setApp('openregister');
		$existing->setName('Triage');
		$existing->setTriggerSchema('case');
		$existing->setOrganisation('org-owner');

		$listener = $this->listener([$existing], $this->container('org-upgrader'));
		$this->fire($listener, $this->schema([
			['name' => 'Triage', 'nodes' => [], 'edges' => []],
		]));

		$this->assertSame('org-owner', $this->updated[0]->getOrganisation());
	}

	/**
	 * 🔴 IT MUST ASK FOR "AN ORGANISATION FOR A NEW ENTITY", NOT THE ACTIVE ONE.
	 *
	 * A schema import runs during install and during `occ maintenance:repair`,
	 * with no user session — so there IS no active organisation, and a listener
	 * that asked for one stamped null and the flow was invisible again. The
	 * double above answers null from `getActiveOrganisation()` precisely so that
	 * regression cannot pass.
	 *
	 * Measured 2026-08-28: the active-organisation version went green on a dev
	 * stack that happened to have one, and failed in CI, which does not.
	 */
	public function testItResolvesTheOrganisationTheWayEveryOtherNewEntityDoes(): void {
		$listener = $this->listener([], $this->container('org-default'));
		$this->fire($listener, $this->schema([
			['name' => 'Triage', 'nodes' => [], 'edges' => []],
		]));

		$this->assertSame(
			'org-default',
			$this->inserted[0]->getOrganisation(),
			'the default organisation is what a session-less import must fall back to'
		);
	}//end testItResolvesTheOrganisationTheWayEveryOtherNewEntityDoes()

	/**
	 * A re-import hands the updated flow to FlowVersionService so a changed
	 * shipped graph is published; a first import does not (it publishes
	 * version 1 itself). Without this call an upgrade's fix never runs.
	 *
	 * @spec openspec/changes/shipped-flow-update-is-published/specs/flow-definition-versioning/spec.md#requirement-a-changed-shipped-flow-is-published-as-the-next-version
	 */
	public function testAReimportAsksForTheShippedUpdateToBePublished(): void {
		$existing = new Flow();
		$existing->setUuid('u1');
		$existing->setApp('openregister');
		$existing->setName('Triage');
		$existing->setTriggerSchema('case');

		$versions = $this->getMockBuilder(FlowVersionService::class)
			->disableOriginalConstructor()
			->onlyMethods(['publishShippedUpdate', 'publish'])
			->getMock();
		$versions->expects($this->once())
			->method('publishShippedUpdate')
			->with($this->callback(fn (Flow $f): bool => $f->getUuid() === 'u1' && $f->getNodes() === [['id' => 'b']]))
			->willReturn(null);
		$versions->expects($this->never())->method('publish');

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			fn (string $id) => ($id === FlowVersionServiceInterface::class ? $versions : throw new \RuntimeException('not registered'))
		);

		$listener = $this->listener([$existing], $container);
		$this->fire($listener, $this->schema([
			['name' => 'Triage', 'nodes' => [['id' => 'b']], 'edges' => []],
		]));
	}//end testAReimportAsksForTheShippedUpdateToBePublished()

	/**
	 * A failing publish never aborts the import: the head still holds the
	 * shipped graph and the flow is still updated.
	 */
	public function testAFailingShippedPublishIsNotFatal(): void {
		$existing = new Flow();
		$existing->setUuid('u1');
		$existing->setApp('openregister');
		$existing->setName('Triage');
		$existing->setTriggerSchema('case');

		$versions = $this->getMockBuilder(FlowVersionService::class)
			->disableOriginalConstructor()
			->onlyMethods(['publishShippedUpdate'])
			->getMock();
		$versions->method('publishShippedUpdate')->willThrowException(new \RuntimeException('dead end'));

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($versions);

		$listener = $this->listener([$existing], $container);
		$this->fire($listener, $this->schema([
			['name' => 'Triage', 'nodes' => [['id' => 'b']], 'edges' => []],
		]));

		$this->assertCount(1, $this->updated);
	}//end testAFailingShippedPublishIsNotFatal()

	/**
	 * A FIRST import publishes version 1 itself, so a clean install from the
	 * app store ships a runnable flow (still disabled and ownerless until an
	 * administrator or the app's switch-on adopts it). It never goes through
	 * the upgrade path.
	 */
	public function testAFirstImportPublishesVersionOneAsNobody(): void {
		$versions = $this->getMockBuilder(FlowVersionService::class)
			->disableOriginalConstructor()
			->onlyMethods(['publishShippedUpdate', 'publish'])
			->getMock();
		$versions->expects($this->once())
			->method('publish')
			->with($this->isInstanceOf(Flow::class), $this->callback(static fn (FlowPublishOptions $options): bool => $options->publishedBy === null));
		$versions->expects($this->never())->method('publishShippedUpdate');

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			fn (string $id) => ($id === FlowVersionServiceInterface::class ? $versions : throw new \RuntimeException('not registered'))
		);

		$listener = $this->listener([], $container);
		$this->fire($listener, $this->schema([
			['name' => 'Harvest', 'nodes' => [['id' => 'a']], 'edges' => []],
		]));

		$this->assertCount(1, $this->inserted);
		$this->assertFalse((bool)$this->inserted[0]->getEnabled(), 'published, but inert until adopted');
	}//end testAFirstImportPublishesVersionOneAsNobody()

	/**
	 * A container whose node-rights guard refuses every graph that holds a send-email step.
	 *
	 * @param array<int, array{0: array, 1: array|null}> $asked Records each (document, stored) the guard is asked about.
	 *
	 * @return ContainerInterface The container.
	 */
	private function refusingContainer(array &$asked): ContainerInterface {
		$guard = $this->createMock(FlowNodeRightsGuardInterface::class);
		$guard->method('assertCallerMayAuthor')->willReturnCallback(
			static function (array $document, ?array $stored = null) use (&$asked): void {
				$asked[] = [$document, $stored];
				foreach ([$document, ($stored ?? [])] as $graph) {
					foreach ((array)($graph['nodes'] ?? []) as $node) {
						if (($node['type'] ?? '') === 'openregister.send-email') {
							throw new FlowNodeRightRefused(nodeType: 'openregister.send-email', step: 'mail', right: 'flow.node.send-email');
						}
					}
				}
			}
		);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id) => ($id === FlowNodeRightsGuardInterface::class ? $guard : throw new \RuntimeException('not registered'))
		);

		return $container;
	}//end refusingContainer()

	/**
	 * A declared flow with a step the saver may not author is skipped, not stored.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-with-a-restricted-step-is-saved-only-by-someone-who-holds-its-right
	 */
	public function testANewDeclaredFlowWithARestrictedStepIsSkipped(): void {
		$asked    = [];
		$listener = $this->listener([], $this->refusingContainer($asked));
		$this->fire($listener, $this->schema([
			['name' => 'Relay', 'nodes' => [['id' => 'mail', 'type' => 'openregister.send-email', 'config' => []]], 'edges' => []],
			['name' => 'Harvest', 'nodes' => [['id' => 'a']], 'edges' => []],
		]));

		$this->assertCount(1, $this->inserted, 'the sibling still arrives');
		$this->assertSame('Harvest', $this->inserted[0]->getName());
	}//end testANewDeclaredFlowWithARestrictedStepIsSkipped()

	/**
	 * Rewriting a stored flow's graph to add a restricted step is refused; the stored flow is not updated.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-with-a-restricted-step-is-saved-only-by-someone-who-holds-its-right
	 */
	public function testAChangedGraphWithARestrictedStepIsNotWritten(): void {
		$existing = new Flow();
		$existing->setUuid('u1');
		$existing->setApp('openregister');
		$existing->setName('Triage');
		$existing->setTriggerSchema('case');
		$existing->setNodes([['id' => 'a']]);
		$existing->setEdges([]);

		$asked    = [];
		$listener = $this->listener([$existing], $this->refusingContainer($asked));
		$this->fire($listener, $this->schema([
			['name' => 'Triage', 'nodes' => [['id' => 'mail', 'type' => 'openregister.send-email', 'config' => []]], 'edges' => []],
		]));

		$this->assertSame([], $this->updated);
		$this->assertSame(['nodes' => [['id' => 'a']], 'edges' => []], $asked[0][1], 'the stored graph is judged too');
	}//end testAChangedGraphWithARestrictedStepIsNotWritten()

	/**
	 * An unchanged graph re-imports without asking: a later save by a schema
	 * manager does not trip over a step an administrator shipped.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-with-a-restricted-step-is-saved-only-by-someone-who-holds-its-right
	 */
	public function testAnUnchangedGraphReimports(): void {
		$mail     = [['id' => 'mail', 'type' => 'openregister.send-email', 'config' => []]];
		$existing = new Flow();
		$existing->setUuid('u1');
		$existing->setApp('openregister');
		$existing->setName('Triage');
		$existing->setTriggerSchema('case');
		$existing->setNodes($mail);
		$existing->setEdges([]);

		$asked    = [];
		$listener = $this->listener([$existing], $this->refusingContainer($asked));
		$this->fire($listener, $this->schema([
			['name' => 'Triage', 'description' => 'reworded', 'nodes' => $mail, 'edges' => []],
		]));

		$this->assertSame([], $asked);
		$this->assertCount(1, $this->updated);
	}//end testAnUnchangedGraphReimports()
}//end class
