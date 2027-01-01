<?php

/**
 * Unit tests for ObjectReadNode.
 *
 * The read is the half the engine was missing: a flow could write objects and
 * never ask a question about them (#2235). These tests pin the properties that
 * make it usable AND safe — it reads as the run owner, it bounds what it
 * returns, and a failed read is never mistaken for an empty one.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author  Conduction Development Team <dev@conduction.nl>
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectNodeSources;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectReadOwner;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectReadNode;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use UnexpectedValueException;
use OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation;

#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectReadNode::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowItems::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowValueTemplate::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowItemOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowItemShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeCall::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowValueRenderer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\NodeInvocation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectNodeSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectReadQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectReadRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectReadOwner::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowFieldPath::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectReadQueries::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectReadReader::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectReadTargets::class)]
final class ObjectReadNodeTest extends TestCase {

	/**
	 * The mocked object service.
	 *
	 * @var ObjectService
	 */
	private ObjectService $objects;

	/**
	 * The node under test.
	 *
	 * @var ObjectReadNode
	 */
	private ObjectReadNode $node;

	/**
	 * A run context naming a real owner.
	 *
	 * @var array<string, mixed>
	 */
	private array $ownedContext = ['runAs' => 'alice'];

	/**
	 * Wire the node over mocked collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$register = new Register();
		$register->setId(1);
		$register->setSlug('example-hydra-cache');

		$schema = new Schema();
		$schema->setId(2);
		$schema->setSlug('example-lock');

		$this->objects = $this->createMock(ObjectService::class);
		$this->objects->method('setRegister')->willReturnSelf();
		$this->objects->method('setSchema')->willReturnSelf();
		// `runAs()` scopes the acting user around the read. The double must RUN
		// the callable, or every read silently returns null.
		$this->objects->method('runAs')->willReturnCallback(
			static fn (IUser $user, callable $operation) => $operation()
		);

		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('find')->willReturn($register);

		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('findBySlugInIds')->willReturn($schema);
		$schemas->method('find')->willReturn($schema);

		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(
			function (string $uid): ?IUser {
				// `dormant` exists but is disabled — the shape of an offboarded
				// account. It must be told apart from `alice` (enabled) and from
				// an unknown uid (null), because all three reach here and only
				// one may act.
				if (in_array($uid, ['alice', 'dormant'], true) === false) {
					return null;
				}

				$user = $this->createMock(IUser::class);
				$user->method('getUID')->willReturn($uid);
				$user->method('isEnabled')->willReturn($uid === 'alice');

				return $user;
			}
		);

		$l10n = $this->createMock(IL10N::class);
		// The double SUBSTITUTES rather than returning the template, because a
		// message assertion against an un-substituted `%s` proves nothing about
		// what the caller would actually read — and worse, matches by accident:
		// `/repo/` is satisfied by the word "reported" in the template itself.
		$l10n->method('t')->willReturnCallback(
			static function (string $text, array $parameters = []): string {
				if ($parameters === []) {
					return $text;
				}

				return vsprintf($text, $parameters);
			}
		);

		$this->node = new ObjectReadNode(
			new ObjectNodeSources($this->objects, $registers, $schemas),
			new ObjectReadOwner(users: $users, presentation: new FlowNodePresentation($l10n, $this->createMock(IURLGenerator::class))),
			new FlowNodePresentation($l10n, $this->createMock(IURLGenerator::class))
		);

	}//end setUp()

	/**
	 * A stored object, as the mapper would return it.
	 *
	 * @param string $uuid The object uuid.
	 * @param array $record The object's own fields.
	 *
	 * @return ObjectEntity The entity.
	 */
	private function entity(string $uuid, array $record): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setObject($record);

		return $object;
	}//end entity()

	/**
	 * The step's baseline configuration.
	 *
	 * @param array $overrides Config overrides.
	 *
	 * @return array The configuration.
	 */
	private function config(array $overrides = []): array {
		return array_merge(
			['register' => 'example-hydra-cache', 'schema' => 'example-lock'],
			$overrides
		);

	}//end config()

	/**
	 * Results land under `output`, beside the record the item was carrying.
	 *
	 * @return void
	 */
	public function testResultsLandBesideTheIncomingRecord(): void {
		$this->objects->method('findAll')->willReturn(
			[$this->entity('uuid-1', ['holder' => 'issue-7'])]
		);

		$out = $this->node->execute(new FlowNodeCall(
			items: [FlowItems::item(json: ['repo' => 'ConductionNL/hydra'])],
			config: $this->config(['output' => 'locks']),
			context: $this->ownedContext
		));

		$this->assertSame('ConductionNL/hydra', $out[0]['json']['repo']);
		$this->assertCount(1, $out[0]['json']['locks']);
		$this->assertSame('issue-7', $out[0]['json']['locks'][0]['holder']);

	}//end testResultsLandBesideTheIncomingRecord()

	/**
	 * Every result carries its uuid, because that is what a follow-up names it by.
	 *
	 * A reaper reads locks and then DELETES them. The uuid does not live in the
	 * record's own fields, so without this the read would be unusable for the
	 * case it exists to serve.
	 *
	 * @return void
	 */
	public function testEveryResultCarriesItsUuid(): void {
		$this->objects->method('findAll')->willReturn(
			[$this->entity('uuid-1', ['holder' => 'a']), $this->entity('uuid-2', ['holder' => 'b'])]
		);

		$out = $this->node->execute(new FlowNodeCall(
			items: [FlowItems::item(json: [])],
			config: $this->config(),
			context: $this->ownedContext
		));

		$this->assertSame(['uuid-1', 'uuid-2'], array_column($out[0]['json']['objects'], 'uuid'));

	}//end testEveryResultCarriesItsUuid()

	/**
	 * Filters are templated from the item, so two items ask their own questions.
	 *
	 * @return void
	 */
	public function testFiltersAreRenderedFromTheItem(): void {
		$seen = [];
		$this->objects->method('findAll')->willReturnCallback(
			function (array $config = [], bool $_rbac = true, bool $_multitenancy = true) use (&$seen): array {
				$seen[] = $config;
				return [];
			}
		);

		$this->node->execute(new FlowNodeCall(
			items: [FlowItems::item(json: ['ref' => 'hydra-410']), FlowItems::item(json: ['ref' => 'hydra-411'])],
			config: $this->config(['filters' => ['holder' => '{{ref}}']]),
			context: $this->ownedContext
		));

		$this->assertSame('hydra-410', $seen[0]['filters']['holder']);
		$this->assertSame('hydra-411', $seen[1]['filters']['holder']);

	}//end testFiltersAreRenderedFromTheItem()

	/**
	 * The result set is bounded, and an absurd `limit` is capped rather than honoured.
	 *
	 * A reaper over a runaway lock table should take a batch and come back next
	 * tick, not build a million-item walk in memory and time the run out.
	 *
	 * @return void
	 */
	public function testTheResultSetIsBounded(): void {
		$seen = [];
		$this->objects->method('findAll')->willReturnCallback(
			function (array $config = [], bool $_rbac = true, bool $_multitenancy = true) use (&$seen): array {
				$seen[] = $config['limit'];
				return [];
			}
		);

		$this->node->execute(new FlowNodeCall(items: [FlowItems::item(json: [])], config: $this->config(), context: $this->ownedContext));
		$this->node->execute(new FlowNodeCall(items: [FlowItems::item(json: [])], config: $this->config(['limit' => 5]), context: $this->ownedContext));
		$this->node->execute(new FlowNodeCall(items: [FlowItems::item(json: [])], config: $this->config(['limit' => 999999]), context: $this->ownedContext));
		$this->node->execute(new FlowNodeCall(items: [FlowItems::item(json: [])], config: $this->config(['limit' => 0]), context: $this->ownedContext));

		$this->assertSame([100, 5, 1000, 100], $seen);

	}//end testTheResultSetIsBounded()

	/**
	 * A run with no owner reads NOTHING, and says why.
	 *
	 * A flow is authored data. If a flow could read past RBAC then authoring
	 * one would be a disclosure escalation, exactly as writing past it would be
	 * a privilege escalation.
	 *
	 * @return void
	 */
	public function testARunWithNoOwnerReadsNothing(): void {
		$this->objects->expects($this->never())->method('findAll');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessageMatches('/runAs/');

		$this->node->execute(new FlowNodeCall(items: [FlowItems::item(json: [])], config: $this->config(), context: ['runAs' => null]));

	}//end testARunWithNoOwnerReadsNothing()

	/**
	 * An owner that is not a real account also fails closed.
	 *
	 * @return void
	 */
	public function testAnUnknownOwnerAlsoFailsClosed(): void {
		$this->objects->expects($this->never())->method('findAll');

		$this->expectException(RuntimeException::class);

		$this->node->execute(new FlowNodeCall(items: [FlowItems::item(json: [])], config: $this->config(), context: ['runAs' => 'mallory']));

	}//end testAnUnknownOwnerAlsoFailsClosed()

	/**
	 * A DISABLED account is refused, even though it resolves.
	 *
	 * This is the case an existence check misses, and it is the common one:
	 * disabling the account is how a departure is actually processed, far more
	 * often than deleting it. `IUserManager::get()` returns a disabled user
	 * happily, so without this the most ordinary revocation there is would go
	 * unnoticed for as long as a parked run lived — and a run resumed weeks
	 * later would read on behalf of someone who had been offboarded.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/delegated-identity/spec.md
	 */
	public function testADisabledActingIdentityFailsClosed(): void {
		$this->objects->expects($this->never())->method('findAll');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessageMatches('/disabled/');

		$this->node->execute(new FlowNodeCall(items: [FlowItems::item(json: [])], config: $this->config(), context: ['runAs' => 'dormant']));

	}//end testADisabledActingIdentityFailsClosed()

	/**
	 * A FAILED read throws rather than looking like an empty one.
	 *
	 * "No objects matched" and "the read did not happen" are different answers.
	 * A reaper that reads the second as the first quietly stops reaping, and
	 * nothing about the run says so.
	 *
	 * @return void
	 */
	public function testAFailedReadIsNotAnEmptyResult(): void {
		$this->objects->method('findAll')->willThrowException(new \Exception('table is gone'));

		$this->expectException(RuntimeException::class);

		$this->node->execute(new FlowNodeCall(items: [FlowItems::item(json: [])], config: $this->config(), context: $this->ownedContext));

	}//end testAFailedReadIsNotAnEmptyResult()

	/**
	 * An empty branch asks nothing and is not an error.
	 *
	 * The owner is not even resolved: there is nothing to attribute.
	 *
	 * @return void
	 */
	public function testAnEmptyBranchReadsNothing(): void {
		$this->objects->expects($this->never())->method('findAll');

		$this->assertSame([], $this->node->execute(new FlowNodeCall(items: [], config: $this->config(), context: [])));

	}//end testAnEmptyBranchReadsNothing()

	/**
	 * A step that cannot name what it reads is refused when the flow is saved.
	 *
	 * @return void
	 */
	public function testAStepMustNameARegisterAndSchema(): void {
		$this->expectException(UnexpectedValueException::class);
		$this->node->validateConfig(['schema' => 'example-lock']);

	}//end testAStepMustNameARegisterAndSchema()

	/**
	 * Malformed filters are refused at save time too.
	 *
	 * @return void
	 */
	public function testMalformedFiltersAreRefused(): void {
		$this->expectException(UnexpectedValueException::class);
		$this->node->validateConfig($this->config(['filters' => 'holder=me']));

	}//end testMalformedFiltersAreRefused()
	/**
	 * `fanOut` emits ONE ITEM PER OBJECT, carrying the incoming record with it.
	 *
	 * This is what lets the rest of the engine act on the results. Every other
	 * node works per item, and nothing expands a list inside an item's json back
	 * into items — `openregister.loop` batches the items on the walk, not the
	 * entries of a field. With the list shape a reaper's delete step sees one
	 * item whose `uuid` is not a field, and fails with "the match value for
	 * uuid could not be resolved from the item".
	 *
	 * @return void
	 */
	public function testFanOutEmitsOneItemPerObject(): void {
		$this->objects->method('findAll')->willReturn(
			[$this->entity('uuid-1', ['holder' => 'a']), $this->entity('uuid-2', ['holder' => 'b'])]
		);

		$out = $this->node->execute(new FlowNodeCall(
			items: [FlowItems::item(json: ['repo' => 'ConductionNL/hydra'])],
			config: $this->config(['fanOut' => true]),
			context: $this->ownedContext
		));

		$this->assertCount(2, $out);
		$this->assertSame(['uuid-1', 'uuid-2'], array_column(array_column($out, 'json'), 'uuid'));
		$this->assertSame(['a', 'b'], array_column(array_column($out, 'json'), 'holder'));

		// What the run was carrying comes along on every fanned-out item.
		$this->assertSame('ConductionNL/hydra', $out[0]['json']['repo']);
		$this->assertSame('ConductionNL/hydra', $out[1]['json']['repo']);
	}

	/**
	 * Fanning out over NO matches ends the branch rather than erroring.
	 *
	 * "Nothing to reap" is the ordinary case, and it is the same contract
	 * `openregister.loop` has for an empty input.
	 *
	 * @return void
	 */
	public function testFanOutOverNoMatchesEndsTheBranch(): void {
		$this->objects->method('findAll')->willReturn([]);

		$out = $this->node->execute(new FlowNodeCall(
			items: [FlowItems::item(json: ['repo' => 'ConductionNL/hydra'])],
			config: $this->config(['fanOut' => true]),
			context: $this->ownedContext
		));

		$this->assertSame([], $out);
	}

	/**
	 * WITHOUT `fanOut`, the list shape is unchanged.
	 *
	 * It stays the default because it is right for the other half of the uses —
	 * "how many are there", "is there any" — where fanning out would turn one
	 * decision into N.
	 *
	 * @return void
	 */
	public function testWithoutFanOutTheListShapeIsUnchanged(): void {
		$this->objects->method('findAll')->willReturn(
			[$this->entity('uuid-1', ['holder' => 'a']), $this->entity('uuid-2', ['holder' => 'b'])]
		);

		$out = $this->node->execute(new FlowNodeCall(
			items: [FlowItems::item(json: ['repo' => 'ConductionNL/hydra'])],
			config: $this->config(),
			context: $this->ownedContext
		));

		$this->assertCount(1, $out);
		$this->assertCount(2, $out[0]['json']['objects']);
	}

	/**
	 * A filter placeholder the item cannot fill FAILS the step.
	 *
	 * This is the defect hydra's lock reaper was dormant in. Its filter
	 * interpolated `{{repo}}`, and a schedule tick's payload is only
	 * `{flowId, scheduledAt}` — so under its own trigger `lockName` rendered as
	 * `"ZZ issue-lock "`, matched nothing, and the run reported `completed`. It
	 * reaped correctly whenever a caller supplied `repo` in a test payload,
	 * which is precisely what kept it hidden.
	 *
	 * The read must never happen: an empty constraint is a different question,
	 * not a looser one.
	 *
	 * @return void
	 */
	public function testAFilterThatRendersEmptyFailsTheStep(): void {
		$this->objects->expects($this->never())->method('findAll');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessageMatches('/could not be rendered: repo resolved to nothing/');

		$this->node->execute(new FlowNodeCall(
			items: [FlowItems::item(json: ['flowId' => 'f-1', 'scheduledAt' => '2026-08-02T15:00:00+00:00'])],
			config: $this->config(['filters' => ['name' => 'ZZ issue-lock {{repo}}']]),
			context: $this->ownedContext
		));

	}//end testAFilterThatRendersEmptyFailsTheStep()

	/**
	 * A placeholder that resolves to null is refused just like an absent one.
	 *
	 * `openregister.set-fields` assigns whatever its expression returns, so a
	 * `compute` whose expression failed leaves the key PRESENT and null. That
	 * renders to the empty string exactly as a missing path does, so telling
	 * the two apart would only let one of them through.
	 *
	 * @return void
	 */
	public function testAFilterPlaceholderResolvingToNullIsAlsoRefused(): void {
		$this->objects->expects($this->never())->method('findAll');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessageMatches('/could not be rendered: cutoff resolved to nothing/');

		$this->node->execute(new FlowNodeCall(
			items: [FlowItems::item(json: ['cutoff' => null])],
			config: $this->config(['filters' => ['@self' => ['created' => ['lt' => '{{cutoff}}']]]]),
			context: $this->ownedContext
		));

	}//end testAFilterPlaceholderResolvingToNullIsAlsoRefused()

	/**
	 * The positive control: a filter whose placeholders all resolve still reads.
	 *
	 * A guard only ever seen refusing is indistinguishable from a step that
	 * cannot read at all, so the happy path is asserted beside it — including
	 * the values a strict emptiness rule could plausibly have swallowed.
	 * `false` and `0` are ANSWERS: a whole-value placeholder keeps their type,
	 * so `enabled = false` is a real constraint rather than a missing one.
	 *
	 * @return void
	 */
	public function testAFullyRenderedFilterStillReads(): void {
		$seen = [];
		$this->objects->method('findAll')->willReturnCallback(
			function (array $config = [], bool $_rbac = true, bool $_multitenancy = true) use (&$seen): array {
				$seen[] = $config['filters'];
				return [];
			}
		);

		$this->node->execute(new FlowNodeCall(
			items: [FlowItems::item(json: ['cutoff' => '2026-08-02 14:30:00', 'wanted' => false, 'attempts' => 0])],
			config: $this->config(
				[
					'filters' => [
						'name' => 'ZZ issue-lock',
						'enabled' => '{{wanted}}',
						'attempts' => '{{attempts}}',
						'@self' => ['created' => ['lt' => '{{cutoff}}']],
					],
				]
			),
			context: $this->ownedContext
		));

		$this->assertSame('ZZ issue-lock', $seen[0]['name']);
		$this->assertFalse($seen[0]['enabled']);
		$this->assertSame(0, $seen[0]['attempts']);
		$this->assertSame('2026-08-02 14:30:00', $seen[0]['@self']['created']['lt']);

	}//end testAFullyRenderedFilterStillReads()

	/**
	 * A paged read starts at the repeat pass times the page size.
	 *
	 * @return void
	 */
	public function testAPagedReadStartsAtItsPass(): void {
		$seen = [];
		$this->objects->method('findAll')->willReturnCallback(
			function (array $config = [], bool $_rbac = true, bool $_multitenancy = true) use (&$seen): array {
				$seen[] = [$config['offset'], $config['limit']];
				return [];
			}
		);

		foreach ([0, 1, 7] as $pass) {
			$this->node->execute(new FlowNodeCall(
				items: [FlowItems::item(json: ['iteration' => ['index' => $pass]])],
				config: $this->config(['paged' => true, 'limit' => 100]),
				context: $this->ownedContext
			));
		}

		$this->assertSame([[0, 100], [100, 100], [700, 100]], $seen);

	}//end testAPagedReadStartsAtItsPass()

	/**
	 * A paged read past the last page returns no item, so the repeat step ends.
	 *
	 * @return void
	 */
	public function testAPagedReadPastTheEndReturnsNoItem(): void {
		$this->objects->method('findAll')->willReturnCallback(
			fn (array $config = [], bool $_rbac = true, bool $_multitenancy = true): array => ($config['offset'] === 0 ? [$this->entity('uuid-1', ['holder' => 'issue-7'])] : [])
		);
		$read = fn (int $pass): array => $this->node->execute(new FlowNodeCall(
			items: [FlowItems::item(json: ['iteration' => ['index' => $pass]])],
			config: $this->config(['paged' => true, 'limit' => 100]),
			context: $this->ownedContext
		));

		$this->assertCount(1, $read(0));
		$this->assertSame([], $read(1));

	}//end testAPagedReadPastTheEndReturnsNoItem()

	/**
	 * An unpaged read, or a paged read outside a repeat step, keeps its item when nothing matches.
	 *
	 * @return void
	 */
	public function testAnEmptyReadOutsideARepeatKeepsItsItem(): void {
		$this->objects->method('findAll')->willReturn([]);

		$unpaged = $this->node->execute(new FlowNodeCall(
			items: [FlowItems::item(json: ['iteration' => ['index' => 3]])],
			config: $this->config(),
			context: $this->ownedContext
		));
		$outside = $this->node->execute(new FlowNodeCall(
			items: [FlowItems::item(json: [])],
			config: $this->config(['paged' => true]),
			context: $this->ownedContext
		));

		$this->assertCount(1, $unpaged);
		$this->assertCount(1, $outside);

	}//end testAnEmptyReadOutsideARepeatKeepsItsItem()

	/**
	 * Without `paged`, or outside a repeat step, the read starts at the first object.
	 *
	 * @return void
	 */
	public function testAnUnpagedReadIgnoresThePass(): void {
		$seen = [];
		$this->objects->method('findAll')->willReturnCallback(
			function (array $config = [], bool $_rbac = true, bool $_multitenancy = true) use (&$seen): array {
				$seen[] = $config['offset'];
				return [];
			}
		);

		$inLoop = [FlowItems::item(json: ['iteration' => ['index' => 3]])];
		$this->node->execute(new FlowNodeCall(items: $inLoop, config: $this->config(), context: $this->ownedContext));
		$this->node->execute(new FlowNodeCall(items: [FlowItems::item(json: [])], config: $this->config(['paged' => true]), context: $this->ownedContext));

		$this->assertSame([0, 0], $seen);

	}//end testAnUnpagedReadIgnoresThePass()

	/**
	 * `paged` is a boolean; a string such as "yes" is refused, not read as true.
	 *
	 * @return void
	 */
	public function testAPagedFlagMustBeBoolean(): void {
		$this->expectException(UnexpectedValueException::class);
		$this->node->validateConfig($this->config(['paged' => 'yes']));

	}//end testAPagedFlagMustBeBoolean()

	/**
	 * Fifty thousand stored objects are read a page at a time, never all at once.
	 *
	 * The reconcile case: every pass asks for one page, gets at most one page
	 * back, and the step's output is that page. The register is synthetic.
	 *
	 * @return void
	 */
	public function testFiftyThousandObjectsAreReadOnePageAtATime(): void {
		$total = 50000;
		$calls = 0;
		$this->objects->method('findAll')->willReturnCallback(
			function (array $config = []) use (&$calls, $total): array {
				$calls++;
				$end = min($total, $config['offset'] + $config['limit']);
				$page = [];
				for ($n = $config['offset']; $n < $end; $n++) {
					$page[] = $this->entity('uuid-'.$n, ['key' => 'K-'.$n]);
				}

				return $page;
			}
		);

		$largest = 0;
		$keys = 0;
		for ($pass = 0; $pass <= 500; $pass++) {
			$out = $this->node->execute(new FlowNodeCall(
				items: [FlowItems::item(json: ['iteration' => ['index' => $pass]])],
				config: $this->config(['paged' => true, 'fanOut' => true, 'limit' => 100]),
				context: $this->ownedContext
			));
			$largest = max($largest, count($out));
			$keys += count($out);
		}

		$this->assertSame(501, $calls);
		$this->assertSame(100, $largest);
		$this->assertSame($total, $keys);

	}//end testFiftyThousandObjectsAreReadOnePageAtATime()

}//end class
