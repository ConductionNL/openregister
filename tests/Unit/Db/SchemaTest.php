<?php

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Tests\Support\CheckedSchema;
use OCA\OpenRegister\Kernel\Contracts\Value\GrantActor;
use OCA\OpenRegister\Kernel\Contracts\Value\GrantObject;
use OCA\OpenRegister\Kernel\Contracts\Value\GrantQuery;
use DateTime;
use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Schema\SchemaGrantEvaluator;
use PHPUnit\Framework\TestCase;
use OCA\OpenRegister\Db\Schema\VocabularyEntries;

class SchemaTest extends TestCase {
	private Schema $schema;

	protected function setUp(): void {
		$this->schema = new Schema();
	}

	public function testConstructorFieldTypes(): void {
		$types = $this->schema->getFieldTypes();
		$this->assertSame('string', $types['uuid']);
		$this->assertSame('string', $types['uri']);
		$this->assertSame('string', $types['slug']);
		$this->assertSame('string', $types['title']);
		$this->assertSame('string', $types['description']);
		$this->assertSame('string', $types['version']);
		$this->assertSame('string', $types['summary']);
		$this->assertSame('string', $types['icon']);
		$this->assertSame('json', $types['required']);
		$this->assertSame('json', $types['properties']);
		$this->assertSame('json', $types['archive']);
		$this->assertSame('json', $types['facets']);
		$this->assertSame('json', $types['allOf']);
		$this->assertSame('json', $types['oneOf']);
		$this->assertSame('json', $types['anyOf']);
		$this->assertSame('string', $types['source']);
		$this->assertSame('boolean', $types['hardValidation']);
		$this->assertSame('boolean', $types['immutable']);
		$this->assertSame('boolean', $types['appendOnly']);
		$this->assertSame('boolean', $types['searchable']);
		$this->assertSame('boolean', $types['smartPickerEnabled']);
		$this->assertSame('datetime', $types['updated']);
		$this->assertSame('datetime', $types['created']);
		$this->assertSame('integer', $types['maxDepth']);
		$this->assertSame('string', $types['owner']);
		$this->assertSame('string', $types['application']);
		$this->assertSame('string', $types['organisation']);
		$this->assertSame('json', $types['authorization']);
		$this->assertSame('datetime', $types['deleted']);
		$this->assertSame('json', $types['configuration']);
		$this->assertSame('json', $types['groups']);
		$this->assertSame('json', $types['hooks']);
	}

	public function testConstructorDefaults(): void {
		$this->assertNull($this->schema->getId());
		$this->assertNull($this->schema->getUuid());
		$this->assertNull($this->schema->getUri());
		$this->assertNull($this->schema->getSlug());
		$this->assertNull($this->schema->getTitle());
		$this->assertNull($this->schema->getDescription());
		$this->assertNull($this->schema->getVersion());
		$this->assertNull($this->schema->getSummary());
		$this->assertNull($this->schema->getIcon());
		$this->assertSame([], $this->schema->getRequired());
		$this->assertSame([], $this->schema->getProperties());
		$this->assertSame([], $this->schema->getArchive());
		$this->assertNull($this->schema->getSource());
		$this->assertTrue($this->schema->isSearchable());
		$this->assertNull($this->schema->getOwner());
		$this->assertNull($this->schema->getApplication());
		$this->assertNull($this->schema->getOrganisation());
	}

	// --- Getters/Setters ---

	public function testSetAndGetUuid(): void {
		$this->schema->setUuid('550e8400-e29b-41d4-a716-446655440000');
		$this->assertSame('550e8400-e29b-41d4-a716-446655440000', $this->schema->getUuid());
	}

	public function testSetAndGetTitle(): void {
		$this->schema->setTitle('My Schema');
		$this->assertSame('My Schema', $this->schema->getTitle());
	}

	public function testSetAndGetUri(): void {
		$this->schema->setUri('https://example.com/schema');
		$this->assertSame('https://example.com/schema', $this->schema->getUri());
	}

	public function testSetAndGetVersion(): void {
		$this->schema->setVersion('1.0.0');
		$this->assertSame('1.0.0', $this->schema->getVersion());
	}

	public function testSetAndGetOwner(): void {
		$this->schema->setOwner('admin');
		$this->assertSame('admin', $this->schema->getOwner());
	}

	public function testSetAndGetSource(): void {
		$this->schema->setSource('https://example.com');
		$this->assertSame('https://example.com', $this->schema->getSource());
	}

	// --- Required ---

