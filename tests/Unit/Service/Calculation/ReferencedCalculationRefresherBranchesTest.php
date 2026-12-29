<?php

/**
 * Branch tests for {@see \OCA\OpenRegister\Service\Calculation\ReferencedCalculationRefresher}:
 * the early returns, the dependency filters, the lookup and save failures,
 * the sync limit and the recursion depth guard.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Calculation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Calculation\ReferencedCalculationRefresher;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * ReferencedCalculationRefresherBranchesTest.
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 */
class ReferencedCalculationRefresherBranchesTest extends TestCase {
	private RegisterMapperInterface&MockObject $registers;
	private SchemaMapperInterface&MockObject $schemas;
	private MagicMapperInterface&MockObject $rows;
	private ObjectOperationsInterface&MockObject $objects;
	private LoggerInterface&MockObject $logger;
	/** @var array<string, Schema|\Throwable> */
	private array $schemaById = [];
	private int $schemaFinds = 0;

	protected function setUp(): void {
		$this->registers = $this->createMock(RegisterMapperInterface::class);
		$this->schemas = $this->createMock(SchemaMapperInterface::class);
		$this->rows = $this->createMock(MagicMapperInterface::class);
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$register = new Register();
		$register->setId(7);
		$register->setSlug('zaken');
		$register->setSchemas([1, 2, 99]);
		$this->registers->method('find')->willReturn($register);

		$this->schemaById = ['1' => $this->caseTypeSchema(), '2' => $this->caseSchema(), '99' => new RuntimeException('deleted schema')];
		$this->schemas->method('find')->willReturnCallback(function (string|int $id): Schema {
			$this->schemaFinds++;
			$found = $this->schemaById[(string) $id];
			if ($found instanceof \Throwable) {
				throw $found;
			}
			return $found;
		});
		$this->schemas->method('findMultipleOptimized')->willReturnCallback(function (array $ids): array {
			$this->schemaFinds++;
			$found = [];
			foreach ($ids as $id) {
				if (($this->schemaById[(string) $id] ?? null) instanceof Schema) {
					$found[$id] = $this->schemaById[(string) $id];
				}
			}
			return $found;
		});
		$this->schemas->method('findAllWithConfigurationKey')->willReturnCallback(function (string $key): array {
			$this->schemaFinds++;
			return $this->declaring(key: $key);
		});
	}

	/**
	 * The schemas of the pool whose stored configuration carries the key, as the mapper's narrowed read gives them.
	 *
	 * @return list<Schema>
	 */
	private function declaring(string $key): array {
		$found = [];
		foreach ($this->schemaById as $schema) {
			if ($schema instanceof Schema && array_key_exists($key, ($schema->getConfiguration() ?? [])) === true) {
				$found[] = $schema;
			}
		}

		return $found;
	}

	private function refresher(?\OCA\OpenRegister\Kernel\Contracts\CalculationRecomputeQueueInterface $queue=null): ReferencedCalculationRefresher {
		$types     = new \OCA\OpenRegister\Service\Object\SchemaTypeConverter();
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			fn (string $id): object => match ($id) {
				ObjectOperationsInterface::class => $this->objects,
				\OCA\OpenRegister\Kernel\Contracts\StringTypedValuesRestorerInterface::class => $types,
			}
		);

