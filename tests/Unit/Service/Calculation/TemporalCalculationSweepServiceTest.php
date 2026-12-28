<?php

/**
 * Unit tests for {@see \OCA\OpenRegister\Service\Calculation\TemporalCalculationSweepService}.
 *
 * Uses the REAL CalculationEvaluator + CalculationPayloadBuilder (with a
 * mocked pack reference) against the actual DSAR escalationTier / breachedAt
 * expression shapes, so the sweep's recompute matches what the save-time
 * listener will persist. Covers: now-free schemas skipped entirely, terminal
 * lifecycle states left alone, unchanged recomputations producing no write,
 * a tier crossing producing exactly one write through the normal write path,
 * and the temporal-expression detector (operator + literal forms).
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Calculation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/dsar-escalation-and-dpia/specs/dsar-deadline-escalation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Calculation\AggregateReferenceResolver;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluator;
use OCA\OpenRegister\Service\Calculation\CalculationPayloadBuilder;
use OCA\OpenRegister\Service\Calculation\ReferenceResolver;
use OCA\OpenRegister\Service\Calculation\TemporalCalculationSweepService;
use OCA\OpenRegister\Service\Calculation\TemporalSweep\CalculationRecomputer;
use OCA\OpenRegister\Service\Calculation\TemporalSweep\LifecycleTerminals;
use OCA\OpenRegister\Service\Calculation\TemporalSweep\TemporalCalculations;
use OCA\OpenRegister\Service\Calculation\TemporalSweep\TemporalObjectRefresher;
use OCA\OpenRegister\Service\Calculation\TemporalSweep\TemporalSchemaScan;
use OCA\OpenRegister\Service\Calculation\TemporalSweep\TemporalSchemaSweeper;
use OCA\OpenRegister\Service\Calculation\TemporalSweep\TemporalSweepCursor;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Search\Service\Search\PlaceholderResolver;
use OCP\IAppConfig;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * TemporalCalculationSweepServiceTest.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The sweep composes many
 *   shipped collaborators; its test wires the same surface.
 */
class TemporalCalculationSweepServiceTest extends TestCase {

	private SchemaMapper&MockObject $schemaMapper;

	private RegisterMapper&MockObject $registerMapper;

	private MagicMapper&MockObject $objectMapper;

	private ObjectService&MockObject $objectService;

	private CalculationEvaluator $evaluator;

	private CalculationPayloadBuilder $payloadBuilder;

	private TemporalCalculationSweepService $service;

	/**
	 * App-config values the sweep cursor stored.
	 *
	 * @var array<string, string>
	 */
	private array $stored = [];

	protected function setUp(): void {
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->registerMapper = $this->createMock(RegisterMapper::class);
		$this->objectMapper = $this->createMock(MagicMapper::class);
		$this->objectService = $this->createMock(ObjectService::class);

		$this->evaluator = new CalculationEvaluator(
			placeholders: new PlaceholderResolver($this->createMock(IUserSession::class))
		);

		// The pack reference resolves to the seeded default tiers (-7 / -2 / 0).
		$references = $this->createMock(ReferenceResolver::class);
		$references->method('resolveReferences')->willReturn(
			[
				'refs' => [
					'pack' => [
						'escalationTiers' => [
							['tier' => 'reminder', 'offsetDays' => -7],
							['tier' => 'escalation', 'offsetDays' => -2],
							['tier' => 'breach', 'offsetDays' => 0],
						],
					],
				],
				'unresolved' => [],
			]
		);

		$this->payloadBuilder = new CalculationPayloadBuilder(
			references: $references,
			aggregates: $this->createMock(AggregateReferenceResolver::class),
		);

		$logger = $this->createMock(LoggerInterface::class);
		$this->service = new TemporalCalculationSweepService(
			scan: new TemporalSchemaScan(catalog: new \OCA\OpenRegister\Db\SchemaCatalog(registers: $this->registerMapper, schemas: $this->schemaMapper, tables: $this->createMock(\OCA\OpenRegister\Db\MagicMapperInterface::class)), logger: $logger),
			calculations: new TemporalCalculations(),
			sweeper: new TemporalSchemaSweeper(
				terminals: new LifecycleTerminals(),
				refresher: new TemporalObjectRefresher(
					recomputer: new CalculationRecomputer(evaluator: $this->evaluator, payloadBuilder: $this->payloadBuilder, logger: $logger),
					objectService: $this->objectService,
					logger: $logger,
					types: new \OCA\OpenRegister\Service\Object\SchemaTypeConverter()
				),
				logger: $logger
			),
			objectMapper: $this->objectMapper,
			cursor: $this->cursor(),
		);

	}//end setUp()