	public function testGetRequiredReturnsEmptyArrayOnNull(): void {
		$this->assertSame([], $this->schema->getRequired());
	}

	public function testGetRequiredReturnsArray(): void {
		$this->schema->setRequired(['name', 'email']);
		$this->assertSame(['name', 'email'], $this->schema->getRequired());
	}

	public function testSetRequiredJsonString(): void {
		$this->schema->setRequired('["name","email"]');
		$this->assertSame(['name', 'email'], $this->schema->getRequired());
	}

	public function testSetRequiredInvalidJson(): void {
		$this->schema->setRequired('not-json{');
		$this->assertSame([], $this->schema->getRequired());
	}

	public function testSetRequiredNull(): void {
		$this->schema->setRequired(null);
		$this->assertSame([], $this->schema->getRequired());
	}

	// --- Properties ---

	public function testGetPropertiesReturnsEmptyArrayOnNull(): void {
		$this->assertSame([], $this->schema->getProperties());
	}

	public function testSetAndGetProperties(): void {
		$props = ['name' => ['type' => 'string'], 'age' => ['type' => 'integer']];
		$this->schema->setProperties($props);
		$this->assertSame($props, $this->schema->getProperties());
	}

	// --- Property Authorization ---

	public function testHasPropertyAuthorizationFalseWhenEmpty(): void {
		$this->assertFalse($this->schema->hasPropertyAuthorization());
	}

	public function testHasPropertyAuthorizationFalseWhenNoAuth(): void {
		$this->schema->setProperties(['name' => ['type' => 'string']]);
		$this->assertFalse($this->schema->hasPropertyAuthorization());
	}

	public function testHasPropertyAuthorizationTrue(): void {
		$this->schema->setProperties([
			'name' => ['type' => 'string', 'authorization' => ['read' => ['admin']]],
		]);
		$this->assertTrue($this->schema->hasPropertyAuthorization());
	}

	public function testGetPropertyAuthorizationReturnsNull(): void {
		$this->assertNull($this->schema->getPropertyAuthorization('nonexistent'));
	}

	public function testGetPropertyAuthorizationReturnsRules(): void {
		$auth = ['read' => ['admin']];
		$this->schema->setProperties([
			'secret' => ['type' => 'string', 'authorization' => $auth],
		]);
		$this->assertSame($auth, $this->schema->getPropertyAuthorization('secret'));
	}

	public function testGetPropertyAuthorizationReturnsNullForEmptyAuth(): void {
		$this->schema->setProperties([
			'name' => ['type' => 'string', 'authorization' => []],
		]);
		$this->assertNull($this->schema->getPropertyAuthorization('name'));
	}

	public function testGetPropertiesWithAuthorization(): void {
		$auth = ['read' => ['admin']];
		$this->schema->setProperties([
			'name' => ['type' => 'string'],
			'secret' => ['type' => 'string', 'authorization' => $auth],
			'public' => ['type' => 'string', 'authorization' => []],
		]);
		$result = $this->schema->getPropertiesWithAuthorization();
		$this->assertCount(1, $result);
		$this->assertSame($auth, $result['secret']);
	}

	// --- writeOnly properties (property-level-read-rbac) ---

	public function testHasWriteOnlyPropertiesFalseWhenEmpty(): void {
		$this->assertFalse($this->schema->hasWriteOnlyProperties());
	}

	public function testHasWriteOnlyPropertiesFalseWhenNone(): void {
		$this->schema->setProperties(['name' => ['type' => 'string']]);
		$this->assertFalse($this->schema->hasWriteOnlyProperties());
	}

	public function testHasWriteOnlyPropertiesTrue(): void {
		$this->schema->setProperties([
			'name' => ['type' => 'string'],
			'apiToken' => ['type' => 'string', 'writeOnly' => true],
		]);
		$this->assertTrue($this->schema->hasWriteOnlyProperties());
	}

	public function testGetWriteOnlyProperties(): void {
		$this->schema->setProperties([
			'name' => ['type' => 'string'],
			'apiToken' => ['type' => 'string', 'writeOnly' => true],
			'other' => ['type' => 'string', 'writeOnly' => false],
		]);
		$result = $this->schema->getWriteOnlyProperties();
		$this->assertSame(['apiToken'], $result);
	}

	// --- Archive ---

	public function testGetArchiveReturnsEmptyArrayOnNull(): void {
		$this->assertSame([], $this->schema->getArchive());
	}

	// --- JsonFields ---

