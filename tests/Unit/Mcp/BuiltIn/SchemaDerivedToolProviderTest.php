<?php

declare(strict_types=1);

/**
 * SchemaDerivedToolProvider Unit Tests
 *
 * Exercises the ADR-063 chain-2/3 derivation: enabled-schema tool emission,
 * disabled/absent schema silence, `tools` subset narrowing, self-suppression
 * on a hand-written id collision, search filters/pagination/projection/
 * truncation, RBAC-through-ObjectService write dispatch, and one immutable
 * audit record per invocation (success, and failure with no bypass).
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Mcp\BuiltIn
 * @author   OpenRegister Team
 * @license  EUPL-1.2
 * @link     https://github.com/OpenRegister/OpenRegister
 *
 * @spec openspec/changes/or-mcp-derived-tool-provider/specs/ai-mcp/spec.md
 */

namespace OCA\OpenRegister\Tests\Unit\Mcp\BuiltIn;

use InvalidArgumentException;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditedObject;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Kernel\Contracts\Core\ToolInvocation;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Tests\Support\RealObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Mcp\BuiltIn\SchemaDerivedToolProvider;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Tests\Unit\Support\FindCallShape;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\OpenRegister\Mcp\BuiltIn\SchemaDerivedToolServices;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;

/**
 * Unit tests for SchemaDerivedToolProvider.
 */
class SchemaDerivedToolProviderTest extends TestCase {

	/** @var ObjectService&MockObject */
	private $objectService;

	/** @var AuditTrailMapper&MockObject */
	private $auditTrailMapper;

	/** @var LoggerInterface&MockObject */
	private $logger;

	protected function setUp(): void {
		parent::setUp();
		$this->objectService = $this->createMock(ObjectService::class);
		$this->auditTrailMapper = $this->createMock(AuditTrailMapper::class);
		$this->logger = $this->createMock(LoggerInterface::class);

	}//end setUp()

	/**
	 * Build a REAL Schema entity (not a mock) with configuration/slug/id/
	 * properties/required populated via its real setters.
	 *
	 * `getId()`/`getSlug()`/`getApplication()` are magic (Entity::__call())
	 * rather than concretely-declared methods, so PHPUnit's `createMock()`
	 * cannot stub them (`MethodCannotBeConfiguredException`). A real,
	 * setter-populated instance sidesteps that entirely.
	 *
	 * @param int $id Schema id.
	 * @param string $slug Schema slug.
	 * @param array<string, mixed>|null $mcpBlock `x-openregister-mcp` block, or null for none.
	 * @param array<string, mixed> $properties Schema properties.
	 * @param array<int, string> $required Required property names.
	 *
	 * @return Schema
	 */
	private function mockSchema(
		int $id,
		string $slug,
		?array $mcpBlock,
		array $properties = ['status' => ['type' => 'string'], 'assignee' => ['type' => 'string'], 'name' => ['type' => 'string']],
		array $required = ['name'],
	): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setSlug($slug);
		$schema->setProperties($properties);
		$schema->setRequired($required);

		$configuration = [];
		if ($mcpBlock !== null) {
			$configuration['x-openregister-mcp'] = $mcpBlock;
		}

		$schema->setConfiguration($configuration);

