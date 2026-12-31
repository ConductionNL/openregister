<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Quality;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Search\Service\Quality\DismissedPairStore;
use OCA\OpenRegister\Search\Service\Quality\DuplicateDetectionService;
use OCA\OpenRegister\Search\Service\Quality\SimilarityCalculator;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Search\Service\Quality\DedupRun;

class DuplicateDetectionServiceTest extends TestCase {
	/** @var ObjectService&MockObject */
	private $objectService;

	/** @var SchemaMapper&MockObject */
	private $schemaMapper;

	private $registerMapper;

	/**
	 * Dismissed pairs. Answers "none" throughout this class, so every pair the
	 * scorer finds is offered: the exclusion itself is asserted in
	 * DuplicateDismissalExclusionTest, where both sides can be controlled.
	 *
	 * @var DismissedPairStore&MockObject
	 */
	private $dismissals;

	private DuplicateDetectionService $service;

	protected function setUp(): void {
		$this->objectService = $this->createMock(ObjectService::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->registerMapper = $this->createMock(RegisterMapper::class);
		$this->dismissals = $this->createMock(DismissedPairStore::class);
		$this->dismissals->method('activeFor')->willReturn([]);
		$this->service = new DuplicateDetectionService(
			new \OCA\OpenRegister\Search\Service\Quality\DedupRunSources(objects: $this->objectService, schemaLookup: \OCA\OpenRegister\Service\RegisterScopedSchemaResolvers::over(registerMapper: $this->registerMapper, schemaMapper: $this->schemaMapper), dismissals: $this->dismissals),
			new \OCA\OpenRegister\Search\Service\Quality\DedupScoringSources(new \OCA\OpenRegister\Db\SchemaCatalog(registers: $this->registerMapper, schemas: $this->schemaMapper, tables: $this->createMock(\OCA\OpenRegister\Db\MagicMapperInterface::class)), new SimilarityCalculator()),
			new \OCA\OpenRegister\Search\Service\Quality\DedupTextSources(groups: $this->createMock(\OCA\OpenRegister\Search\Service\Quality\TextGroupFinder::class)),
			$this->createMock(LoggerInterface::class)
		);
	}

	/**
	 * Stub the register-scoped resolution path the annotation lookup now takes.
	 *
	 * The annotation is no longer read via a GLOBAL SchemaMapper::find(): the
	 * register named in the route is the boundary, so the schema ref is matched
	 * only among the ids that register carries (SchemaMapper::findInIds()).
	 *
	 * @param mixed $schema The schema the scoped lookup should resolve to.
	 *
	 * @return void
	 */
	private function stubScopedSchema($schema): void {
		$register = new Register();
		$register->setId(1);
		$register->setSlug('reg');
		$register->setSchemas([1]);

		$this->registerMapper->method('find')->willReturn($register);
		$this->schemaMapper->method('findInIds')->willReturn($schema);
	}//end stubScopedSchema()

	/**
	 * Build an ObjectEntity carrying the given uuid + payload.
	 *
	 * @param string $uuid Object uuid.
	 * @param array<string, mixed> $payload Object data.
	 *
	 * @return ObjectEntity
	 */
	private function makeObject(string $uuid, array $payload): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setObject($payload);

		return $object;
	}

