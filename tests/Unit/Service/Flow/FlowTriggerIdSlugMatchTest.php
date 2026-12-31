<?php

/**
 * An object saved by id matches a flow declared by slug — end to end.
 *
 * 🔴 THE MEASURED DEFECT, REPRODUCED AT THE SEAM IT LIVED IN. On a clean
 * instance (dossiq 0.3.11-unstable, openregister 2.0.13-unstable) an imported
 * `x-openregister-flows` flow sat enabled and owned while three case creations
 * queued nothing: the listener fired the object's numeric ids (`16`/`26`) and
 * the trigger index held the declaration's slugs (`dossiq`/`case`), so the
 * indexed lookup compared `16` to `dossiq` forever. This test wires the REAL
 * listener, trigger service and locator together over mapper doubles, and
 * asserts the one thing the instance could not do: an id-keyed event queues a
 * run for a slug-declared flow.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Tests\Unit\Support\OneServiceContainer;
use OCA\OpenRegister\Service\RegisterScopedSchemaResolver;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapper;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowTriggerMapper;
use OCA\OpenRegister\Db\FlowVersion;
use OCA\OpenRegister\Db\FlowVersionMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Listener\FlowTriggerListener;
use OCA\OpenRegister\Service\Flow\FlowLocator;
use OCA\OpenRegister\Service\Flow\FlowLocatorStores;
use OCA\OpenRegister\Service\Flow\FlowRunQueueOptions;
use OCA\OpenRegister\Service\Flow\FlowRunService;
use OCA\OpenRegister\Service\Flow\FlowTriggerService;
use OCA\OpenRegister\Service\Flow\FlowTriggerSlugs;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\OpenRegister\Listener\FlowTriggerListener::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowTriggerService::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowInlineRun::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowTrigger::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowLocator::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowTriggerSlugs::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowVersion::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Event\ObjectCreatedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow\TriggerLookup::class)]
#[UsesClass(\OCA\OpenRegister\Service\RegisterScopedSchemaResolver::class)]
#[UsesClass(\OCA\OpenRegister\Event\AbstractObjectEntityEvent::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowExecution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowLocatorStores::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunQueueOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowTrigger::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Db\AfterCommitQueue::class)]
#[UsesClass(\OCA\OpenRegister\Exception\RegisterNotFoundException::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\Objects\QuietWrites::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowSubjectLookup::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowTriggerFilter::class)]
class FlowTriggerIdSlugMatchTest extends TestCase {

	/**
	 * Every queue() call's flowId.
	 *
	 * @var array<int, string>
	 */
	private array $queued = [];

	/**
	 * What flowUuidsSubscribedTo() was asked for.
	 *
	 * @var array<int, array{event: string, register: string, schema: string}>
	 */
	private array $asked = [];

	/** @var list<FlowRunQueueOptions> */
	private array $options = [];

	/**
	 * The real listener → trigger service → locator chain over doubles.
	 *
	 * The trigger index double holds ONE row, keyed the way an imported
	 * declaration writes it: `object.created` on `dossiq`/`case`. It honours
	 * its arguments — asking for `16`/`26` answers nothing, exactly like the
	 * real indexed lookup — so the pre-fix listener turns this red.
	 *
	 * @param string|null $uid The signed-in user's uid; null when nobody is signed in.
	 *
	 * @return FlowTriggerListener
	 */
	private function listener(?string $uid = null): FlowTriggerListener {
		$triggerMapper = $this->createMock(FlowTriggerMapper::class);
		$triggerMapper->method('flowUuidsSubscribedTo')->willReturnCallback(
			function (string $event, RegisterSchemaRef $table): array {
				$register = (string)$table->register;
				$schema   = (string)$table->schema;
				$this->asked[] = ['event' => $event, 'register' => $register, 'schema' => $schema];
				if ($event === 'object.created' && $register === 'dossiq' && $schema === 'case') {
					return ['flow-imported'];
				}

				return [];
			}
		);
		$triggerMapper->method('representedFlowUuids')->willReturn(['flow-imported']);

		$flow = new Flow();
		$flow->setUuid('flow-imported');
		$flow->setEnabled(true);
		$flow->setOwner('alice');
		$flow->setExecutionMode('async');
		$flow->setNodes([]);
		$flow->setEdges([]);

		$flowMapper = $this->createMock(FlowMapper::class);
		$flowMapper->method('findByTrigger')->willReturn([]);
		$flowMapper->method('findByUuid')->willReturn($flow);

		$publishedVersion = new FlowVersion();
		$publishedVersion->setStatus(FlowVersion::STATUS_PUBLISHED);
		$versionMapper = $this->createMock(FlowVersionMapper::class);
		$versionMapper->method('findPublished')->willReturn($publishedVersion);

		$locator = new FlowLocator(
			new FlowLocatorStores($flowMapper, $triggerMapper, $versionMapper),
			new OneServiceContainer(ObjectOperationsInterface::class, $this->createMock(ObjectService::class)),
			new NullLogger()
		);

		$runner = $this->createMock(FlowRunService::class);
		$runner->method('queueRun')->willReturnCallback(
			function (string $flowId, FlowRunQueueOptions $options): FlowRun {
				$this->queued[]  = $flowId;
				$this->options[] = $options;
				$run = new FlowRun();
				$run->setUuid('run-1');

				return $run;
			}
		);

		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('find')->willReturnCallback(
			static function (string|int $id): Register {
				if ((string)$id !== '16') {
					throw new DoesNotExistException('no such register');
				}

				$register = new Register();
				$register->setSlug('dossiq');

				return $register;
			}
		);

		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('find')->willReturnCallback(
			static function (string|int $id): Schema {
				if ((string)$id !== '26') {
					throw new DoesNotExistException('no such schema');
				}

				$schema = new Schema();
				$schema->setSlug('case');

				return $schema;
			}
		);

		$session = $this->createMock(IUserSession::class);
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}
		$session->method('getUser')->willReturn($user);

		return new FlowTriggerListener(
			new FlowTriggerService(new \OCA\OpenRegister\Service\Flow\FlowExecution($locator, $runner, new NullLogger())),
			$session,
			new FlowTriggerSlugs(new RegisterScopedSchemaResolver($registers, $schemas), new NullLogger())
		);
	}

	public function testAnObjectSavedByIdQueuesARunForASlugDeclaredFlow(): void {
		$object = new ObjectEntity();
		$object->setUuid('case-1');
		$object->setRegister('16');
		$object->setSchema('26');

		$this->listener()->handle(new ObjectCreatedEvent($object));

		$this->assertSame(
			['flow-imported'],
			$this->queued,
			'three case creations on the live instance queued nothing; an id-keyed event must reach a slug-declared flow'
		);
		$this->assertSame(
			[['event' => 'object.created', 'register' => 'dossiq', 'schema' => 'case']],
			$this->asked,
			'the indexed lookup must be asked in the slug vocabulary the index stores'
		);
	}

	/**
	 * Scenario "Creating an object queues the flows wired to it": one run, carrying the object's
	 * uuid, register and schema, attributed to the user who created it.
	 *
	 * @spec openspec/specs/flow-triggers/spec.md#requirement-object-lifecycle-is-a-native-trigger-req-ft-004
	 *
	 * @return void
	 */
	public function testCreatingAnObjectQueuesOneRunCarryingItAndItsCreator(): void {
		$object = new ObjectEntity();
		$object->setUuid('case-3');
		$object->setRegister('dossiq');
		$object->setSchema('case');

		$this->listener(uid: 'jamal')->handle(new ObjectCreatedEvent($object));

		$this->assertSame(['flow-imported'], $this->queued);
		$this->assertCount(1, $this->options);
		$this->assertSame('object.created', $this->options[0]->trigger);
		$this->assertSame('jamal', $this->options[0]->user, 'the run is attributed to the user who created the object');
		$this->assertSame(
			['uuid' => 'case-3', 'register' => 'dossiq', 'schema' => 'case'],
			array_intersect_key($this->options[0]->subject, ['uuid' => true, 'register' => true, 'schema' => true])
		);
	}

	public function testAnObjectAlreadyCarryingSlugsStillMatches(): void {
		$object = new ObjectEntity();
		$object->setUuid('case-2');
		$object->setRegister('dossiq');
		$object->setSchema('case');

		$this->listener()->handle(new ObjectCreatedEvent($object));

		$this->assertSame(['flow-imported'], $this->queued, 'slug-keyed events must keep matching: resolution is idempotent');
	}
}