		return new ReferencedCalculationRefresher(
			new \OCA\OpenRegister\Db\SchemaCatalog(registers: $this->registers, schemas: $this->schemas, tables: $this->rows),
			$container,
			$this->logger,
			$queue
		);
	}

	private function caseTypeSchema(): Schema {
		$schema = new Schema();
		$schema->setId(1);
		$schema->setSlug('caseType');
		$schema->setUuid('ct-uuid');
		return $schema;
	}

	/**
	 * @param array<string, mixed>|null $references  The x-openregister-references, or null for the default.
	 * @param array<string, mixed>|null $calculation The calculation spec, or null for the default.
	 */
	private function caseSchema(?array $references = null, ?array $calculation = null): Schema {
		$schema = new Schema();
		$schema->setId(2);
		$schema->setSlug('case');
		$schema->setProperties(['caseType' => ['type' => 'string']]);
		$schema->setConfiguration([
			'x-openregister-references' => $references ?? ['caseType' => ['schema' => 'caseType', 'mode' => 'relatedObject', 'field' => 'caseType']],
			'x-openregister-calculations' => ['flows' => $calculation ?? ['materialise' => true, 'expression' => ['prop' => '@ref.caseType.startableFlows']]],
		]);
		return $schema;
	}

	private function caseType(array $data, string $uuid = 'type-1'): ObjectEntity {
		$type = new ObjectEntity();
		$type->setUuid($uuid);
		$type->setRegister('7');
		$type->setSchema('1');
		$type->setObject($data);
		return $type;
	}

	private function referrer(string $uuid): ObjectEntity {
		$case = new ObjectEntity();
		$case->setUuid($uuid);
		$case->setRegister('7');
		$case->setSchema('2');
		$case->setObject(['caseType' => 'type-1']);
		return $case;
	}

	public function testAnObjectWithoutUuidRefreshesNothing(): void {
		$this->schemas->expects($this->never())->method('find');

		$this->assertSame(0, $this->refresher()->refresh($this->caseType(['startableFlows' => [1]], ''), null));
	}

	/**
	 * @return void
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-a-referenced-change-refreshes-the-materialised-values-that-read-it
	 */
	public function testASaveThatChangedNoFieldLoadsNoSchema(): void {
		// A soft delete or lock writes metadata only; the data is what it was.
		$this->schemas->expects($this->never())->method('find');
		$this->schemas->expects($this->never())->method('findMultipleOptimized');
		$this->schemas->expects($this->never())->method('findAllWithConfigurationKey');
		$this->registers->expects($this->never())->method('find');
		$this->rows->expects($this->never())->method('findAllInRegisterSchemaTable');

		$data = ['startableFlows' => [1]];
		$refreshed = $this->refresher()->refresh(updated: $this->caseType(data: $data), old: $this->caseType(data: $data));
		$this->assertSame(0, $refreshed);
	}

	public function testAnUnresolvableSchemaOrRegisterRefreshesNothing(): void {
		$this->schemaById['1'] = new RuntimeException('gone');
		$this->rows->expects($this->never())->method('findAllInRegisterSchemaTable');

		$this->assertSame(0, $this->refresher()->refresh($this->caseType(['startableFlows' => [1]]), null));
	}

	public function testANewObjectCountsEveryFieldAsChangedAndSkipsBrokenRegisterSchemas(): void {
		$this->rows->expects($this->once())->method('findAllInRegisterSchemaTable')
			->with(
				$this->isInstanceOf(RegisterSchema::class),
				new ListQuery(ReferencedCalculationRefresher::SYNC_LIMIT, null, ['caseType' => 'type-1'])
			)
			->willReturn([$this->referrer('case-1'), $this->referrer('case-2')]);
		$this->objects->expects($this->exactly(2))->method('saveObject');

		$this->assertSame(2, $this->refresher()->refresh($this->caseType(['startableFlows' => [1]]), null));
	}

	public function testDependentsAreLookedUpOncePerRegisterAndTarget(): void {
		$this->rows->method('findAllInRegisterSchemaTable')->willReturn([]);
		$refresher = $this->refresher();

		$refresher->refresh($this->caseType(['startableFlows' => [1]]), null);
		$afterFirst = $this->schemaFinds;
		$refresher->refresh($this->caseType(['startableFlows' => [2]]), null);

		// The second refresh only re-finds the updated object's own schema.
		$this->assertSame($afterFirst + 1, $this->schemaFinds);
	}

	public function testOnlyTheSchemasThatDeclareReferencesAreReadInOneQuery(): void {
		$this->rows->method('findAllInRegisterSchemaTable')->willReturn([]);
		$asked = [];
		$finds = [];
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturnCallback(function (string|int $id) use (&$finds): Schema {
			$finds[] = (string) $id;
			return $this->schemaById[(string) $id];
		});
		$schemas->expects($this->never())->method('findMultipleOptimized');
		$schemas->method('findAllWithConfigurationKey')->willReturnCallback(function (string $key, bool $multitenancy) use (&$asked): array {
			$asked[] = [$key, $multitenancy];
			return $this->declaring(key: $key);
		});
		$this->schemas = $schemas;

		$this->refresher()->refresh($this->caseType(['startableFlows' => [1]]), null);

		$this->assertSame([['x-openregister-references', false]], $asked);
		// Only the updated object's own schema is found; schema 99 (gone) and 1 (no references) are never loaded.
		$this->assertSame(['1'], $finds);
	}

	public function testAFailedNarrowedReadLoadsEverySchemaOfTheRegisterAsBefore(): void {
		$this->rows->expects($this->once())->method('findAllInRegisterSchemaTable')->willReturn([$this->referrer('case-1')]);
		$this->objects->expects($this->once())->method('saveObject');
		$batches = [];
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturnCallback(function (string|int $id): Schema {
			$found = $this->schemaById[(string) $id];
			if ($found instanceof \Throwable) {
				throw $found;
			}
			return $found;
		});
		$schemas->method('findAllWithConfigurationKey')->willThrowException(new RuntimeException('cast unsupported'));
		$schemas->method('findMultipleOptimized')->willReturnCallback(function (array $ids) use (&$batches): array {
			$batches[] = $ids;
			return ['1' => $this->schemaById['1'], '2' => $this->schemaById['2']];
		});
		$this->schemas = $schemas;

		$this->assertSame(1, $this->refresher()->refresh($this->caseType(['startableFlows' => [1]]), null));
		$this->assertSame([[1, 2, 99]], $batches);
	}

	public function testAComposedSchemaFromTheBatchIsResolvedThroughFind(): void {
		// The stored row of an allOf child carries only its delta: no calculation of its own.
		$row = new Schema();
		$row->setId(3);
		$row->setSlug('subcase');
		$row->setAllOf(['2']);
		// Its references are its own (composition merges properties, not configuration).
		$row->setConfiguration(['x-openregister-references' => ['caseType' => ['schema' => 'caseType', 'mode' => 'relatedObject', 'field' => 'caseType']]]);
		// find() returns it with the parent's materialised calculation merged in.
		$resolved = $this->caseSchema();
		$resolved->setId(3);
		$resolved->setSlug('subcase');
		$resolved->setAllOf(['2']);
		$this->schemaById['3'] = $resolved;

		$register = new Register();
		$register->setId(7);
		$register->setSlug('zaken');
		$register->setSchemas([1, 3]);
		$this->registers = $this->createMock(RegisterMapperInterface::class);
		$this->registers->method('find')->willReturn($register);

		$finds = [];
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturnCallback(function (string|int $id) use (&$finds): Schema {
			$finds[] = (string) $id;
			return $this->schemaById[(string) $id];
		});
		$schemas->method('findMultipleOptimized')->willReturn([1 => $this->schemaById['1'], 3 => $row]);
		$schemas->method('findAllWithConfigurationKey')->willReturn([$row]);
		$this->schemas = $schemas;

		$this->rows->expects($this->once())->method('findAllInRegisterSchemaTable')->willReturn([$this->referrer('sub-1')]);
		$this->objects->expects($this->once())->method('saveObject');

		$this->assertSame(1, $this->refresher()->refresh($this->caseType(['startableFlows' => [1]]), null));
		$this->assertContains('3', $finds);
	}

	public function testAFailedReferrerLookupIsLoggedAndSavesNothing(): void {
		$this->rows->method('findAllInRegisterSchemaTable')->willThrowException(new RuntimeException('table missing'));
		$this->objects->expects($this->never())->method('saveObject');
		$this->logger->expects($this->once())->method('warning')->with(
			'[ReferencedCalculationRefresher] referrers could not be read',
			['schema' => 'case', 'reason' => 'table missing']
		);

		$this->assertSame(0, $this->refresher()->refresh($this->caseType(['startableFlows' => [1]]), $this->caseType([])));
	}

	public function testAFailedReSaveIsLoggedAndNotCounted(): void {
		$this->rows->method('findAllInRegisterSchemaTable')->willReturn([$this->referrer('bad'), $this->referrer('good')]);
		$this->objects->method('saveObject')->willReturnCallback(
			static function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): ObjectEntity {
				$args = [$object, $options->extend, $options->target->register, $options->target->schema, $options->uuid, $_rbac, $_multitenancy, $options->policy->silent, $options->policy->validation, $options->uploadedFiles, $options->actor->currentUser, $options->policy->failIfExists, $options->actor->unowned, $options->policy->dedupOverride, $options->actor->owner];
				if ($args[4] === 'bad') {
					throw new RuntimeException('locked');
				}
				return new ObjectEntity();
			}
		);
		$this->logger->expects($this->once())->method('warning')
			->with('[ReferencedCalculationRefresher] re-save failed', ['uuid' => 'bad', 'reason' => 'locked']);

		$this->assertSame(1, $this->refresher()->refresh($this->caseType(['startableFlows' => [1]]), null));
	}

	public function testReachingTheSyncLimitWarnsAndStillSavesTheBatch(): void {
		$batch = [];
		for ($i = 0; $i < ReferencedCalculationRefresher::SYNC_LIMIT; $i++) {
			$batch[] = $this->referrer('case-'.$i);
		}
		$this->rows->method('findAllInRegisterSchemaTable')->willReturn($batch);
		$this->logger->expects($this->once())->method('warning')->with(
			$this->stringContains('more objects point at type-1 than one save refreshes'),
			['register' => 'zaken', 'schema' => 'case']
		);

		$this->assertSame(ReferencedCalculationRefresher::SYNC_LIMIT, $this->refresher()->refresh($this->caseType(['startableFlows' => [1]]), null));
	}

	/**
	 * REQ-RRD-002: a set past the limit becomes one recorded recompute run over every referrer, nothing re-saved in the request.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public function testReachingTheSyncLimitQueuesOneRecordedRun(): void {
		$batch = [];
		for ($i = 0; $i < ReferencedCalculationRefresher::SYNC_LIMIT; $i++) {
			$batch[] = $this->referrer('case-'.$i);
		}
		$this->rows->method('findAllInRegisterSchemaTable')->willReturn($batch);
		$this->objects->expects($this->never())->method('saveObject');
		$this->logger->expects($this->never())->method('warning');
		$queue = $this->createMock(\OCA\OpenRegister\Kernel\Contracts\CalculationRecomputeQueueInterface::class);
		$queue->expects($this->once())->method('queue')->with(
			$this->callback(
				static fn (array $argument): bool => $argument['filters'] === ['caseType' => 'type-1']
					&& $argument['ids'] === null
					&& $argument['actor'] === null
					&& $argument['dryRun'] === false
			)
		);

		$this->assertSame(0, $this->refresher($queue)->refresh($this->caseType(['startableFlows' => [1]]), null));
	}

	/**
	 * REQ-RRD-002: ten quick edits of one parent make one run; a run still pending for it is not added again.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public function testRunsAreDedupedPerParent(): void {
		$batch = [];
		for ($i = 0; $i < ReferencedCalculationRefresher::SYNC_LIMIT; $i++) {
			$batch[] = $this->referrer('case-'.$i);
		}
		$this->rows->method('findAllInRegisterSchemaTable')->willReturn($batch);
		$queued = [];
		$jobList = $this->createMock(\OCP\BackgroundJob\IJobList::class);
		$jobList->method('has')->willReturnCallback(
			static function (string $job, array $argument) use (&$queued): bool {
				return in_array($argument, $queued, true);
			}
		);
		$jobList->method('add')->willReturnCallback(
			static function (string $job, array $argument) use (&$queued): void {
				$queued[] = $argument;
			}
		);
		$refresher = $this->refresher(new \OCA\OpenRegister\BackgroundJob\CalculationRecomputeQueue($jobList));
		for ($edit = 0; $edit < 10; $edit++) {
			$refresher->refresh($this->caseType(['startableFlows' => [$edit]]), null);
		}

		$this->assertCount(1, $queued);
	}

	public function testNestedRefreshesStopAtTheDepthLimit(): void {
		$refresher = $this->refresher();
		$depthsReached = [];
		$this->rows->method('findAllInRegisterSchemaTable')->willReturn([$this->referrer('case-1')]);
		$this->objects->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true) use ($refresher, &$depthsReached): ObjectEntity {
				// A save that changes a read field again triggers the next level.
				$depthsReached[] = $refresher->refresh($this->caseType(['startableFlows' => [count($depthsReached)]]), null);
				return new ObjectEntity();
			}
		);

		$this->assertSame(1, $refresher->refresh($this->caseType(['startableFlows' => [9]]), null));
		// Level 2 saves once (its nested call returns 0 at the limit), level 3 is refused.
		$this->assertSame([0, 1], $depthsReached);
	}

	/**
	 * #5141: a cascade (a re-save whose own referrers read what changed) is queued, not re-saved in the user's request.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-a-referenced-change-refreshes-the-materialised-values-that-read-it
	 */
	public function testACascadeIsQueuedInsteadOfResavedInline(): void {
		$queue = $this->createMock(originalClassName: \OCA\OpenRegister\Kernel\Contracts\CalculationRecomputeQueueInterface::class);
		$queue->expects($this->once())->method('queue')->with(
			$this->callback(
				callback: static fn (array $argument): bool => $argument['filters'] === ['caseType' => 'type-1'] && $argument['dryRun'] === false
			)
		);
		$refresher = $this->refresher(queue: $queue);
		$nested    = [];
		$this->rows->method('findAllInRegisterSchemaTable')->willReturn([$this->referrer(uuid: 'case-1')]);
		$this->objects->expects($this->once())->method('saveObject')->willReturnCallback(
			function () use ($refresher, &$nested): ObjectEntity {
				$nested[] = $refresher->refresh(updated: $this->caseType(data: ['startableFlows' => [count($nested)]]), old: null);
				return new ObjectEntity();
			}
		);

		$this->assertSame(expected: 1, actual: $refresher->refresh(updated: $this->caseType(data: ['startableFlows' => [9]]), old: null));
		// The first level re-saves one case inline; the cascade it starts re-saves nothing and queues one run.
		$this->assertSame(expected: [0], actual: $nested);
	}//end testACascadeIsQueuedInsteadOfResavedInline()

	/**
	 * #5141: a small set below the limit is still re-saved in the request, with nothing queued.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-a-referenced-change-refreshes-the-materialised-values-that-read-it
	 */
	public function testASetBelowTheLimitIsResavedInlineWithAQueue(): void {
		$below = (ReferencedCalculationRefresher::SYNC_LIMIT - 1);
		$batch = [];
		for ($i = 0; $i < $below; $i++) {
			$batch[] = $this->referrer(uuid: 'case-'.$i);
		}

		$this->rows->method('findAllInRegisterSchemaTable')->willReturn($batch);
		$this->objects->expects($this->exactly(count: $below))->method('saveObject')->willReturn(new ObjectEntity());
		$queue = $this->createMock(originalClassName: \OCA\OpenRegister\Kernel\Contracts\CalculationRecomputeQueueInterface::class);
		$queue->expects($this->never())->method('queue');

		$saved = $this->refresher(queue: $queue)->refresh(updated: $this->caseType(data: ['startableFlows' => [1]]), old: null);
		$this->assertSame(expected: $below, actual: $saved);
	}//end testASetBelowTheLimitIsResavedInlineWithAQueue()

	/**
	 * #5141: the inline limit stays small, because every re-save runs webhooks and flow triggers in the user's request.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-a-referenced-change-refreshes-the-materialised-values-that-read-it
	 */
	public function testTheInlineLimitIsSmall(): void {
		$this->assertLessThanOrEqual(expected: 25, actual: ReferencedCalculationRefresher::SYNC_LIMIT);
	}//end testTheInlineLimitIsSmall()

	public function testDependenciesIgnoreSchemasWithoutReferences(): void {
		$schema = new Schema();
		$schema->setConfiguration(['x-openregister-references' => 'not-a-list']);

		$this->assertSame([], $this->refresher()->dependencies($schema, $this->caseTypeSchema()));
	}

	public function testDependenciesMatchTheTargetBySlugIdOrUuid(): void {
		$refresher = $this->refresher();
		$target = $this->caseTypeSchema();

		foreach (['CASETYPE', '1', 'ct-uuid'] as $name) {
			$schema = $this->caseSchema(references: ['caseType' => ['schema' => $name, 'mode' => 'relatedObject', 'field' => 'caseType']]);
			$this->assertSame(['caseType' => ['startableFlows']], $refresher->dependencies($schema, $target), $name);
		}
	}

	public function testDependenciesSkipReferencesThatDoNotPointAtTheTarget(): void {
		$refresher = $this->refresher();
		$target = $this->caseTypeSchema();
		$refusals = [
			'other schema' => ['caseType' => ['schema' => 'person', 'mode' => 'relatedObject', 'field' => 'caseType']],
			'wrong mode' => ['caseType' => ['schema' => 'caseType', 'mode' => 'inverse', 'field' => 'caseType']],
			'no field' => ['caseType' => ['schema' => 'caseType', 'mode' => 'relatedObject', 'field' => 5]],
			'spec not a list' => ['caseType' => 'caseType'],
		];

		foreach ($refusals as $label => $references) {
			$this->assertSame([], $refresher->dependencies($this->caseSchema(references: $references), $target), $label);
		}
	}

	public function testDependenciesOnlyReadMaterialisedEnabledCalculations(): void {
		$refresher = $this->refresher();
		$target = $this->caseTypeSchema();
		$expression = ['prop' => '@ref.caseType.startableFlows'];

		$this->assertSame([], $refresher->dependencies($this->caseSchema(calculation: ['expression' => $expression]), $target));
		$this->assertSame([], $refresher->dependencies($this->caseSchema(calculation: ['materialise' => true, 'enabled' => false, 'expression' => $expression]), $target));
		$this->assertSame([], $refresher->dependencies($this->caseSchema(calculation: ['materialise' => true, 'expression' => ['prop' => '@ref.other.x']]), $target));
	}

	public function testDependenciesToleratesNonListAnnotationAndProperties(): void {
		$schema = new Schema();
		$schema->setConfiguration([
			'x-openregister-references' => ['caseType' => ['schema' => 'caseType', 'mode' => 'relatedObject', 'field' => 'caseType']],
			'x-openregister-calculations' => 'broken',
		]);

		$this->assertSame([], $this->refresher()->dependencies($schema, $this->caseTypeSchema()));
	}

	public function testOnlyDependentsReadingAChangedFieldAreReSaved(): void {
		$second = $this->caseSchema(
			references: ['caseType' => ['schema' => 'caseType', 'mode' => 'relatedObject', 'field' => 'kind']],
			calculation: ['materialise' => true, 'expression' => ['prop' => '@ref.caseType.title']]
		);
		$second->setId(3);
		$second->setSlug('appeal');
		$this->schemaById['3'] = $second;
		$this->registers = $this->createMock(RegisterMapperInterface::class);
		$register = new Register();
		$register->setId(8);
		$register->setSchemas([2, 3]);
		$this->registers->method('find')->willReturn($register);
		$this->rows->expects($this->once())->method('findAllInRegisterSchemaTable')
			->with(
				$this->callback(static fn (RegisterSchema $t): bool => $t->register === $register && $t->schema->getSlug() === 'case'),
				new ListQuery(ReferencedCalculationRefresher::SYNC_LIMIT, null, ['caseType' => 'type-1'])
			)
			->willReturn([]);

		$this->refresher()->refresh($this->caseType(['title' => 'same', 'startableFlows' => [1]]), $this->caseType(['title' => 'same']));
	}
}
