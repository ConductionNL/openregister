<?php

/**
 * Nested write-only path redaction (openconnector#235, openconnector#147 residual).
 *
 * `writeOnly: true` is a JSON Schema keyword, so it can only be attached to a property the
 * schema DECLARES. The secrets that actually leak in production are not declared: they live
 * inside an untyped `object` property. An OpenConnector `source` keeps its credentials at
 * `configuration.authentication.client_secret`; a `rule` keeps an inbound apiKey→userId
 * impersonation map at `configuration.authentication.keys`. `configuration` is
 * `type: object` with no `properties`, so there is nothing to hang `writeOnly` on, and
 * marking the whole `configuration` object write-only breaks the editors that legitimately
 * read the rest of it back. The result: those secrets were returned in cleartext on every
 * read, for everyone, with no way to declare otherwise.
 *
 * `x-openregister-writeonly-paths` is that missing declaration. These tests pin the
 * contract: declared paths are stripped at the render boundary unconditionally (admin
 * included), no caller argument can widen it, the `@self.relations` mirror is covered, and
 * the raw/`_render: false` engine read still gets the value.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\RenderPreloads;
use OCA\OpenRegister\Kernel\Contracts\RenderSelection;
use OCA\OpenRegister\Service\Object\RenderRequest;
use OCA\OpenRegister\Service\Object\RenderPath;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Object\RenderObject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use OCA\OpenRegister\Tests\Support\BuildsStateFieldRuleResolver;

#[CoversClass(\OCA\OpenRegister\Service\Object\RenderObject::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RecordAnnotations::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RecurrenceOccurrences::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\VirtualCalculations::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseBatch::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseLookup::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ExtendTargetReads::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseRelationCache::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseRelationPreload::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseRelationRender::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseRenderSupport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseSchemaLookups::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseObjectHooks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseTarget::class)]
#[CoversClass(\OCA\OpenRegister\Service\PropertyRbacHandler::class)]
#[CoversClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\ArchivalDecisionResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\UnestablishedValues::class)]
#[UsesClass(\OCA\OpenRegister\Service\Calculation\CalculationEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\StateFieldRuleResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\StateFieldRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\ConditionDialect::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Search\PlaceholderResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitReveal::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\WriteOnlyPathsDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RenderSelection::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\ArchivalDecisionSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\ArchivalText::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\StateFieldLists::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\EntityRead::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderDerivations::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderEnrichers::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderFileSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderMappers::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderPath::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderPreloads::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderReadExtensions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderRuntime::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderStores::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderTranslations::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\TranslationScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\WithheldProperties::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyRbacCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyRbacRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyWriteOnlyRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyRevealRecorder::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\WriteOnlyPathWalker::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\MagicMappingOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\SchemaDeclarationValidators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\UniqueConstraintEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\NamedConditionEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\LanguageMetaSubject::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectEntityJson::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectSelfOverrides::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectTransientFields::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaHydrateInput::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaPropertyFlags::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\StateFieldAudience::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\ConfidentialityReading::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\PropertyRuleEvaluation::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\PropertyWriteRefusals::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\StateHiddenProperties::class)]
class RenderObjectNestedWriteOnlyPathsTest extends TestCase {
	use BuildsStateFieldRuleResolver;


	/**
	 * An OpenConnector-shaped `source` schema: `configuration` is an untyped object, and
	 * the secrets inside it are declared write-only by dot-path.
	 *
	 * Note `name` and `configuration` are ordinary readable properties — the whole point is
	 * that `configuration.endpoint` still round-trips to the editor while the credentials
	 * inside the same object do not.
	 *
	 * @return Schema
	 */
	private function sourceSchema(): Schema {
		$schema = new Schema();
		$ref = new ReflectionClass($schema);
		$idProp = $ref->getProperty('id');
		$idProp->setAccessible(true);
		$idProp->setValue($schema, 777);
		$schema->setSlug('source');
		$schema->setProperties(
			[
				'name' => ['type' => 'string'],
				'configuration' => ['type' => 'object'],
			]
		);
		$schema->setConfiguration(
			[
				Schema::WRITEONLY_PATHS_ANNOTATION => [
					'configuration.authentication.client_secret',
					'configuration.authentication.password',
					// A whole sub-tree: the leaf keys are attacker-supplied apiKeys and
					// cannot be enumerated in advance (ocon#147).
					'configuration.authentication.keys',
				],
			]
		);

		return $schema;
	}

	/**
	 * A source object carrying real-shaped nested secrets plus readable siblings.
	 *
	 * @return ObjectEntity
	 */
	private function sourceEntity(): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('11111111-2222-3333-4444-555555555555');
		$entity->setSchema(777);
		$entity->setRegister(65);
		$entity->setObject(
			[
				'name' => 'BRP HaalCentraal',
				'configuration' => [
					'endpoint' => 'https://api.example.gov',
					'authentication' => [
						'type' => 'oauth',
						'username' => 'svc-brp',
						'client_secret' => 'NESTED_CLIENT_SECRET_MUST_NOT_LEAK',
						'password' => 'NESTED_PASSWORD_MUST_NOT_LEAK',
						'keys' => [
							'apikey-abc123' => 'admin',
							'apikey-def456' => 'service-account',
						],
					],
				],
			]
		);

		// SaveObject::scanForRelations() flattens nested values into LITERAL dot-path keys,
		// and jsonSerialize() surfaces this map as `@self.relations`. This is the real shape:
		// a nested secret is mirrored here under its full dot-path, which is exactly how
		// top-level writeOnly leaked in #429.
		$entity->setRelations(
			[
				'name' => 'BRP HaalCentraal',
				'configuration.endpoint' => 'https://api.example.gov',
				'configuration.authentication.client_secret' => 'NESTED_CLIENT_SECRET_MUST_NOT_LEAK',
				'configuration.authentication.keys.apikey-abc123' => 'admin',
			]
		);

		return $entity;
	}

	/**
	 * Build the renderer with a REAL PropertyRbacHandler (the strip is a pure function of
	 * the schema, so it needs no session) and harmless mocks elsewhere.
	 *
	 * @param Schema $schema The schema find() resolves to.
	 *
	 * @return RenderObject
	 */
	private function renderer(Schema $schema): RenderObject {
		$schemaMapper = $this->createMock(SchemaMapper::class);
		$schemaMapper->method('find')->willReturn($schema);

		$translation = $this->createMock(\OCA\OpenRegister\Service\Object\TranslationHandler::class);
		$translation->method('resolveTranslationsForRender')->willReturnCallback(fn (array $data) => $data);

		$rbacSession = $this->createMock(\OCP\IUserSession::class);
		$rbacGroups = $this->createMock(\OCP\IGroupManager::class);
		$rbac = new \OCA\OpenRegister\Service\PropertyRbacHandler(caller: new \OCA\OpenRegister\Service\PropertyRbacCaller($rbacSession, $rbacGroups), rules: new \OCA\OpenRegister\Service\PropertyRbacRules($this->createMock(\OCA\OpenRegister\Service\ConditionMatcher::class), self::stateFieldRuleResolver($rbacSession, $rbacGroups)), logger: $this->createMock(\Psr\Log\LoggerInterface::class));

		return new RenderObject(
			stores: new \OCA\OpenRegister\Service\Object\RenderStores(
				mappers: new \OCA\OpenRegister\Service\Object\RenderMappers(
					catalog: new \OCA\OpenRegister\Db\SchemaCatalog(registers: $this->createMock(\OCA\OpenRegister\Db\RegisterMapper::class), schemas: $schemaMapper, tables: $this->createMock(\OCA\OpenRegister\Db\MagicMapper::class)),
					objectCacheService: $this->createMock(\OCA\OpenRegister\Service\Object\CacheHandler::class)
				),
				files: new \OCA\OpenRegister\Service\Object\RenderFileSources(
					fileMapper: $this->createMock(\OCA\OpenRegister\Files\Db\FileMapper::class),
					fileService: $this->createMock(\OCA\OpenRegister\Service\FileService::class),
					systemTagManager: $this->createMock(\OCP\SystemTag\ISystemTagManager::class),
					systemTagMapper: $this->createMock(\OCP\SystemTag\ISystemTagObjectMapper::class)
				)
			),
			enrichers: new \OCA\OpenRegister\Service\Object\RenderEnrichers(
				translations: new \OCA\OpenRegister\Service\Object\RenderTranslations(
					translationHandler: $translation,
					translationStatus: $this->createMock(\OCA\OpenRegister\Service\TranslationStatusService::class),
					translationMapper: $this->createMock(\OCA\OpenRegister\Db\TranslationMapper::class),
					languageService: $this->createMock(\OCA\OpenRegister\Service\LanguageService::class)
				),
				derivations: new \OCA\OpenRegister\Service\Object\RenderDerivations(
					computedFieldHandler: $this->createMock(\OCA\OpenRegister\Service\Object\SaveObject\ComputedFieldHandler::class),
					calculationEvaluator: $this->createMock(\OCA\OpenRegister\Service\Calculation\CalculationEvaluator::class),
					linkedEntityEnricher: $this->createMock(\OCA\OpenRegister\Service\Object\LinkedEntityEnricher::class),
					urnService: $this->createMock(\OCA\OpenRegister\Service\UrnService::class)
				)
			),
			runtime: new \OCA\OpenRegister\Service\Object\RenderRuntime(
				logger: $this->createMock(\Psr\Log\LoggerInterface::class),
				extensions: new \OCA\OpenRegister\Service\Object\RenderReadExtensions()
			),
			propertyRbacHandler: $rbac
		);
	}

	/**
	 * The core contract: declared nested paths are gone, readable siblings survive.
	 *
	 * MUTATION TEST — remove the `stripWriteOnlyPath()` call from
	 * PropertyRbacHandler::stripWriteOnlyProperties() and this test fails with the
	 * plaintext `NESTED_CLIENT_SECRET_MUST_NOT_LEAK` present in the rendered output.
	 *
	 * @return void
	 */
	public function testDeclaredNestedPathsAreStrippedFromTheRenderedObject(): void {
		$rendered = $this->renderer($this->sourceSchema())->render(entity: $this->sourceEntity(), request: RenderRequest::nested(extend: [], path: new RenderPath(depth: 0, visitedIds: [])));
		$data = $rendered->getObject();
		$auth = $data['configuration']['authentication'];

		$this->assertArrayNotHasKey('client_secret', $auth, 'A declared nested path must never be returned');
		$this->assertArrayNotHasKey('password', $auth);
		$this->assertArrayNotHasKey('keys', $auth, 'A declared path strips its whole sub-tree');

		// The untyped parent object is NOT blanket-redacted — that is the entire reason
		// this mechanism exists instead of `writeOnly: true` on `configuration`.
		$this->assertSame('https://api.example.gov', $data['configuration']['endpoint']);
		$this->assertSame('oauth', $auth['type']);
		$this->assertSame('svc-brp', $auth['username']);
		$this->assertSame('BRP HaalCentraal', $data['name']);

		// Nothing leaks anywhere in the serialised response, including @self.relations.
		$this->assertStringNotContainsString('MUST_NOT_LEAK', json_encode($rendered->jsonSerialize()));
	}

	/**
	 * The `@self.relations` search-index mirror does not leak the nested value.
	 *
	 * scanForRelations() flattens nested values into literal dot-path keys, so the mirror
	 * holds `configuration.authentication.client_secret` as a top-level key. The body strip
	 * alone leaves it — this is the nested equivalent of #429.
	 *
	 * @return void
	 */
	public function testTheRelationsMirrorDoesNotLeakNestedPaths(): void {
		$rendered = $this->renderer($this->sourceSchema())->render(entity: $this->sourceEntity(), request: RenderRequest::nested(extend: [], path: new RenderPath(depth: 0, visitedIds: [])));
		$relations = $rendered->getRelations();

		$this->assertArrayNotHasKey(
			'configuration.authentication.client_secret',
			$relations,
			'The relations mirror keeps a flattened dot-path copy and must be stripped too (#429)'
		);

		// Sub-tree coverage: the flattened key of a key BENEATH a declared path.
		$this->assertArrayNotHasKey('configuration.authentication.keys.apikey-abc123', $relations);

		// Readable mirrored values survive.
		$this->assertSame('https://api.example.gov', $relations['configuration.endpoint']);
		$this->assertSame('BRP HaalCentraal', $relations['name']);
	}

	/**
	 * The strip is NOT `_rbac`-gated — an admin / system-context render is redacted too.
	 *
	 * An admin HTTP GET renders with `_rbac: false`, so an `_rbac`-gated strip would hand
	 * admins the plaintext (that was #389 for top-level writeOnly). Nested paths ride the
	 * same hard boundary.
	 *
	 * @return void
	 */
	public function testNestedPathsAreStrippedEvenForARbacFalseRender(): void {
		$rendered = $this->renderer($this->sourceSchema())->render(entity: $this->sourceEntity(), request: new RenderRequest(selection: new RenderSelection(extend: [], filter: [], fields: [], unset: []), preloads: new RenderPreloads(registers: [], schemas: [], objects: []), path: new RenderPath(depth: 0, visitedIds: [])), _rbac: false);

		$auth = $rendered->getObject()['configuration']['authentication'];

		$this->assertArrayNotHasKey('client_secret', $auth, 'Nested writeOnly must not be _rbac-gated (#389)');
		$this->assertArrayNotHasKey('keys', $auth);
		$this->assertStringNotContainsString('MUST_NOT_LEAK', json_encode($rendered->jsonSerialize()));
	}

	/**
	 * A caller cannot re-widen the strip with `fields`.
	 *
	 * The strip runs after caller selection, so naming the parent explicitly still yields a
	 * redacted sub-object rather than the secret.
	 *
	 * @return void
	 */
	public function testACallerCannotReWidenTheStripViaFields(): void {
		$rendered = $this->renderer($this->sourceSchema())->render(entity: $this->sourceEntity(), request: new RenderRequest(selection: new RenderSelection(extend: [], filter: [], fields: ['name', 'configuration'], unset: []), preloads: new RenderPreloads(registers: [], schemas: [], objects: []), path: new RenderPath(depth: 0, visitedIds: [])));

		$data = $rendered->getObject();

		$this->assertArrayHasKey('configuration', $data);
		$this->assertArrayNotHasKey(
			'client_secret',
			$data['configuration']['authentication'],
			'Asking for the parent via `fields` must not resurface a nested write-only path'
		);
		$this->assertStringNotContainsString('MUST_NOT_LEAK', json_encode($rendered->jsonSerialize()));
	}

	/**
	 * `_render: false` is the engine's bypass and MUST still return the secret.
	 *
	 * ObjectService::find(_render: false) returns the raw entity before renderEntity is
	 * ever called — that is how the credential migration and CallService re-resolve secrets.
	 * Modelled here the way the mapper hands the engine a fresh entity: never rendered,
	 * therefore never redacted.
	 *
	 * @return void
	 */
	public function testRenderFalseBypassesRedactionEntirelyForTheEngine(): void {
		$engineView = $this->sourceEntity();

		$this->assertSame(
			'NESTED_CLIENT_SECRET_MUST_NOT_LEAK',
			$engineView->getObject()['configuration']['authentication']['client_secret'],
			'A raw (_render: false) read must still carry the secret or CallService breaks'
		);
		$this->assertSame(
			['apikey-abc123' => 'admin', 'apikey-def456' => 'service-account'],
			$engineView->getObject()['configuration']['authentication']['keys']
		);
	}

	/**
	 * The list cheap-path (which skips renderEntity) strips nested paths too.
	 *
	 * The ocon#147 leak was a LIST read. A single-object fix that leaves the cheap path
	 * open fixes nothing.
	 *
	 * @return void
	 */
	public function testCheapPathRowsStripNestedPaths(): void {
		$rows = [$this->sourceEntity()];

		$this->renderer($this->sourceSchema())->redactWriteOnlyFromRows($rows, true);

		$auth = $rows[0]->getObject()['configuration']['authentication'];
		$this->assertArrayNotHasKey('client_secret', $auth);
		$this->assertArrayNotHasKey('keys', $auth);
		$this->assertSame('https://api.example.gov', $rows[0]->getObject()['configuration']['endpoint']);
		$this->assertStringNotContainsString('MUST_NOT_LEAK', json_encode($rows[0]->jsonSerialize()));
	}

	/**
	 * A declared path that is absent from the object is a no-op and must not fabricate keys
	 * on the way down. A source with no `authentication` block stays exactly as it was.
	 *
	 * @return void
	 */
	public function testAnAbsentDeclaredPathDoesNotFabricateKeys(): void {
		$entity = new ObjectEntity();
		$entity->setUuid('99999999-8888-7777-6666-555555555555');
		$entity->setSchema(777);
		$entity->setRegister(65);
		$entity->setObject(['name' => 'Plain', 'configuration' => ['endpoint' => 'https://x.example']]);

		$rendered = $this->renderer($this->sourceSchema())->render(entity: $entity, request: RenderRequest::nested(extend: [], path: new RenderPath(depth: 0, visitedIds: [])));

		$this->assertSame(
			['endpoint' => 'https://x.example'],
			$rendered->getObject()['configuration'],
			'Walking an absent path must not create intermediate keys'
		);
	}

	/**
	 * A schema declaring no paths is completely unaffected — the mechanism is opt-in.
	 *
	 * @return void
	 */
	public function testASchemaWithoutDeclaredPathsIsUnaffected(): void {
		$schema = new Schema();
		$ref = new ReflectionClass($schema);
		$idProp = $ref->getProperty('id');
		$idProp->setAccessible(true);
		$idProp->setValue($schema, 777);
		$schema->setSlug('source');
		$schema->setProperties(['name' => ['type' => 'string'], 'configuration' => ['type' => 'object']]);

		$rendered = $this->renderer($schema)->render(entity: $this->sourceEntity(), request: RenderRequest::nested(extend: [], path: new RenderPath(depth: 0, visitedIds: [])));
		$auth = $rendered->getObject()['configuration']['authentication'];

		$this->assertSame('NESTED_CLIENT_SECRET_MUST_NOT_LEAK', $auth['client_secret'], 'Opt-in means opt-in');
	}
}//end class