	/**
	 * Schemas without `now`-dependent materialised calculations are skipped
	 * entirely (no object enumeration, no writes).
	 *
	 * @return void
	 */
	public function testNowFreeSchemasAreSkipped(): void {
		$schema = $this->schema(
			calculations: [
				'total' => [
					'type' => 'number',
					'materialise' => true,
					'expression' => [
						'+' => [
							['prop' => 'a'],
							['prop' => 'b'],
						],
					],
				],
			]
		);
		$this->schemaMapper->method('findAll')->willReturn([$schema]);
		$this->registerMapper->method('findAll')->willReturn([$this->register()]);

		$this->objectMapper->expects($this->never())->method('findAllInRegisterSchemaTable');
		$this->objectService->expects($this->never())->method('saveObject');

		$summary = $this->service->runSweep();

		$this->assertSame(1, $summary['schemasScanned']);
		$this->assertSame(0, $summary['temporalSchemas']);

	}//end testNowFreeSchemasAreSkipped()

	/**
	 * A tier crossing rewrites the object exactly once through the normal
	 * write path; terminal cases and unchanged cases produce no write.
	 *
	 * @return void
	 * @spec openspec/specs/dsar-deadline-escalation/spec.md#scenario-untouched-case-crosses-the-reminder-tier
	 */
	public function testSweepRewritesOnlyChangedNonTerminalObjects(): void {
		$schema = $this->dsarSchema();
		$this->schemaMapper->method('findAll')->willReturn([$schema]);
		$this->registerMapper->method('findAll')->willReturn([$this->register()]);

		// Case A: open case 5 days before its deadline whose stored tier is
		// stale (on-track) — the sweep must detect reminder and rewrite.
		$crossing = $this->caseObject(
			uuid: 'case-crossing',
			status: 'in-progress',
			dueInDays: 5,
			storedTier: 'on-track',
			storedDaysRemaining: 12
		);

		// Case B: terminal case long past its deadline — left alone.
		$terminal = $this->caseObject(
			uuid: 'case-terminal',
			status: 'fulfilled',
			dueInDays: -30,
			storedTier: 'on-track',
			storedDaysRemaining: 12
		);

		// Case C: open case whose stored values already match the recompute —
		// no write, no duplicate notification.
		$unchangedData = $this->recomputedData(
			$this->caseObject(
				uuid: 'case-unchanged',
				status: 'in-progress',
				dueInDays: 5,
				storedTier: 'on-track',
				storedDaysRemaining: 12
			),
			$schema
		);
		$unchanged = new ObjectEntity();
		$unchanged->setUuid('case-unchanged');
		$unchanged->setRegister('7');
		$unchanged->setSchema('12');
		$unchanged->setObject($unchangedData);

		$this->objectMapper->method('findAllInRegisterSchemaTable')->willReturn(
			[
				$crossing,
				$terminal,
				$unchanged,
			]
		);

		$savedUuids = [];
		$this->objectService->method('saveObject')->willReturnCallback(
			static function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true) use (&$savedUuids) {
				$uuid = $options->uuid;
				$savedUuids[] = (string)$uuid;
				return new ObjectEntity();
			}
		);

		$summary = $this->service->runSweep();