	/**
	 * @spec openspec/specs/duplicate-detection/spec.md#scenario-near-duplicate-pair-is-flagged
	 */
	public function testFindsNearDuplicatePair(): void {
		$a = $this->makeObject('a', ['name' => 'Acme BV', 'email' => 'info@acme.test']);
		$b = $this->makeObject('b', ['name' => 'ACME  bv', 'email' => 'info@acme.test']);
		$c = $this->makeObject('c', ['name' => 'Globex', 'email' => 'hi@globex.test']);

		$this->objectService->method('findAll')->willReturn([$a, $b, $c]);

		$rules = [
			['field' => 'email', 'method' => 'exact', 'weight' => 0.5],
			['field' => 'name', 'method' => 'normalized', 'weight' => 0.5],
		];

		$pairs = $this->service->findDuplicates(request: new DedupRun(register: 1, schema: 1, matchRules: $rules, threshold: 0.85));

		$this->assertCount(1, $pairs);
		$this->assertSame(1.0, $pairs[0]['score']);
		$matched = [$pairs[0]['objectA'], $pairs[0]['objectB']];
		sort($matched);
		$this->assertSame(['a', 'b'], $matched);
		$this->assertContains('email', $pairs[0]['matchedOn']);
		$this->assertContains('name', $pairs[0]['matchedOn']);
	}

	/**
	 * Pairs of differing strength come back strongest first, each naming both objects, its score and the matched fields.
	 *
	 * @spec openspec/specs/mdm-quality-api/spec.md#scenario-candidate-pairs-highest-score-first
	 */
	public function testCandidatePairsHighestScoreFirst(): void {
		$this->objectService->method('findAll')->willReturn(
			[
				$this->makeObject('a', ['name' => 'Acme', 'email' => 'x@acme.test']),
				$this->makeObject('c', ['name' => 'Acme', 'email' => 'other@acme.test']),
				$this->makeObject('d', ['name' => 'Zeta', 'email' => 'x@acme.test']),
				$this->makeObject('b', ['name' => 'Acme', 'email' => 'x@acme.test']),
			]
		);

		$rules = [
			['field' => 'email', 'method' => 'exact', 'weight' => 0.6],
			['field' => 'name', 'method' => 'normalized', 'weight' => 0.4],
		];

		$pairs = $this->service->findDuplicates(request: new DedupRun(register: 1, schema: 1, matchRules: $rules, threshold: 0.3));

		$scores = array_column($pairs, 'score');
		$sorted = $scores;
		rsort($sorted);
		$this->assertSame($sorted, $scores, 'descending similarity score');
		$this->assertGreaterThan(end($scores), $scores[0], 'the pairs differ in strength');
		$this->assertSame(1.0, $scores[0]);
		$strongest = [$pairs[0]['objectA'], $pairs[0]['objectB']];
		sort($strongest);
		$this->assertSame(['a', 'b'], $strongest, 'the identical pair leads');
		foreach ($pairs as $pair) {
			$this->assertNotSame('', (string)$pair['objectA']);
			$this->assertNotSame('', (string)$pair['objectB']);
			$this->assertIsArray($pair['matchedOn']);
			$this->assertNotSame([], $pair['matchedOn']);
		}
	}

	public function testBelowThresholdReturnsEmpty(): void {
		$a = $this->makeObject('a', ['name' => 'Acme', 'email' => 'a@x.test']);
		$b = $this->makeObject('b', ['name' => 'Globex', 'email' => 'b@y.test']);

		$this->objectService->method('findAll')->willReturn([$a, $b]);

		$rules = [
			['field' => 'email', 'method' => 'exact'],
			['field' => 'name', 'method' => 'normalized'],
		];

		$this->assertSame([], $this->service->findDuplicates(request: new DedupRun(register: 1, schema: 1, matchRules: $rules, threshold: 0.85)));
	}

	/**
	 * The candidate set is the caller's own: one read of the register and schema, with RBAC and multitenancy left on.
	 *
	 * @spec openspec/specs/mdm-quality-api/spec.md#scenario-authenticated-caller-sees-only-authorised-data
	 */
	public function testCandidatesAreLoadedWithTheCallersRbacAndTenantScope(): void {
		$calls = [];
		$this->objectService->method('findAll')->willReturnCallback(
			static function (array $config, bool $rbac = true, bool $multitenancy = true) use (&$calls): array {
				$calls[] = [$config['filters'], $rbac, $multitenancy];
				return [];
			}
		);

		$rules = [['field' => 'name', 'method' => 'exact']];
		$this->service->findDuplicates(request: new DedupRun(register: 3, schema: 4, matchRules: $rules, threshold: 0.85));

		$this->assertSame([[['register' => 3, 'schema' => 4], true, true]], $calls);
	}