		return $schema;
	}//end mockSchema()

	/**
	 * Build a mock ObjectEntity whose jsonSerialize() returns $data.
	 *
	 * @param array<string, mixed> $data Serialized payload.
	 *
	 * @return ObjectEntity
	 */
	private function mockObject(array $data): ObjectEntity {
		return RealObjectEntity::fromSerialised($data);
	}//end mockObject()

	/**
	 * Build the provider under test.
	 *
	 * @param array<int, array{schema: Schema, register: Register|null}> $schemaEntries Schema entries.
	 * @param list<string> $suppressedIds Self-suppressed ids.
	 *
	 * @return SchemaDerivedToolProvider
	 */
	private function provider(array $schemaEntries, array $suppressedIds = []): SchemaDerivedToolProvider {
		return new SchemaDerivedToolProvider(
			appId: 'pipelinq',
			schemaEntries: $schemaEntries,
			suppressedIds: $suppressedIds,
			services: new SchemaDerivedToolServices(
				objectService: $this->objectService,
				auditTrailMapper: $this->auditTrailMapper,
				logger: $this->logger,
			),
		);

	}//end provider()

	// ── getAppId ─────────────────────────────────────────────────────

	public function testGetAppIdReturnsOwningApp(): void {
		$provider = $this->provider([]);
		$this->assertSame('pipelinq', $provider->getAppId());

	}//end testGetAppIdReturnsOwningApp()

	// ── getTools: derivation ────────────────────────────────────────

	public function testEnabledSchemaEmitsOneToolPerVerb(): void {
		$schema = $this->mockSchema(id: 1, slug: 'lead', mcpBlock: ['enabled' => true]);
		$provider = $this->provider([['schema' => $schema, 'register' => null]]);

		$tools = $provider->getTools();
		$ids = array_column($tools, 'id');

		$this->assertCount(5, $tools);
		$this->assertSame(
			['pipelinq.lead.search', 'pipelinq.lead.get', 'pipelinq.lead.create', 'pipelinq.lead.update', 'pipelinq.lead.delete'],
			$ids
		);

		foreach ($tools as $tool) {
			$this->assertStringStartsWith('pipelinq.', $tool['id']);
			$this->assertNotEmpty($tool['description']);
			$this->assertSame('object', $tool['inputSchema']['type']);
		}

	}//end testEnabledSchemaEmitsOneToolPerVerb()

	public function testDisabledSchemaEmitsNothing(): void {
		$schema = $this->mockSchema(id: 1, slug: 'lead', mcpBlock: ['enabled' => false]);
		$provider = $this->provider([['schema' => $schema, 'register' => null]]);

		$this->assertSame([], $provider->getTools());

	}//end testDisabledSchemaEmitsNothing()

	public function testAbsentAnnotationEmitsNothing(): void {
		$schema = $this->mockSchema(id: 1, slug: 'lead', mcpBlock: null);
		$provider = $this->provider([['schema' => $schema, 'register' => null]]);

		$this->assertSame([], $provider->getTools());

	}//end testAbsentAnnotationEmitsNothing()

	public function testToolsSubsetNarrowsEmittedVerbs(): void {
		$schema = $this->mockSchema(
			id: 1,
			slug: 'lead',
			mcpBlock: [
				'enabled' => true,
				'tools' => [
					'search' => [],
					'get' => [],
				],
			]
		);
		$provider = $this->provider([['schema' => $schema, 'register' => null]]);

		$ids = array_column($provider->getTools(), 'id');

		$this->assertSame(['pipelinq.lead.search', 'pipelinq.lead.get'], $ids);

	}//end testToolsSubsetNarrowsEmittedVerbs()

	public function testSelfSuppressionOmitsCollidingIdOnly(): void {
		$schema = $this->mockSchema(id: 1, slug: 'lead', mcpBlock: ['enabled' => true]);
		$provider = $this->provider(
			[['schema' => $schema, 'register' => null]],
			suppressedIds: ['pipelinq.lead.search']
		);

		$ids = array_column($provider->getTools(), 'id');

		$this->assertNotContains('pipelinq.lead.search', $ids);
		$this->assertSame(
			['pipelinq.lead.get', 'pipelinq.lead.create', 'pipelinq.lead.update', 'pipelinq.lead.delete'],
			$ids
		);

	}//end testSelfSuppressionOmitsCollidingIdOnly()

	public function testDeclaredDescriptionOverridesDefault(): void {
		$schema = $this->mockSchema(
			id: 1,
			slug: 'lead',
			mcpBlock: [
				'enabled' => true,
				'tools' => ['search' => ['description' => 'Find leads by status.']],
			]
		);
		$provider = $this->provider([['schema' => $schema, 'register' => null]]);

		$tools = $provider->getTools();
		$this->assertSame('Find leads by status.', $tools[0]['description']);

	}//end testDeclaredDescriptionOverridesDefault()

	/**
	 * The search inputSchema narrows the filters to the declared ones, and nothing else.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mcp-tool-derivation/spec.md#scenario-inputschema-is-untouched
	 */
	public function testSearchInputSchemaOnlyExposesDeclaredFilters(): void {
		$schema = $this->mockSchema(
			id: 1,
			slug: 'lead',
			mcpBlock: [
				'enabled' => true,
				'tools' => ['search' => ['filters' => ['status']]],
			]
		);
		$provider = $this->provider([['schema' => $schema, 'register' => null]]);

		$tools = $provider->getTools();
		$filterProps = $tools[0]['inputSchema']['properties']['filters']['properties'];

		$this->assertArrayHasKey('status', $filterProps);
		$this->assertArrayNotHasKey('assignee', $filterProps);
		$this->assertSame(['status'], array_keys($filterProps));

	}//end testSearchInputSchemaOnlyExposesDeclaredFilters()

	public function testMcpHintsArePassedThrough(): void {
		$schema = $this->mockSchema(
			id: 1,
			slug: 'lead',
			mcpBlock: [
				'enabled' => true,
				'tools' => ['delete' => ['destructiveHint' => true, 'idempotentHint' => true]],
			]
		);
		$provider = $this->provider([['schema' => $schema, 'register' => null]]);

		$tools = $provider->getTools();
		$this->assertTrue($tools[0]['destructiveHint']);
		$this->assertTrue($tools[0]['idempotentHint']);

	}//end testMcpHintsArePassedThrough()

	/**
	 * A verb's declared reach is carried on its descriptor; an undeclared one adds no key.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ai-mcp/spec.md#requirement-a-derived-tool-entry-may-declare-its-reach
	 */
	public function testDeclaredReachIsCarriedOnTheDescriptor(): void {
		$schema = $this->mockSchema(
			id: 1,
			slug: 'lead',
			mcpBlock: [
				'enabled' => true,
				'tools' => [
					'get' => ['scope' => 'read', 'reach' => 'user'],
					'update' => ['scope' => 'update', 'reach' => 'instance'],
					'delete' => ['scope' => 'delete'],
				],
			]
		);

		$byVerb = [];
		foreach ($this->provider([['schema' => $schema, 'register' => null]])->getTools() as $tool) {
			$byVerb[$tool['action']] = $tool;
		}

		$this->assertSame('user', $byVerb['get']['reach']);
		$this->assertSame('instance', $byVerb['update']['reach']);
		$this->assertArrayNotHasKey('reach', $byVerb['delete'], 'no reach is invented for a verb that declares none');

	}//end testDeclaredReachIsCarriedOnTheDescriptor()

	// ── invokeTool: unknown ids ─────────────────────────────────────

	public function testInvokeUnknownToolIdThrows(): void {
		$provider = $this->provider([]);

		$this->auditTrailMapper->expects($this->never())->method('recordToolInvocation');

		$this->expectException(InvalidArgumentException::class);
		$provider->invokeTool('pipelinq.lead.search', []);

	}//end testInvokeUnknownToolIdThrows()

	// ── invokeTool: search ───────────────────────────────────────────

	private function enabledLeadEntry(array $searchConfig = []): array {
		$schema = $this->mockSchema(
			id: 1,
			slug: 'lead',
			mcpBlock: [
				'enabled' => true,
				'tools' => ['search' => $searchConfig],
			]
		);

		return ['schema' => $schema, 'register' => null];
	}//end enabledLeadEntry()

	public function testSearchRejectsUndeclaredFilter(): void {
		$entry = $this->enabledLeadEntry(['filters' => ['status']]);
		$provider = $this->provider([$entry]);

		$this->auditTrailMapper->expects($this->once())->method('recordToolInvocation');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Undeclared search filter');

		$provider->invokeTool('pipelinq.lead.search', ['filters' => ['unknownField' => 'x']]);

	}//end testSearchRejectsUndeclaredFilter()

	public function testSearchAppliesOnlyDeclaredFilter(): void {
		$entry = $this->enabledLeadEntry(['filters' => ['status']]);
		$provider = $this->provider([$entry]);

		$this->objectService->expects($this->once())
			->method('findAll')
			->with($this->callback(function ($config) {
				return $config['filters'] === ['status' => 'open'];
			}))
			->willReturn([]);
		$this->objectService->method('count')->willReturn(0);

		$provider->invokeTool('pipelinq.lead.search', ['filters' => ['status' => 'open']]);

	}//end testSearchAppliesOnlyDeclaredFilter()

	/**
	 * @spec openspec/specs/ai-mcp/spec.md#scenario-pagination-is-bounded
	 */
	public function testSearchDefaultsToBoundedPageSize(): void {
		$entry = $this->enabledLeadEntry();
		$provider = $this->provider([$entry]);

		$this->objectService->expects($this->once())
			->method('findAll')
			->with($this->callback(fn ($config) => $config['limit'] === 20 && $config['offset'] === 0))
			->willReturn([]);
		$this->objectService->method('count')->willReturn(0);

		$provider->invokeTool('pipelinq.lead.search', []);

	}//end testSearchDefaultsToBoundedPageSize()

	/**
	 * A derived read carries the schema's virtual calculations, as `_extend=calculations` does on REST.
	 *
	 * @spec openspec/specs/ai-mcp/spec.md#requirement-req-derived-004-search-verb-filters-pagination-projection-truncation
	 */
	public function testSearchAsksForTheVirtualCalculations(): void {
		$entry = $this->enabledLeadEntry();
		$provider = $this->provider([$entry]);

		$this->objectService->expects($this->once())
			->method('findAll')
			->with($this->callback(fn ($config) => ($config['extend'] ?? null) === ['calculations']))
			->willReturn([]);
		$this->objectService->method('count')->willReturn(0);

		$provider->invokeTool('pipelinq.lead.search', []);

	}//end testSearchAsksForTheVirtualCalculations()

	/**
	 * @spec openspec/specs/ai-mcp/spec.md#scenario-pagination-is-bounded
	 */
	public function testSearchClampsPageSizeToMax(): void {
		$entry = $this->enabledLeadEntry();
		$provider = $this->provider([$entry]);

		$this->objectService->expects($this->once())
			->method('findAll')
			->with($this->callback(fn ($config) => $config['limit'] === 100))
			->willReturn([]);
		$this->objectService->method('count')->willReturn(0);

		$provider->invokeTool('pipelinq.lead.search', ['pageSize' => 5000]);

	}//end testSearchClampsPageSizeToMax()

	public function testSearchAppliesFieldProjection(): void {
		$entry = $this->enabledLeadEntry();
		$provider = $this->provider([$entry]);

		$this->objectService->expects($this->once())
			->method('findAll')
			->with($this->callback(fn ($config) => ($config['fields'] ?? null) === ['name']))
			->willReturn([]);
		$this->objectService->method('count')->willReturn(0);

		$provider->invokeTool('pipelinq.lead.search', ['fields' => ['name']]);

	}//end testSearchAppliesFieldProjection()

	/**
	 * @spec openspec/specs/ai-mcp/spec.md#scenario-results-are-truncated-to-keep-token-cost-sane
	 */
	public function testSearchTruncatesLongStringsAndReportsHasMore(): void {
		$entry = $this->enabledLeadEntry();
		$provider = $this->provider([$entry]);

		$longValue = str_repeat('x', 600);
		$this->objectService->expects($this->once())
			->method('findAll')
			->with($this->callback(fn ($config) => $config['limit'] === 20))
			->willReturn([$this->mockObject(['id' => 'u1', 'name' => $longValue])]);
		$this->objectService->method('count')->willReturn(50);

		$result = $provider->invokeTool('pipelinq.lead.search', []);

		$this->assertCount(1, $result['results']);
		$this->assertTrue($result['hasMore']);
		$this->assertSame(50, $result['total']);
		$this->assertStringEndsWith('…', $result['results'][0]['name']);
		// Truncated to 500 bytes plus the (multi-byte) ellipsis marker —
		// strictly shorter than the original 600-byte value either way.
		$this->assertLessThan(600, strlen($result['results'][0]['name']));

	}//end testSearchTruncatesLongStringsAndReportsHasMore()

	public function testSearchWritesOneAuditRecordWithDigestNotRawParams(): void {
		$entry = $this->enabledLeadEntry(['filters' => ['status']]);
		$provider = $this->provider([$entry]);

		$this->objectService->method('findAll')->willReturn([]);
		$this->objectService->method('count')->willReturn(0);

		$capturedDigest = null;
		$this->auditTrailMapper->expects($this->once())
			->method('recordToolInvocation')
			->willReturnCallback(function (ToolInvocation $invocation) use (&$capturedDigest) {
				$capturedDigest = $invocation->paramsDigest;
				$this->assertSame('pipelinq.lead.search', $invocation->toolId);
				$this->assertFalse($invocation->resultSummary['isError']);
				return new AuditTrail();
			});

		$provider->invokeTool('pipelinq.lead.search', ['filters' => ['status' => 'open']]);

		$this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $capturedDigest);

	}//end testSearchWritesOneAuditRecordWithDigestNotRawParams()

	// ── invokeTool: get ───────────────────────────────────────────────

	public function testGetReturnsSerializedObject(): void {
		$entry = $this->enabledLeadEntry();
		$provider = $this->provider([$entry]);

		$this->objectService->expects($this->once())
			->method('find')
			->with(...FindCallShape::findArgs('uuid-1', ['calculations'], false, null, $entry['schema'], true, true))
			->willReturn($this->mockObject(['id' => 'uuid-1']));

		$result = $provider->invokeTool('pipelinq.lead.get', ['id' => 'uuid-1']);
		$this->assertSame(RealObjectEntity::fromSerialised(['id' => 'uuid-1'])->jsonSerialize(), $result);

	}//end testGetReturnsSerializedObject()

	public function testGetRequiresId(): void {
		$entry = $this->enabledLeadEntry();
		$provider = $this->provider([$entry]);

		$this->expectException(InvalidArgumentException::class);
		$provider->invokeTool('pipelinq.lead.get', []);

	}//end testGetRequiresId()

	// ── invokeTool: create/update ────────────────────────────────────

	public function testCreateRoutesThroughObjectService(): void {
		$entry = $this->enabledLeadEntry();
		$provider = $this->provider([$entry]);

		$captured = null;
		$this->objectService->expects($this->once())
			->method('saveObject')
			->willReturnCallback(function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true) use (&$captured) {
				$captured = $object;
				return $this->mockObject(['id' => 'new-uuid', 'name' => 'X']);
			});

		$result = $provider->invokeTool('pipelinq.lead.create', ['name' => 'X']);

		$this->assertSame(['name' => 'X'], $captured);
		$this->assertSame(RealObjectEntity::fromSerialised(['id' => 'new-uuid', 'name' => 'X'])->jsonSerialize(), $result);

	}//end testCreateRoutesThroughObjectService()

	public function testUpdateStripsIdFromPayloadAndPassesUuid(): void {
		$entry = $this->enabledLeadEntry();
		$provider = $this->provider([$entry]);

		$capturedArgs = null;
		$this->objectService->expects($this->once())
			->method('saveObject')
			->willReturnCallback(function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true) use (&$capturedArgs) {
				$args = [$object, $options->extend, $options->target->register, $options->target->schema, $options->uuid, $_rbac, $_multitenancy, $options->policy->silent, $options->policy->validation, $options->uploadedFiles, $options->actor->currentUser, $options->policy->failIfExists, $options->actor->unowned, $options->policy->dedupOverride, $options->actor->owner];
				$capturedArgs = $args;
				return $this->mockObject(['id' => 'uuid-2', 'name' => 'Edited']);
			});

		$provider->invokeTool('pipelinq.lead.update', ['id' => 'uuid-2', 'name' => 'Edited']);

		$this->assertSame(['name' => 'Edited'], $capturedArgs[0]);
		$this->assertContains('uuid-2', $capturedArgs);

	}//end testUpdateStripsIdFromPayloadAndPassesUuid()

	public function testUpdateMergesTheGivenPropertiesOverTheStoredObject(): void {
		$entry = $this->enabledLeadEntry();
		$provider = $this->provider([$entry]);

		// The inputSchema requires only `id`: a call that names one property
		// must keep the rest, or the save fails on every required property.
		$this->objectService->expects($this->once())
			->method('findSilent')
			->with('uuid-4')
			->willReturn($this->mockObject(['name' => 'Kept', 'status' => 'open']));

		$captured = null;
		$this->objectService->expects($this->once())
			->method('saveObject')
			->willReturnCallback(function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true) use (&$captured) {
				$captured = [$object, $options->uuid];
				return $this->mockObject(['id' => 'uuid-4', 'name' => 'Kept', 'status' => 'won']);
			});

		$provider->invokeTool('pipelinq.lead.update', ['id' => 'uuid-4', 'status' => 'won']);

		$this->assertSame('Kept', $captured[0]['name']);
		$this->assertSame('won', $captured[0]['status']);
		$this->assertSame('uuid-4', $captured[1]);

	}//end testUpdateMergesTheGivenPropertiesOverTheStoredObject()

	// ── invokeTool: delete + RBAC ────────────────────────────────────

	public function testDeleteCallsDeleteObjectAndReturnsConfirmation(): void {
		$entry = $this->enabledLeadEntry();
		$provider = $this->provider([$entry]);

		// Positional, matching ObjectService::deleteObject()'s real parameter
		// order exactly — PHPUnit's with() matches by argument POSITION, not
		// by the name used at the call site, so named args here would
		// silently compare against the wrong position for a signature whose
		// constrained params are not its first N (see testGetReturnsSerializedObject).
		$this->objectService->expects($this->once())->method('deleteObject')->with($this->callback(static fn (ObjectDeletion $deletion): bool => $deletion->uuid == 'uuid-3' && $deletion->target->register === null && $deletion->target->schema == $entry['schema']), true, true, false);

		$result = $provider->invokeTool('pipelinq.lead.delete', ['id' => 'uuid-3']);
		$this->assertSame(['deleted' => true, 'id' => 'uuid-3'], $result);

	}//end testDeleteCallsDeleteObjectAndReturnsConfirmation()

	public function testUnauthorizedDeleteFailsWithNoBypassAndIsStillAudited(): void {
		$entry = $this->enabledLeadEntry();
		$provider = $this->provider([$entry]);

		$this->objectService->method('deleteObject')->willThrowException(new RuntimeException('Not authorized'));

		$this->auditTrailMapper->expects($this->once())
			->method('recordToolInvocation')
			->with(
				$this->callback(function (ToolInvocation $invocation) {
					$summary = $invocation->resultSummary;
					return $invocation->toolId === 'pipelinq.lead.delete'
						&& $summary['isError'] === true && $summary['errorClass'] === RuntimeException::class
						&& $invocation->about == new AuditedObject(null, 1, null, null);
				})
			)
			->willReturn(new AuditTrail());

		$this->expectException(RuntimeException::class);
		$provider->invokeTool('pipelinq.lead.delete', ['id' => 'uuid-3']);

	}//end testUnauthorizedDeleteFailsWithNoBypassAndIsStillAudited()

	public function testAuditFailureDoesNotMaskSuccessfulResult(): void {
		$entry = $this->enabledLeadEntry();
		$provider = $this->provider([$entry]);

		$this->objectService->method('deleteObject');
		$this->auditTrailMapper->method('recordToolInvocation')->willThrowException(new RuntimeException('db down'));

		$result = $provider->invokeTool('pipelinq.lead.delete', ['id' => 'uuid-3']);
		$this->assertSame(['deleted' => true, 'id' => 'uuid-3'], $result);

	}//end testAuditFailureDoesNotMaskSuccessfulResult()

	// ── outputSchema payload budget ──────────────────────────────────

	/**
	 * REQ: a search tool's outputSchema carries the ENVELOPE and no item properties.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mcp-tool-derivation/spec.md
	 */
	public function testSearchOutputSchemaCarriesTheEnvelopeOnly(): void {
		$props = [];
		for ($i = 0; $i < 25; $i++) {
			$props['veryDescriptivePropertyName' . $i] = [
				'type' => 'string',
				'description' => str_repeat('a wordy property description ', 8),
			];
		}

		$schema = $this->mockSchema(
			id: 1,
			slug: 'invoice',
			mcpBlock: ['enabled' => true, 'tools' => ['search' => ['filters' => ['veryDescriptivePropertyName0']]]],
			properties: $props
		);

		$tools = $this->provider([['schema' => $schema, 'register' => null]])->getTools();
		$search = null;
		foreach ($tools as $t) {
			if (str_ends_with(($t['id'] ?? ''), '.search') === true) {
				$search = $t;
			}
		}

		$this->assertNotNull($search, 'a search tool must be derived');
		$this->assertSame(
			['type' => 'object'],
			$search['outputSchema']['properties']['results']['items'],
			'results.items must be a bare object — inlining the item properties is the 80% regression'
		);
		$this->assertSame(
			['results', 'total', 'hasMore'],
			array_keys($search['outputSchema']['properties']),
			'the envelope keys are what the model actually needs'
		);
		$this->assertStringNotContainsString(
			'veryDescriptivePropertyName',
			json_encode($search['outputSchema']),
			'no property name from the schema may appear in outputSchema'
		);
	}//end testSearchOutputSchemaCarriesTheEnvelopeOnly()

	/**
	 * REQ: a get tool's outputSchema is a bare object.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mcp-tool-derivation/spec.md
	 */
	public function testGetOutputSchemaIsABareObject(): void {
		$schema = $this->mockSchema(
			id: 1,
			slug: 'invoice',
			mcpBlock: ['enabled' => true, 'tools' => ['get' => []]]
		);

		foreach ($this->provider([['schema' => $schema, 'register' => null]])->getTools() as $t) {
			if (str_ends_with(($t['id'] ?? ''), '.get') === true) {
				$this->assertSame(['type' => 'object'], $t['outputSchema']);
				return;
			}
		}

		$this->fail('a get tool must be derived');
	}//end testGetOutputSchemaIsABareObject()

	/**
	 * REQ: the derived payload stays within a declared byte budget.
	 *
	 * A payload regression is invisible from every other angle — no test fails, no
	 * gate fires, nothing errors. It shows up as agents becoming slower and
	 * dumber, which gets attributed to the model. Measured 2026-08-16, inlining
	 * the item properties made outputSchema 79.7% of a 433,198-byte tools/list
	 * payload: 54% of a 200K context window, re-sent every turn.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mcp-tool-derivation/spec.md
	 * @spec openspec/specs/mcp-tool-derivation/spec.md#scenario-re-inlining-the-item-properties-fails-the-test
	 */
	public function testDerivedToolPayloadStaysWithinBudget(): void {
		$props = [];
		for ($i = 0; $i < 25; $i++) {
			$props['veryDescriptivePropertyName' . $i] = [
				'type' => 'string',
				'description' => str_repeat('a wordy property description ', 8),
			];
		}

		$schema = $this->mockSchema(
			id: 1,
			slug: 'invoice',
			mcpBlock: [
				'enabled' => true,
				// SEARCH + GET ONLY, deliberately. `create`/`update` inline the
				// property set into their INPUT schema, and that is legitimate --
				// you cannot create an object without being told its properties.
				// Measured on this fixture they are ~7.5 kB each, which would
				// swamp the signal this test exists to carry. In the live fleet
				// payload inputSchema was 14% of the total; outputSchema was 80%.
				'tools' => ['search' => ['filters' => ['veryDescriptivePropertyName0']], 'get' => []],
			],
			properties: $props
		);

		$bytes = strlen(json_encode($this->provider([['schema' => $schema, 'register' => null]])->getTools()));

		// The fixture's 25 wordy properties serialise to ~15 kB. Inlining them
		// into either read verb's outputSchema lands well over this ceiling; the
		// envelope form measures ~900 B.
		$this->assertLessThan(
			2000,
			$bytes,
			sprintf(
				'search+get payload is %d bytes against a ceiling of 2000. '
				. 'The usual cause is outputSchema inlining the schema properties again.',
				$bytes
			)
		);
	}//end testDerivedToolPayloadStaysWithinBudget()

	/**
	 * Create, update and delete tools carry no outputSchema key at all.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mcp-tool-derivation/spec.md#scenario-write-verbs-still-carry-no-outputschema
	 */
	public function testWriteVerbsCarryNoOutputSchema(): void {
		$schema = $this->mockSchema(
			id: 1,
			slug: 'invoice',
			mcpBlock: ['enabled' => true, 'tools' => ['create' => [], 'update' => [], 'delete' => []]],
			properties: ['amount' => ['type' => 'number']]
		);

		$verbs = [];
		foreach ($this->provider([['schema' => $schema, 'register' => null]])->getTools() as $t) {
			$verb    = substr($t['id'], (strrpos($t['id'], '.') + 1));
			$verbs[] = $verb;
			$this->assertArrayNotHasKey('outputSchema', $t, $verb.' must not carry an outputSchema');
		}

		sort($verbs);
		$this->assertSame(['create', 'delete', 'update'], $verbs);
	}//end testWriteVerbsCarryNoOutputSchema()

	// ── search: the ambient register/schema context ─────────────────

	/**
	 * A schema that came with its register anchors BOTH on ObjectService,
	 * and before the read: the read runs against the context set here.
	 */
	public function testSearchAnchorsTheSchemasRegisterBeforeReading(): void {
		$entry = $this->enabledLeadEntry();
		$register = new Register();
		$register->setId(7);
		$entry['register'] = $register;
		$provider = $this->provider([$entry]);

		$calls = [];
		$this->objectService->expects($this->once())->method('setRegister')
			->with($this->identicalTo($register))
			->willReturnCallback(function () use (&$calls) {
				$calls[] = 'setRegister';
				return $this->objectService;
			});
		$this->objectService->expects($this->once())->method('setSchema')
			->with($this->identicalTo($entry['schema']))
			->willReturnCallback(function () use (&$calls) {
				$calls[] = 'setSchema';
				return $this->objectService;
			});
		$this->objectService->method('findAll')->willReturnCallback(function () use (&$calls) {
			$calls[] = 'findAll';
			return [];
		});
		$this->objectService->method('count')->willReturn(0);

		$provider->invokeTool('pipelinq.lead.search', []);

		$this->assertSame(['setRegister', 'setSchema', 'findAll'], $calls);

	}//end testSearchAnchorsTheSchemasRegisterBeforeReading()

	/**
	 * Without a register only the schema is anchored; the register context
	 * is left as ObjectService resolves it.
	 */
	public function testSearchWithoutARegisterAnchorsTheSchemaOnly(): void {
		$entry = $this->enabledLeadEntry();
		$provider = $this->provider([$entry]);

		$this->objectService->expects($this->never())->method('setRegister');
		$this->objectService->expects($this->once())->method('setSchema')->with($this->identicalTo($entry['schema']));
		$this->objectService->method('findAll')->willReturn([]);
		$this->objectService->method('count')->willReturn(0);

		$provider->invokeTool('pipelinq.lead.search', []);

	}//end testSearchWithoutARegisterAnchorsTheSchemaOnly()

	/**
	 * A schema without properties derives a `create` tool whose input schema
	 * still serialises `properties` as a JSON object (#4479).
	 */
	public function testACreateToolForASchemaWithoutPropertiesSerialisesAnObject(): void {
		$schema = $this->mockSchema(
			id: 1,
			slug: 'empty',
			mcpBlock: [
				'enabled' => true,
				'tools' => ['create' => []],
			],
			properties: [],
			required: []
		);
		$provider = $this->provider([['schema' => $schema, 'register' => null]]);

		$json = json_encode($provider->getTools()[0]['inputSchema']);

		$this->assertStringContainsString('"properties":{}', $json);
		$this->assertStringNotContainsString('"properties":[]', $json);
	}

	/**
	 * A `filters` declaration that is not a list (a bare property name)
	 * declares no filter: the input schema offers none, rather than
	 * guessing that the string meant one property.
	 */
	public function testAFiltersDeclarationThatIsNotAListOffersNoFilter(): void {
		$schema = $this->mockSchema(
			id: 1,
			slug: 'lead',
			mcpBlock: [
				'enabled' => true,
				'tools' => ['search' => ['filters' => 'status']],
			]
		);
		$provider = $this->provider([['schema' => $schema, 'register' => null]]);

		$filters = $provider->getTools()[0]['inputSchema']['properties']['filters'];

		// #4479: an empty map serialises as {}, which clients accept; [] they reject.
		$this->assertEquals(new \stdClass(), $filters['properties']);
		$this->assertSame('{}', json_encode($filters['properties']));
		$this->assertFalse($filters['additionalProperties']);

	}//end testAFiltersDeclarationThatIsNotAListOffersNoFilter()

	/**
	 * An `x-openregister-mcp` annotation that is not an object (a bare
	 * `true`) enables nothing: only the object form opts a schema in.
	 */
	public function testAnAnnotationThatIsNotAnObjectEmitsNothing(): void {
		$schema = $this->mockSchema(id: 1, slug: 'lead', mcpBlock: null);
		$schema->setConfiguration(['x-openregister-mcp' => true]);
		$provider = $this->provider([['schema' => $schema, 'register' => null]]);

		$this->assertSame([], $provider->getTools());

	}//end testAnAnnotationThatIsNotAnObjectEmitsNothing()

}//end class