		$this->assertSame(['case-crossing'], $savedUuids);
		$this->assertSame(1, $summary['temporalSchemas']);
		// The terminal case is never evaluated; the two open cases are.
		$this->assertSame(2, $summary['objectsEvaluated']);
		$this->assertSame(1, $summary['objectsRewritten']);
		$this->assertSame(0, $summary['errors']);

	}//end testSweepRewritesOnlyChangedNonTerminalObjects()

	/**
	 * A number read back as a float (`5.0`) equals the recomputed int (`5`):
	 * no rewrite, so no second boundary notification.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/dsar-escalation-and-dpia/tasks.md#1-temporal-re-evaluation-sweep-deadline-escalation
	 */
	public function testAFloatReadBackEqualToTheRecomputedIntIsNoChange(): void {
		$schema = $this->dsarSchema();
		$this->schemaMapper->method('findAll')->willReturn([$schema]);
		$this->registerMapper->method('findAll')->willReturn([$this->register()]);

		$data = $this->recomputedData(
			$this->caseObject(uuid: 'case-float', status: 'in-progress', dueInDays: -3, storedTier: 'escalation', storedDaysRemaining: -1),
			$schema
		);
		$this->assertIsInt($data['daysRemaining']);
		$data['daysRemaining'] = (float)$data['daysRemaining'];
		$stored = new ObjectEntity();
		$stored->setUuid('case-float');
		$stored->setRegister('7');
		$stored->setSchema('12');
		$stored->setObject($data);
		$this->objectMapper->method('findAllInRegisterSchemaTable')->willReturn([$stored]);

		$this->objectService->expects($this->never())->method('saveObject');

		$summary = $this->service->runSweep();

		$this->assertSame(1, $summary['objectsEvaluated']);
		$this->assertSame(0, $summary['objectsRewritten']);
	}//end testAFloatReadBackEqualToTheRecomputedIntIsNoChange()

	/**
	 * The sweep re-saves a row whose `type: string` property the read decoded
	 * with the stored JSON string, so validation does not refuse it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public function testTheSweepRestoresDecodedStringTypedValues(): void {
		$schema = $this->dsarSchema();
		$this->schemaMapper->method('findAll')->willReturn([$schema]);
		$this->registerMapper->method('findAll')->willReturn([$this->register()]);

		$crossing = $this->caseObject(uuid: 'case-crossing', status: 'in-progress', dueInDays: 5, storedTier: 'on-track', storedDaysRemaining: 12);
		$crossing->setObject([...$crossing->getObject(), 'subjectId' => ['bsn' => '999994001']]);
		$this->objectMapper->method('findAllInRegisterSchemaTable')->willReturn([$crossing]);

		$saved = [];
		$this->objectService->method('saveObject')->willReturnCallback(
			static function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true) use (&$saved) {
				$saved[] = $object;
				return new ObjectEntity();
			}
		);

		$this->service->runSweep();

		$this->assertSame('{"bsn":"999994001"}', $saved[0]['subjectId']);
	}//end testTheSweepRestoresDecodedStringTypedValues()

	/**
	 * The recompute produces the tier the write path will persist — including
	 * the declarative write-once breachedAt stamp on a breach crossing.
	 *
	 * @return void
	 * @spec openspec/specs/dsar-deadline-escalation/spec.md#scenario-breach-notifies-handler-and-privacy-officer
	 */
	public function testRecomputeMatrixIncludingBreachStamp(): void {
		$schema = $this->dsarSchema();

		// 5 days before the deadline → reminder tier, no breach stamp.
		$reminder = $this->recomputedData(
			$this->caseObject(uuid: 'c1', status: 'in-progress', dueInDays: 5, storedTier: 'on-track', storedDaysRemaining: 12),
			$schema
		);
		$this->assertSame('reminder', $reminder['escalationTier']);
		$this->assertArrayNotHasKey('breachedAt', $reminder);

		// 3 days past the deadline → breached + a fresh write-once stamp.
		$breached = $this->recomputedData(
			$this->caseObject(uuid: 'c2', status: 'in-progress', dueInDays: -3, storedTier: 'escalation', storedDaysRemaining: -1),
			$schema
		);
		$this->assertSame('breached', $breached['escalationTier']);
		$this->assertNotEmpty($breached['breachedAt']);

		// Already-breached case keeps its ORIGINAL stamp (write-once).
		$already = $this->caseObject(uuid: 'c3', status: 'in-progress', dueInDays: -10, storedTier: 'breached', storedDaysRemaining: -10);
		$data = $already->getObject();
		$data['breachedAt'] = '2026-06-01T00:00:00+00:00';
		$already->setObject($data);
		$rebreached = $this->recomputedData($already, $schema);
		$this->assertSame('2026-06-01T00:00:00+00:00', $rebreached['breachedAt']);

	}//end testRecomputeMatrixIncludingBreachStamp()

	/**
	 * The temporal detector recognises both the `{"now": []}` operator and
	 * the literal `"now"` argument, and rejects clock-free expressions.
	 *
	 * @return void
	 */
	public function testTemporalExpressionDetection(): void {
		$this->assertTrue(
			$this->service->hasTemporalCalculation(
				calculations: [
					'a' => ['expression' => ['diffDays' => [['prop' => 'dueAt'], ['now' => []]]]],
				]
			)
		);
		$this->assertTrue(
			$this->service->hasTemporalCalculation(
				calculations: [
					'a' => [
						'expression' => [
							'dateDiff' => [
								'from' => 'now',
								'to' => '@self.dueDate',
								'unit' => 'days',
							],
						],
					],
				]
			)
		);
		$this->assertFalse(
			$this->service->hasTemporalCalculation(
				calculations: [
					'a' => ['expression' => ['+' => [['prop' => 'x'], 1]]],
				]
			)
		);

	}//end testTemporalExpressionDetection()

	/**
	 * A table larger than one run's page budget stops there and stores where.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/temporal-sweep-paged/specs/dsar-deadline-escalation/spec.md
	 */
	public function testALargeTableStopsAtThePageBudgetAndStoresTheCursor(): void {
		$this->schemaMapper->method('findAll')->willReturn([$this->dsarSchema()]);
		$this->registerMapper->method('findAll')->willReturn([$this->register()]);
		$closed = $this->caseObject(uuid: 'case-closed', status: 'closed', dueInDays: -30, storedTier: 'on-track', storedDaysRemaining: 12);
		$offsets = [];
		$this->objectMapper->method('findAllInRegisterSchemaTable')->willReturnCallback(
			static function ($table, $listing) use ($closed, &$offsets): array {
				$offsets[] = $listing->offset;
				return array_fill(0, (int)$listing->limitOrNull(), $closed);
			}
		);

		$summary = $this->service->runSweep();

		$this->assertCount(TemporalCalculationSweepService::PAGES_PER_RUN, $offsets);
		$this->assertSame(0, $offsets[0]);
		$this->assertSame('12:' . (TemporalCalculationSweepService::PAGES_PER_RUN * TemporalSchemaSweeper::PAGE_SIZE), $this->stored[TemporalSweepCursor::CONFIG_KEY]);
		$this->assertSame(0, $summary['errors']);

	}//end testALargeTableStopsAtThePageBudgetAndStoresTheCursor()

	/**
	 * The next run starts at the stored offset and clears the cursor once the table is done.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/temporal-sweep-paged/specs/dsar-deadline-escalation/spec.md
	 */
	public function testTheNextRunContinuesWhereTheLastStopped(): void {
		$this->schemaMapper->method('findAll')->willReturn([$this->dsarSchema()]);
		$this->registerMapper->method('findAll')->willReturn([$this->register()]);
		$this->stored[TemporalSweepCursor::CONFIG_KEY] = '12:10000';
		$crossing = $this->caseObject(uuid: 'case-crossing', status: 'in-progress', dueInDays: 5, storedTier: 'on-track', storedDaysRemaining: 12);
		$offsets = [];
		$this->objectMapper->method('findAllInRegisterSchemaTable')->willReturnCallback(
			static function ($table, $listing) use ($crossing, &$offsets): array {
				$offsets[] = $listing->offset;
				return [$crossing];
			}
		);
		$this->objectService->method('saveObject')->willReturn(new ObjectEntity());

		$summary = $this->service->runSweep();

		$this->assertSame([10000], $offsets);
		$this->assertSame(1, $summary['objectsRewritten']);
		$this->assertArrayNotHasKey(TemporalSweepCursor::CONFIG_KEY, $this->stored);

	}//end testTheNextRunContinuesWhereTheLastStopped()

	/**
	 * A sweep cursor kept in memory instead of app config.
	 *
	 * @return TemporalSweepCursor
	 */
	private function cursor(): TemporalSweepCursor {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->stored[$key] ?? $default)
		);
		$config->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->stored[$key] = $value;
				return true;
			}
		);
		$config->method('deleteKey')->willReturnCallback(
			function (string $app, string $key): void {
				unset($this->stored[$key]);
			}
		);

		return new TemporalSweepCursor(appConfig: $config);

	}//end cursor()

	/**
	 * Recompute an object's materialised calculations exactly like the sweep
	 * (shared payload builder + real evaluator), returning the resulting data.
	 *
	 * @param ObjectEntity $object The case entity.
	 * @param Schema $schema The DSAR schema.
	 *
	 * @return array<string, mixed> The recomputed data map.
	 */
	private function recomputedData(ObjectEntity $object, Schema $schema): array {
		$payload = $this->payloadBuilder->build(object: $object, schema: $schema);
		$config = ($schema->getConfiguration() ?? []);
		foreach (($config['x-openregister-calculations'] ?? []) as $name => $spec) {
			$value = $this->evaluator->evaluate($payload, $spec['expression']);
			if ($value instanceof \DateTimeInterface) {
				$value = $value->format(DATE_ATOM);
			}

			if ($value !== null) {
				$payload[(string)$name] = $value;
			}
		}

		return $this->payloadBuilder->stripSyntheticKeys(data: $payload);
	}//end recomputedData()

	/**
	 * Build a DSAR-like case entity.
	 *
	 * @param string $uuid The case uuid.
	 * @param string $status The lifecycle state.
	 * @param int $dueInDays Days until (negative: past) the deadline.
	 * @param string $storedTier The stale stored escalationTier.
	 * @param int $storedDaysRemaining The stale stored daysRemaining.
	 *
	 * @return ObjectEntity
	 */
	private function caseObject(string $uuid, string $status, int $dueInDays, string $storedTier, int $storedDaysRemaining): ObjectEntity {
		$dueAt = (new \DateTimeImmutable())->modify(sprintf('%+d days', $dueInDays))->modify('+1 hour');

		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setRegister('7');
		$object->setSchema('12');
		$object->setObject(
			[
				'subjectId' => 'subject@example.org',
				'status' => $status,
				'receivedAt' => '2026-06-01T09:00:00+00:00',
				'dueAt' => $dueAt->format(DATE_ATOM),
				'daysRemaining' => $storedDaysRemaining,
				'isOverdue' => ($storedDaysRemaining < 0),
				'escalationTier' => $storedTier,
			]
		);

		return $object;
	}//end caseObject()

	/**
	 * A schema mirroring the DSAR register's temporal calculations
	 * (daysRemaining / isOverdue / escalationTier / breachedAt) + lifecycle.
	 *
	 * @return Schema
	 */
	private function dsarSchema(): Schema {
		$registerJson = (string)file_get_contents(
			__DIR__ . '/../../../../lib/Settings/data_subject_request_register.json'
		);
		$register = json_decode($registerJson, true);
		$declared = $register['components']['schemas']['dataSubjectRequest'];

		return $this->schema(
			calculations: $declared['x-openregister-calculations'],
			lifecycle: $declared['x-openregister-lifecycle'],
			references: $declared['x-openregister-references']
		);

	}//end dsarSchema()

	/**
	 * Build a schema entity with the given annotation blocks.
	 *
	 * @param array<string, mixed> $calculations The calculations block.
	 * @param array<string, mixed>|null $lifecycle Optional lifecycle block.
	 * @param array<string, mixed>|null $references Optional references block.
	 *
	 * @return Schema
	 */
	private function schema(array $calculations, ?array $lifecycle = null, ?array $references = null): Schema {
		$configuration = ['x-openregister-calculations' => $calculations];
		if ($lifecycle !== null) {
			$configuration['x-openregister-lifecycle'] = $lifecycle;
		}

		if ($references !== null) {
			$configuration['x-openregister-references'] = $references;
		}

		$schema = new Schema();
		$schema->setId(12);
		$schema->setSlug('dataSubjectRequest');
		$schema->setUuid('uuid-12');
		$schema->setProperties(
			[
				'subjectId' => ['type' => 'string'],
				'status' => [
					'type' => 'string',
					'enum' => [
						'received',
						'verifying',
						'in-progress',
						'fulfilled',
						'refused',
						'closed',
					],
				],
				'receivedAt' => [
					'type' => 'string',
					'format' => 'date-time',
				],
				'dueAt' => [
					'type' => 'string',
					'format' => 'date-time',
				],
				'breachedAt' => [
					'type' => 'string',
					'format' => 'date-time',
				],
			]
		);
		$schema->setConfiguration($configuration);

		return $schema;
	}//end schema()

	/**
	 * Build the owning register (schemas: [12]).
	 *
	 * @return Register
	 */
	private function register(): Register {
		$register = new Register();
		$register->setId(7);
		$register->setSlug('data-subject-requests');
		$register->setSchemas([12]);

		return $register;
	}//end register()
}//end class