	public function testGetJsonFields(): void {
		$jsonFields = $this->schema->getJsonFields();
		$this->assertContains('required', $jsonFields);
		$this->assertContains('properties', $jsonFields);
		$this->assertContains('archive', $jsonFields);
		$this->assertContains('facets', $jsonFields);
		$this->assertContains('authorization', $jsonFields);
		$this->assertContains('configuration', $jsonFields);
		$this->assertContains('groups', $jsonFields);
		$this->assertContains('hooks', $jsonFields);
		$this->assertNotContains('uuid', $jsonFields);
		$this->assertNotContains('title', $jsonFields);
	}

	// --- ValidateProperties ---

	public function testValidatePropertiesEmptyReturnsTrue(): void {
		$validator = $this->createMock(\OCA\OpenRegister\Service\Schemas\PropertyValidatorHandler::class);
		$validator->expects($this->never())->method('validateProperties');
		$this->schema->hydrate(['properties' => []], $validator);
		$this->assertSame([], $this->schema->getProperties());
	}

	public function testValidatePropertiesDelegatesToValidator(): void {
		$props = ['name' => ['type' => 'string']];
		$validator = $this->createMock(\OCA\OpenRegister\Service\Schemas\PropertyValidatorHandler::class);
		$validator->expects($this->once())->method('validateProperties')->with($props)->willReturn(true);
		$this->schema->hydrate(['properties' => $props], $validator);
		$this->assertSame($props, $this->schema->getProperties());
	}

	// --- hasPermission ---