	/**
	 * @spec openspec/specs/duplicate-detection/spec.md#scenario-fewer-than-two-candidates-returns-empty
	 */
	public function testEmptyWhenTheSchemaHoldsNoObjects(): void {
		$this->objectService->method('findAll')->willReturn([]);
		$rules = [['field' => 'name', 'method' => 'exact']];
		$this->assertSame([], $this->service->findDuplicates(request: new DedupRun(register: 1, schema: 1, matchRules: $rules, threshold: 0.85)));
	}

	/**
	 * @spec openspec/specs/duplicate-detection/spec.md#scenario-fewer-than-two-candidates-returns-empty
	 */
	public function testEmptyWhenFewerThanTwoObjects(): void {
		$this->objectService->method('findAll')->willReturn([$this->makeObject('a', ['name' => 'x'])]);
		$rules = [['field' => 'name', 'method' => 'exact']];
		$this->assertSame([], $this->service->findDuplicates(request: new DedupRun(register: 1, schema: 1, matchRules: $rules, threshold: 0.85)));
	}

	/**
	 * @spec openspec/specs/duplicate-detection/spec.md#scenario-match-rules-fall-back-to-the-schema-annotation
	 */
	public function testRulesFromAnnotationWhenNoneSupplied(): void {
		$a = $this->makeObject('a', ['name' => 'Acme', 'email' => 'same@x.test']);
		$b = $this->makeObject('b', ['name' => 'acme', 'email' => 'same@x.test']);

		$this->objectService->method('findAll')->willReturn([$a, $b]);

		$schema = new Schema();
		$schema->setConfiguration([
			'x-openregister-dedup' => [
				'matchRules' => [
					['field' => 'email', 'method' => 'exact', 'weight' => 1],
				],
				'threshold' => 0.9,
			],
		]);
		$this->stubScopedSchema($schema);

		// No caller rules — service must fall back to annotation rules.
		$pairs = $this->service->findDuplicates(request: new DedupRun(register: 1, schema: 1, matchRules: null));

		$this->assertCount(1, $pairs);
		$this->assertSame(1.0, $pairs[0]['score']);
	}

	public function testBlockingKeyPartitionsCandidates(): void {
		// Same name, but different blocking key => never compared.
		$a = $this->makeObject('a', ['name' => 'Acme', 'postalCode' => '1011']);
		$b = $this->makeObject('b', ['name' => 'Acme', 'postalCode' => '9999']);

		$this->objectService->method('findAll')->willReturn([$a, $b]);

		$schema = new Schema();
		$schema->setConfiguration([
			'x-openregister-dedup' => [
				'blockingKeys' => ['postalCode'],
				'matchRules' => [['field' => 'name', 'method' => 'exact', 'weight' => 1]],
				'threshold' => 0.85,
			],
		]);
		$this->stubScopedSchema($schema);

		$this->assertSame([], $this->service->findDuplicates(request: new DedupRun(register: 1, schema: 1, matchRules: null)));
	}

	/**
	 * @spec openspec/specs/duplicate-detection/spec.md#scenario-no-usable-rules-returns-empty
	 */
	public function testNoRulesAnywhereReturnsEmpty(): void {
		$schema = new Schema();
		$schema->setConfiguration([]);
		$this->stubScopedSchema($schema);

		$this->assertSame([], $this->service->findDuplicates(request: new DedupRun(register: 1, schema: 1, matchRules: null)));
	}