	public function testHasPermissionAdminGroup(): void {
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $this->schema->getAuthorization(), query: $this->grantQuery('admin', 'read')));
	}

	public function testHasPermissionAdminUserGroup(): void {
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $this->schema->getAuthorization(), query: $this->grantQuery('users', 'read', null, 'admin')));
	}

	public function testHasPermissionOwnerMatch(): void {
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $this->schema->getAuthorization(), query: $this->grantQuery('users', 'read', 'user1', null, 'user1')));
	}

	public function testHasPermissionEmptyAuthReturnsTrue(): void {
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $this->schema->getAuthorization(), query: $this->grantQuery('users', 'read')));
	}

	public function testHasPermissionGroupMatch(): void {
		$this->schema->setAuthorization(['read' => ['editors']]);
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $this->schema->getAuthorization(), query: $this->grantQuery('editors', 'read')));
	}

	public function testHasPermissionGroupNoMatch(): void {
		$this->schema->setAuthorization(['read' => ['editors']]);
		$this->assertFalse((new SchemaGrantEvaluator())->allows(authorization: $this->schema->getAuthorization(), query: $this->grantQuery('viewers', 'read')));
	}

	public function testHasPermissionMissingAction(): void {
		// Fail-closed (rbac-default-deny): once a schema declares a non-empty
		// authorization block, an action that isn't explicitly listed (here
		// 'delete', only 'read' is declared) must be denied, not implicitly
		// allowed. See SchemaGrantEvaluator::allows()'s fail-closed comment.
		$this->schema->setAuthorization(['read' => ['editors']]);
		$this->assertFalse((new SchemaGrantEvaluator())->allows(authorization: $this->schema->getAuthorization(), query: $this->grantQuery('viewers', 'delete')));
	}

	public function testHasPermissionComplexEntryWithGroup(): void {
		$this->schema->setAuthorization(['read' => [['group' => 'editors']]]);
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $this->schema->getAuthorization(), query: $this->grantQuery('editors', 'read')));
	}

	public function testHasPermissionComplexEntryWithMatchNotEvaluated(): void {
		$this->schema->setAuthorization(['read' => [['group' => 'editors', 'match' => ['field' => 'val']]]]);
		$this->assertFalse((new SchemaGrantEvaluator())->allows(authorization: $this->schema->getAuthorization(), query: $this->grantQuery('editors', 'read')));
	}

	// --- Hydrate ---

	public function testHydrateBasicFields(): void {
		$data = ['title' => 'Test', 'description' => 'Desc', 'version' => '1.0'];
		$result = CheckedSchema::settled($this->schema->hydrate($data));
		$this->assertSame('Test', $this->schema->getTitle());
		$this->assertSame('Desc', $this->schema->getDescription());
		$this->assertSame('1.0', $this->schema->getVersion());
		$this->assertSame($this->schema, $result);
	}

	public function testHydrateDefaultRequired(): void {
		CheckedSchema::settled($this->schema->hydrate([]));
		$this->assertSame([], $this->schema->getRequired());
	}

	public function testHydrateDefaultHardValidation(): void {
		CheckedSchema::settled($this->schema->hydrate([]));
		$this->assertTrue($this->schema->getHardValidation());
	}

	public function testHydrateExplicitFalseHardValidation(): void {
		CheckedSchema::settled($this->schema->hydrate(['hardValidation' => false]));
		$this->assertFalse($this->schema->getHardValidation());
	}

	public function testHydrateEmptyJsonArraysSetToNull(): void {
		CheckedSchema::settled($this->schema->hydrate(['properties' => [], 'archive' => []]));
		$this->assertSame([], $this->schema->getProperties());
		$this->assertSame([], $this->schema->getArchive());
	}

	public function testHydrateIgnoresInvalidProperties(): void {
		CheckedSchema::settled($this->schema->hydrate(['title' => 'Test', 'nonExistent' => 'ignored']));
		$this->assertSame('Test', $this->schema->getTitle());
	}

	public function testHydrateDateTimeStrings(): void {
		CheckedSchema::settled($this->schema->hydrate(['created' => '2024-01-15T10:30:00+00:00']));
		$this->assertInstanceOf(DateTime::class, $this->schema->getCreated());
		$this->assertSame('2024-01-15T10:30:00+00:00', $this->schema->getCreated()->format(DATE_ATOM));
	}

	public function testHydrateDateTimeObject(): void {
		$dt = new DateTime('2024-01-15');
		CheckedSchema::settled($this->schema->hydrate(['created' => $dt]));
		$this->assertSame($dt, $this->schema->getCreated());
	}

	public function testHydrateInvalidDateTimeString(): void {
		CheckedSchema::settled($this->schema->hydrate(['created' => 'not-a-date']));
		$this->assertNull($this->schema->getCreated());
	}

	public function testHydrateConfigurationJsonString(): void {
		$config = ['objectNameField' => 'name'];
		CheckedSchema::settled($this->schema->hydrate(['configuration' => json_encode($config)]));
		// setConfiguration goes through fallback path (no Server available)
		$result = $this->schema->getConfiguration();
		$this->assertSame($config, $result);
	}

	public function testHydrateWithValidator(): void {
		$props = ['name' => ['type' => 'string']];
		$validator = $this->createMock(\OCA\OpenRegister\Service\Schemas\PropertyValidatorHandler::class);
		$validator->expects($this->once())->method('validateProperties')->with($props)->willReturn(true);
		CheckedSchema::settled($this->schema->hydrate(['properties' => $props], $validator));
	}

	// --- jsonSerialize ---

	public function testJsonSerializeStructure(): void {
		$this->schema->setUuid('test-uuid');
		$this->schema->setTitle('Test');
		$json = $this->schema->jsonSerialize();

		$this->assertArrayHasKey('id', $json);
		$this->assertSame('test-uuid', $json['uuid']);
		$this->assertSame('Test', $json['title']);
		$this->assertArrayHasKey('required', $json);
		$this->assertArrayHasKey('properties', $json);
		$this->assertArrayHasKey('hardValidation', $json);
		$this->assertArrayHasKey('searchable', $json);
		$this->assertArrayHasKey('maxDepth', $json);
		$this->assertArrayHasKey('authorization', $json);
		$this->assertArrayHasKey('configuration', $json);
		$this->assertArrayHasKey('facets', $json);
		$this->assertArrayHasKey('hooks', $json);
		$this->assertArrayHasKey('allOf', $json);
		$this->assertArrayHasKey('oneOf', $json);
		$this->assertArrayHasKey('anyOf', $json);
	}

	public function testJsonSerializeRequiredEnrichment(): void {
		$this->schema->setProperties([
			'name' => ['type' => 'string', 'required' => true],
			'age' => ['type' => 'integer'],
		]);
		$json = $this->schema->jsonSerialize();
		$this->assertContains('name', $json['required']);
		$this->assertNotContains('age', $json['required']);
	}

	public function testJsonSerializeDateFormatting(): void {
		$dt = new DateTime('2024-01-15 10:30:00');
		$this->schema->setCreated($dt);
		$this->schema->setUpdated($dt);
		$json = $this->schema->jsonSerialize();
		$this->assertSame($dt->format('c'), $json['created']);
		$this->assertSame($dt->format('c'), $json['updated']);
	}

	public function testJsonSerializeNullDates(): void {
		$json = $this->schema->jsonSerialize();
		$this->assertNull($json['created']);
		$this->assertNull($json['updated']);
		$this->assertNull($json['deleted']);
	}

	public function testJsonSerializeHooksDefault(): void {
		$json = $this->schema->jsonSerialize();
		$this->assertNull($json['hooks']);
	}

	// --- Slug ---

	public function testSetSlugPreservesCase(): void {
		$this->schema->setSlug('mySchemaSlug');
		$this->assertSame('mySchemaSlug', $this->schema->getSlug());
	}

	public function testSetSlugNull(): void {
		$this->schema->setSlug(null);
		$this->assertNull($this->schema->getSlug());
	}

	// --- Icon ---

	public function testSetAndGetIcon(): void {
		$this->schema->setIcon('mdi-account');
		$this->assertSame('mdi-account', $this->schema->getIcon());
	}

	public function testSetIconNull(): void {
		$this->schema->setIcon(null);
		$this->assertNull($this->schema->getIcon());
	}

	// --- Configuration ---

	public function testGetConfigurationNull(): void {
		$this->assertNull($this->schema->getConfiguration());
	}

	public function testGetConfigurationArray(): void {
		// Use reflection to set directly (bypasses setConfiguration's Server::get)
		$ref = new \ReflectionProperty($this->schema, 'configuration');
		$ref->setAccessible(true);
		$ref->setValue($this->schema, ['objectNameField' => 'name']);
		$this->assertSame(['objectNameField' => 'name'], $this->schema->getConfiguration());
	}

	public function testGetConfigurationJsonString(): void {
		$ref = new \ReflectionProperty($this->schema, 'configuration');
		$ref->setAccessible(true);
		$ref->setValue($this->schema, '{"objectNameField":"name"}');
		$this->assertSame(['objectNameField' => 'name'], $this->schema->getConfiguration());
	}

	public function testSetConfigurationNull(): void {
		$this->schema->setConfiguration(null);
		CheckedSchema::settled($this->schema);
		$this->assertNull($this->schema->getConfiguration());
	}

	public function testSetConfigurationFallbackArray(): void {
		// Server::get will throw, fallback stores as-is
		$this->schema->setConfiguration(['allowFiles' => true]);
		CheckedSchema::settled($this->schema);
		$result = $this->schema->getConfiguration();
		$this->assertIsArray($result);
		$this->assertTrue($result['allowFiles']);
	}

	/**
	 * people-on-objects: the role vocabulary round-trips, a bare string
	 * reads as key and label, and getLinkRoles() normalises both.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/people-on-objects/spec.md#requirement-a-schema-declares-the-roles-its-objects-carry
	 */
	public function testLinkRolesRoundTripAndNormalise(): void {
		$this->schema->setConfiguration(
			[
				'linkRoles' => [
					['key' => 'initiator', 'label' => 'Initiator', 'description' => 'Who asked for it'],
					['key' => 'handler'],
					'advisor',
				],
			]
		);
		CheckedSchema::settled($this->schema);

		$roles = (new VocabularyEntries())->configuredVocabulary(configuration: $this->schema->getConfiguration(), config: 'linkRoles');

		$this->assertSame(['initiator', 'handler', 'advisor'], array_column($roles, 'key'));
		$this->assertSame('Initiator', $roles[0]['label']);
		$this->assertSame('Who asked for it', $roles[0]['description']);
		// A key with no label labels itself, and neither gains a description.
		$this->assertSame('handler', $roles[1]['label']);
		$this->assertArrayNotHasKey('description', $roles[1]);
		$this->assertSame(['key' => 'advisor', 'label' => 'advisor'], $roles[2]);
	}//end testLinkRolesRoundTripAndNormalise()

	/**
	 * people-on-objects: a schema that declares no roles has no vocabulary.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/people-on-objects/spec.md#requirement-a-schema-declares-the-roles-its-objects-carry
	 */
	public function testNoLinkRolesIsAnEmptyVocabulary(): void {
		$this->schema->setConfiguration(['allowFiles' => true]);
		CheckedSchema::settled($this->schema);

		$this->assertSame([], (new VocabularyEntries())->configuredVocabulary(configuration: $this->schema->getConfiguration(), config: 'linkRoles'));
	}//end testNoLinkRolesIsAnEmptyVocabulary()

	/**
	 * people-on-objects: a duplicate key, an empty key and a non-list are
	 * refused, and per-key isolation drops only linkRoles.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/people-on-objects/spec.md#requirement-a-schema-declares-the-roles-its-objects-carry
	 */
	public function testInvalidLinkRolesAreDroppedWithoutLosingTheRest(): void {
		foreach ([
			[['key' => 'handler'], ['key' => 'handler']],
			[['key' => '']],
			[['key' => str_repeat('x', 65)]],
			'not-a-list',
		] as $bad) {
			$this->schema->setConfiguration(['allowFiles' => true, 'linkRoles' => $bad]);
			CheckedSchema::settled($this->schema);
			$configuration = $this->schema->getConfiguration();

			$this->assertArrayNotHasKey('linkRoles', $configuration);
			$this->assertTrue($configuration['allowFiles']);
			$this->assertSame([], (new VocabularyEntries())->configuredVocabulary(configuration: $this->schema->getConfiguration(), config: 'linkRoles'));
		}
	}//end testInvalidLinkRolesAreDroppedWithoutLosingTheRest()

	public function testSetConfigurationFallbackJsonString(): void {
		$this->schema->setConfiguration('{"allowFiles":true}');
		CheckedSchema::settled($this->schema);
		$result = $this->schema->getConfiguration();
		$this->assertIsArray($result);
		$this->assertTrue($result['allowFiles']);
	}

	/**
	 * #419: one invalid config value must not discard the whole configuration.
	 *
	 * An invalid `linkedTypes` entry used to make validateConfigurationArray()
	 * throw, and setConfiguration() propagated the throw — during app import
	 * that throw is swallowed and the schema silently lost its ENTIRE config
	 * (including `x-openregister-mcp`, so no MCP tools derived). The per-key
	 * isolation must drop only the offending key and keep valid siblings.
	 * Within `linkedTypes` only the unknown id goes: the known ids stay.
	 */
	public function testSetConfigurationDropsInvalidValueKeepsRest(): void {
		$this->schema->setConfiguration([
			'objectNameField' => 'name',
			'linkedTypes' => ['mail', 'not-a-real-provider'],
			'x-openregister-mcp' => ['search' => ['enabled' => true]],
		]);
		CheckedSchema::settled($this->schema);
		$result = $this->schema->getConfiguration();
		$this->assertIsArray($result);
		// The unknown id is dropped, the known one kept ...
		$this->assertSame(['mail'], $result['linkedTypes']);
		// ... but valid siblings survive.
		$this->assertSame('name', $result['objectNameField']);
		$this->assertArrayHasKey('x-openregister-mcp', $result);
		// ... and the dropped key is reported for logging.
		$this->assertContains('linkedTypes', $this->schema->consumeDroppedAnnotationKeys());
	}

	/**
	 * #context-chat-provider task 1.1: `x-openregister-contextchat` must be
	 * on the annotation vocabulary allow-list so it round-trips through
	 * setConfiguration() instead of being silently dropped (same
	 * or#460/#462-class bug the allow-list exists to prevent).
	 */
	public function testContextChatAnnotationRoundTrips(): void {
		$this->schema->setConfiguration(['x-openregister-contextchat' => true]);
		CheckedSchema::settled($this->schema);
		$result = $this->schema->getConfiguration();
		$this->assertIsArray($result);
		$this->assertArrayHasKey('x-openregister-contextchat', $result);
		$this->assertTrue($result['x-openregister-contextchat']);
		$this->assertTrue($this->schema->isContextChatIndexingEnabled());
	}

	public function testIsContextChatIndexingEnabledDefaultFalse(): void {
		$this->assertFalse($this->schema->isContextChatIndexingEnabled());
	}

	public function testIsContextChatIndexingEnabledFalseWhenFlagFalse(): void {
		$this->schema->setConfiguration(['x-openregister-contextchat' => false]);
		CheckedSchema::settled($this->schema);
		$this->assertFalse($this->schema->isContextChatIndexingEnabled());
	}

	// --- Searchable ---

	public function testIsSearchableDefaultTrue(): void {
		$this->assertTrue($this->schema->isSearchable());
	}

	public function testSetSearchableFalse(): void {
		$this->schema->setSearchable(false);
		$this->assertFalse($this->schema->isSearchable());
	}

	// --- AppendOnly ---
	// Guards WOO-546 — the migration Version1Date20260511110000 introduced
	// the `append_only` DB column; the Entity property + addType must exist
	// or SchemaMapper row hydration throws "not a valid attribute".

	public function testIsAppendOnlyDefaultFalse(): void {
		$this->assertFalse($this->schema->isAppendOnly());
	}

	public function testSetAppendOnlyTrue(): void {
		$this->schema->setAppendOnly(true);
		$this->assertTrue($this->schema->isAppendOnly());
	}

	public function testSetAppendOnlyFalse(): void {
		$this->schema->setAppendOnly(true);
		$this->schema->setAppendOnly(false);
		$this->assertFalse($this->schema->isAppendOnly());
	}

	// --- SmartPickerEnabled ---
	// Guards WOO-546 — the migration Version1Date20260817120000 introduced
	// the `smart_picker_enabled` DB column; same round-trip contract.

	public function testIsSmartPickerEnabledDefaultFalse(): void {
		$this->assertFalse($this->schema->isSmartPickerEnabled());
	}

	public function testSetSmartPickerEnabledTrue(): void {
		$this->schema->setSmartPickerEnabled(true);
		$this->assertTrue($this->schema->isSmartPickerEnabled());
	}

	public function testSetSmartPickerEnabledFalse(): void {
		$this->schema->setSmartPickerEnabled(true);
		$this->schema->setSmartPickerEnabled(false);
		$this->assertFalse($this->schema->isSmartPickerEnabled());
	}

	// --- __toString ---

	public function testToStringSlugPriority(): void {
		$this->schema->setSlug('mySlug');
		$this->schema->setTitle('My Title');
		$this->assertSame('mySlug', (string)$this->schema);
	}

	public function testToStringTitleFallback(): void {
		$this->schema->setTitle('My Title');
		$this->assertSame('My Title', (string)$this->schema);
	}

	public function testToStringIdFallback(): void {
		$ref = new \ReflectionProperty($this->schema, 'id');
		$ref->setAccessible(true);
		$ref->setValue($this->schema, 42);
		$this->assertSame('Schema #42', (string)$this->schema);
	}

	public function testToStringUnknownFallback(): void {
		$this->assertSame('Schema #unknown', (string)$this->schema);
	}

	// --- Facets ---

	public function testGetFacetsNull(): void {
		$this->assertNull($this->schema->getFacets());
	}

	public function testSetAndGetFacetsArray(): void {
		$facets = ['status' => ['type' => 'enum']];
		$this->schema->setFacets($facets);
		$this->assertSame($facets, $this->schema->getFacets());
	}

	public function testSetFacetsJsonString(): void {
		$this->schema->setFacets('{"status":{"type":"enum"}}');
		$this->assertSame(['status' => ['type' => 'enum']], $this->schema->getFacets());
	}

	public function testSetFacetsInvalidJson(): void {
		$this->schema->setFacets('invalid{');
		$this->assertNull($this->schema->getFacets());
	}

	public function testSetFacetsNull(): void {
		$this->schema->setFacets(['test' => 'val']);
		$this->schema->setFacets(null);
		$this->assertNull($this->schema->getFacets());
	}

	// --- AllOf, OneOf, AnyOf ---

	public function testGetAllOfDefault(): void {
		$this->assertNull($this->schema->getAllOf());
	}

	public function testSetAndGetAllOf(): void {
		$this->schema->setAllOf([1, 2]);
		$this->assertSame([1, 2], $this->schema->getAllOf());
	}

	public function testSetAllOfNull(): void {
		$this->schema->setAllOf([1]);
		$this->schema->setAllOf(null);
		$this->assertNull($this->schema->getAllOf());
	}

	public function testSetAndGetOneOf(): void {
		$this->schema->setOneOf([3, 4]);
		$this->assertSame([3, 4], $this->schema->getOneOf());
	}

	public function testSetAndGetAnyOf(): void {
		$this->schema->setAnyOf([5, 6]);
		$this->assertSame([5, 6], $this->schema->getAnyOf());
	}

	// --- isManagedByConfiguration ---

	public function testIsManagedByConfigurationTrue(): void {
		$ref = new \ReflectionProperty($this->schema, 'id');
		$ref->setAccessible(true);
		$ref->setValue($this->schema, 42);

		$config = new Configuration();
		$config->setSchemas([42, 99]);
		$this->assertTrue($this->schema->isManagedByConfiguration([$config]));
	}

	public function testIsManagedByConfigurationFalse(): void {
		$ref = new \ReflectionProperty($this->schema, 'id');
		$ref->setAccessible(true);
		$ref->setValue($this->schema, 42);

		$config = new Configuration();
		$config->setSchemas([99, 100]);
		$this->assertFalse($this->schema->isManagedByConfiguration([$config]));
	}

	public function testIsManagedByConfigurationEmpty(): void {
		$this->assertFalse($this->schema->isManagedByConfiguration([]));
	}

	public function testIsManagedByConfigurationNullId(): void {
		$config = new Configuration();
		$config->setSchemas([1]);
		$this->assertFalse($this->schema->isManagedByConfiguration([$config]));
	}

	public function testGetManagedByConfigurationReturnsConfig(): void {
		$ref = new \ReflectionProperty($this->schema, 'id');
		$ref->setAccessible(true);
		$ref->setValue($this->schema, 42);

		$config1 = new Configuration();
		$config1->setSchemas([10]);
		$config2 = new Configuration();
		$config2->setSchemas([42]);

		$this->assertSame($config2, $this->schema->getManagedByConfiguration([$config1, $config2]));
	}

	public function testGetManagedByConfigurationReturnsNull(): void {
		$ref = new \ReflectionProperty($this->schema, 'id');
		$ref->setAccessible(true);
		$ref->setValue($this->schema, 42);

		$config = new Configuration();
		$config->setSchemas([10]);
		$this->assertNull($this->schema->getManagedByConfiguration([$config]));
	}

	// --- Full round-trip ---

	public function testHydrateThenSerialize(): void {
		CheckedSchema::settled($this->schema->hydrate([
			'uuid' => 'test-uuid',
			'title' => 'Test Schema',
			'description' => 'A test',
			'version' => '1.0',
			'properties' => ['name' => ['type' => 'string', 'required' => true]],
		]));
		$json = $this->schema->jsonSerialize();
		$this->assertSame('test-uuid', $json['uuid']);
		$this->assertSame('Test Schema', $json['title']);
		$this->assertContains('name', $json['required']);
	}

	// --- Authorization validation ---

	public function testValidateAuthorizationAcceptsCrudActions(): void {
		$this->schema->setAuthorization([
			'create' => ['admin'],
			'read' => ['public'],
			'update' => ['admin'],
			'delete' => ['admin'],
		]);
		$this->assertTrue(CheckedSchema::authorizationIsValid($this->schema));
	}

	public function testValidateAuthorizationAcceptsInheritFromPublicFlag(): void {
		// Regression: inheritFromPublic is a reserved cascade flag, not a CRUD
		// action. Schemas carrying it must still validate (and thus import).
		$this->schema->setAuthorization([
			'inheritFromPublic' => true,
			'read' => ['public'],
		]);
		$this->assertTrue(CheckedSchema::authorizationIsValid($this->schema));
	}

	public function testValidateAuthorizationRejectsNonBooleanInheritFromPublic(): void {
		$this->schema->setAuthorization([
			'inheritFromPublic' => ['public'],
		]);
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage("Authorization flag 'inheritFromPublic' in schema must be a boolean");
		CheckedSchema::authorizationIsValid($this->schema);
	}

	public function testValidateAuthorizationAcceptsABooleanCrossOrganisationMarker(): void {
		$this->schema->setAuthorization([
			'read' => [
				['group' => 'vng-raadpleger', 'crossOrganisation' => true],
				['group' => 'team', 'match' => ['status' => 'open'], 'crossOrganisation' => false],
			],
		]);
		$this->assertTrue(CheckedSchema::authorizationIsValid($this->schema));
	}

	public function testValidateAuthorizationRejectsANonBooleanCrossOrganisationMarker(): void {
		$this->schema->setAuthorization([
			'read' => [['group' => 'hr', 'crossOrganisation' => 'yes']],
		]);
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage(
			"Authorization 'crossOrganisation' for action 'read' in schema must be true or false;"
			. " set it to true only on a rule that may read other organisations' rows"
		);
		CheckedSchema::authorizationIsValid($this->schema);
	}

	public function testValidateAuthorizationRejectsUnknownAction(): void {
		$this->schema->setAuthorization([
			'frobnicate' => ['admin'],
		]);
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage("Invalid authorization action 'frobnicate'");
		CheckedSchema::authorizationIsValid($this->schema);
	}

	/**
	 * The GrantQuery SchemaGrantEvaluator::allows() takes, built from the group, action, actor and object fields.
	 *
	 * @return GrantQuery
	 */
	private function grantQuery(
		string $groupId,
		string $action,
		?string $userId = null,
		?string $userGroup = null,
		?string $objectOwner = null,
		?array $objectData = null,
		?string $objectOrganisation = null,
		?string $activeOrganisation = null,
	): GrantQuery {
		return new GrantQuery(
			groupId: $groupId,
			action: $action,
			actor: new GrantActor(userId: $userId, userGroup: $userGroup, activeOrganisation: $activeOrganisation),
			object: new GrantObject(owner: $objectOwner, data: $objectData, organisation: $objectOrganisation)
		);
	}
}