	public function testNestedDotPathMatchRuleFindsDuplicate(): void {
		// Nested under `goldenRecord`; top-level `email` differs (or is absent)
		// so a pass would only find the match by resolving the nested path.
		$a = $this->makeObject('a', ['goldenRecord' => ['email' => 'same@x.test', 'name' => 'Acme BV']]);
		$b = $this->makeObject(
			'b',
			[
				'email' => 'different@x.test',
				'goldenRecord' => ['email' => 'same@x.test', 'name' => 'ACME  bv'],
			]
		);

		$this->objectService->method('findAll')->willReturn([$a, $b]);

		$rules = [
			['field' => 'goldenRecord.email', 'method' => 'exact', 'weight' => 0.5],
			['field' => 'goldenRecord.name', 'method' => 'normalized', 'weight' => 0.5],
		];

		$pairs = $this->service->findDuplicates(request: new DedupRun(register: 1, schema: 1, matchRules: $rules, threshold: 0.85));

		$this->assertCount(1, $pairs);
		$this->assertSame(1.0, $pairs[0]['score']);
		$this->assertContains('goldenRecord.email', $pairs[0]['matchedOn']);
		$this->assertContains('goldenRecord.name', $pairs[0]['matchedOn']);
	}

	public function testNestedDotPathBlockingKeyPartitionsCandidates(): void {
		// Same nested name, but different nested blocking key => never compared.
		$a = $this->makeObject('a', ['goldenRecord' => ['name' => 'Acme', 'postalCode' => '1011']]);
		$b = $this->makeObject('b', ['goldenRecord' => ['name' => 'Acme', 'postalCode' => '9999']]);

		$this->objectService->method('findAll')->willReturn([$a, $b]);

		$schema = new Schema();
		$schema->setConfiguration([
			'x-openregister-dedup' => [
				'blockingKeys' => ['goldenRecord.postalCode'],
				'matchRules' => [['field' => 'goldenRecord.name', 'method' => 'exact', 'weight' => 1]],
				'threshold' => 0.85,
			],
		]);
		$this->stubScopedSchema($schema);

		$this->assertSame([], $this->service->findDuplicates(request: new DedupRun(register: 1, schema: 1, matchRules: null)));
	}

	public function testMissingNestedSegmentResolvesToNullWithoutThrowing(): void {
		// `a` has no `goldenRecord` key at all; `b` has one but with a
		// non-array value under it. Neither should throw; the field
		// resolves to null and contributes 0.0 similarity.
		$a = $this->makeObject('a', ['name' => 'Acme']);
		$b = $this->makeObject('b', ['name' => 'Acme', 'goldenRecord' => 'not-an-array']);

		$this->objectService->method('findAll')->willReturn([$a, $b]);

		$rules = [
			['field' => 'goldenRecord.email', 'method' => 'exact', 'weight' => 1],
		];

		$pairs = $this->service->findDuplicates(request: new DedupRun(register: 1, schema: 1, matchRules: $rules, threshold: 0.85));

		$this->assertSame([], $pairs);
	}

	public function testPlainTopLevelFieldBackwardCompatUnaffected(): void {
		// Re-run the original near-duplicate scenario to lock in that a
		// plain, dot-free field/key still behaves exactly as before.
		$a = $this->makeObject('a', ['name' => 'Acme BV', 'email' => 'info@acme.test']);
		$b = $this->makeObject('b', ['name' => 'ACME  bv', 'email' => 'info@acme.test']);

		$this->objectService->method('findAll')->willReturn([$a, $b]);

		$schema = new Schema();
		$schema->setConfiguration([
			'x-openregister-dedup' => [
				'blockingKeys' => ['email'],
				'matchRules' => [
					['field' => 'email', 'method' => 'exact', 'weight' => 0.5],
					['field' => 'name', 'method' => 'normalized', 'weight' => 0.5],
				],
				'threshold' => 0.85,
			],
		]);
		$this->stubScopedSchema($schema);

		$pairs = $this->service->findDuplicates(request: new DedupRun(register: 1, schema: 1, matchRules: null));

		$this->assertCount(1, $pairs);
		$this->assertSame(1.0, $pairs[0]['score']);
	}
}
