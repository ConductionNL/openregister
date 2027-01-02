<?php

/**
 * Unit tests for DerivedToolDescriptors: the id, description, input and output schema of a derived tool.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Mcp\BuiltIn
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/ai-mcp/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp\BuiltIn;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Mcp\BuiltIn\DerivedToolDefinition;
use OCA\OpenRegister\Mcp\BuiltIn\DerivedToolDescriptors;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * Every verb's descriptor, the declared overrides and hints, and the JSON Schema clean-up of published properties.
 */
class DerivedToolDescriptorsTest extends TestCase {

	/**
	 * The descriptors under test, for the app "pipelinq".
	 *
	 * @var DerivedToolDescriptors
	 */
	private DerivedToolDescriptors $descriptors;

	/**
	 * Build the descriptors.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->descriptors = new DerivedToolDescriptors(appId: 'pipelinq');
	}//end setUp()

	/**
	 * A schema with the given properties and required list.
	 *
	 * @param array<string, mixed> $properties The properties.
	 * @param array<int, string>   $required   The required names.
	 *
	 * @return Schema The schema.
	 */
	private function schema(array $properties, array $required=[]): Schema {
		$schema = new Schema();
		$schema->setProperties($properties);
		$schema->setRequired(required: $required);

		return $schema;
	}//end schema()

	/**
	 * The descriptor of one verb on a schema.
	 *
	 * @param string               $verb       The verb.
	 * @param array<string, mixed> $properties The schema's properties.
	 * @param array<string, mixed> $verbConfig The verb's declared config.
	 * @param array<int, string>   $required   The schema's required names.
	 *
	 * @return array<string, mixed> The descriptor.
	 */
	private function describe(string $verb, array $properties=[], array $verbConfig=[], array $required=[]): array {
		return $this->descriptors->descriptor(
			tool: new DerivedToolDefinition(
				schema: $this->schema(properties: $properties, required: $required),
				slug: 'lead',
				verb: $verb,
				verbConfig: $verbConfig
			)
		);
	}//end describe()

	/**
	 * The id joins app, slug and verb, and the three parts are carried as fields too.
	 *
	 * @return void
	 */
	public function testTheIdAndItsPartsAreCarried(): void {
		$descriptor = $this->describe(verb: 'get');

		self::assertSame(expected: 'pipelinq.lead.get', actual: $descriptor['id']);
		self::assertSame(expected: 'lead_get', actual: $descriptor['name']);
		self::assertSame(expected: 'pipelinq', actual: $descriptor['app']);
		self::assertSame(expected: 'lead', actual: $descriptor['subject']);
		self::assertSame(expected: 'get', actual: $descriptor['action']);
	}//end testTheIdAndItsPartsAreCarried()

	/**
	 * The generated description of each verb.
	 *
	 * @return array<string, array{0: string, 1: string}> Verb and description.
	 */
	public static function verbDescriptions(): array {
		return [
			'search' => ['search', 'Search lead objects in pipelinq.'],
			'get'    => ['get', 'Get a single lead object by id in pipelinq.'],
			'create' => ['create', 'Create a lead object in pipelinq.'],
			'update' => ['update', 'Update a lead object in pipelinq.'],
			'delete' => ['delete', 'Delete a lead object in pipelinq.'],
			'other'  => ['archive', 'Archive lead objects in pipelinq.'],
		];
	}//end verbDescriptions()

	/**
	 * Without an override, each verb gets its own generated description.
	 *
	 * @param string $verb     The verb.
	 * @param string $expected The description.
	 *
	 * @return void
	 */
	#[DataProvider('verbDescriptions')]
	public function testEachVerbHasItsGeneratedDescription(string $verb, string $expected): void {
		self::assertSame(expected: $expected, actual: $this->describe(verb: $verb)['description']);
	}//end testEachVerbHasItsGeneratedDescription()

	/**
	 * A declared description replaces the generated one; an empty one does not.
	 *
	 * @return void
	 */
	public function testADeclaredDescriptionWinsUnlessEmpty(): void {
		self::assertSame(expected: 'Find leads.', actual: $this->describe(verb: 'search', verbConfig: ['description' => 'Find leads.'])['description']);
		$empty = $this->describe(verb: 'search', verbConfig: ['description' => '']);
		self::assertSame(expected: 'Search lead objects in pipelinq.', actual: $empty['description']);
	}//end testADeclaredDescriptionWinsUnlessEmpty()

	/**
	 * Get and delete take only the object id.
	 *
	 * @return void
	 */
	public function testGetAndDeleteTakeOnlyTheId(): void {
		$expected = [
			'type'       => 'object',
			'properties' => ['id' => ['type' => 'string', 'description' => 'Object id or uuid.']],
			'required'   => ['id'],
		];

		self::assertSame(expected: $expected, actual: $this->describe(verb: 'get', properties: ['name' => ['type' => 'string']])['inputSchema']);
		self::assertSame(expected: $expected, actual: $this->describe(verb: 'delete', properties: ['name' => ['type' => 'string']])['inputSchema']);
	}//end testGetAndDeleteTakeOnlyTheId()

	/**
	 * An unknown verb takes an empty object whose properties serialise as a JSON object.
	 *
	 * @return void
	 */
	public function testAnUnknownVerbTakesAnEmptyObject(): void {
		$input = $this->describe(verb: 'archive')['inputSchema'];

		self::assertSame(expected: 'object', actual: $input['type']);
		self::assertInstanceOf(expected: stdClass::class, actual: $input['properties']);
		self::assertSame(expected: '{"type":"object","properties":{}}', actual: json_encode($input));
	}//end testAnUnknownVerbTakesAnEmptyObject()

	/**
	 * Search offers only the declared filters that exist, plus the page window and the projection.
	 *
	 * @return void
	 */
	public function testSearchOffersOnlyTheDeclaredFilters(): void {
		$input = $this->describe(
			verb: 'search',
			properties: [
				'status' => ['type' => 'string', 'enum' => ['open', 'won']],
				'client' => ['type' => 'string', 'format' => 'uuid', '$ref' => 'client'],
				'notes'  => ['type' => 'string'],
			],
			verbConfig: ['filters' => ['status', 'client', 'missing', 42]]
		)['inputSchema'];

		self::assertSame(expected: ['filters', 'page', 'pageSize', 'fields'], actual: array_keys($input['properties']));
		$filters = $input['properties']['filters'];
		self::assertFalse(condition: $filters['additionalProperties']);
		self::assertSame(
			expected: [
				'status' => ['type' => 'string', 'enum' => ['open', 'won']],
				'client' => ['type' => 'string', 'format' => 'uuid'],
			],
			actual: $filters['properties']
		);
		self::assertSame(expected: 'Results per page (default 20, max 100).', actual: $input['properties']['pageSize']['description']);
		self::assertSame(expected: ['type' => 'string'], actual: $input['properties']['fields']['items']);
	}//end testSearchOffersOnlyTheDeclaredFilters()

	/**
	 * A search without filters, or with filters that are not a list, offers an empty filter object.
	 *
	 * @return void
	 */
	public function testSearchWithoutUsableFiltersOffersAnEmptyFilterObject(): void {
		foreach ([[], ['filters' => 'status']] as $config) {
			$input   = $this->describe(verb: 'search', properties: ['status' => ['type' => 'string']], verbConfig: $config)['inputSchema'];
			$filters = $input['properties']['filters'];
			self::assertInstanceOf(expected: stdClass::class, actual: $filters['properties']);
		}
	}//end testSearchWithoutUsableFiltersOffersAnEmptyFilterObject()

	/**
	 * Create publishes every property, cleaned, with the schema's required list.
	 *
	 * @return void
	 */
	public function testCreatePublishesCleanPropertiesAndTheRequiredList(): void {
		$input = $this->describe(
			verb: 'create',
			properties: [
				'title'  => ['type' => 'string', 'maxLength' => 80, 'x-custom' => true],
				'client' => ['$ref' => 'client', 'format' => 'uuid'],
				'tags'   => ['type' => 'array', 'items' => ['type' => 'string', '$ref' => 'tag']],
				'odd'    => 'not-a-definition',
			],
			required: ['title']
		)['inputSchema'];

		self::assertSame(expected: ['title'], actual: $input['required']);
		self::assertSame(
			expected: [
				'title'  => ['type' => 'string', 'maxLength' => 80],
				'client' => ['format' => 'uuid', 'type' => 'string'],
				'tags'   => ['type' => 'array', 'items' => ['type' => 'string']],
				'odd'    => ['type' => 'string'],
			],
			actual: $input['properties']
		);
	}//end testCreatePublishesCleanPropertiesAndTheRequiredList()

	/**
	 * Nested object properties are cleaned too, and an enum alone needs no invented type.
	 *
	 * @return void
	 */
	public function testNestedPropertiesAreCleanedAndAnEnumKeepsNoType(): void {
		$input = $this->describe(
			verb: 'create',
			properties: [
				'address' => [
					'type'       => 'object',
					'properties' => [
						'city' => ['type' => 'string', '$ref' => 'city'],
						'kind' => ['enum' => ['home', 'work']],
					],
				],
			]
		)['inputSchema'];

		self::assertSame(
			expected: [
				'type'       => 'object',
				'properties' => [
					'city' => ['type' => 'string'],
					'kind' => ['enum' => ['home', 'work']],
				],
			],
			actual: $input['properties']['address']
		);
	}//end testNestedPropertiesAreCleanedAndAnEnumKeepsNoType()

	/**
	 * Create on a schema without properties still serialises its properties as a JSON object.
	 *
	 * @return void
	 */
	public function testCreateWithoutPropertiesSerialisesAnObject(): void {
		$input = $this->describe(verb: 'create')['inputSchema'];

		self::assertInstanceOf(expected: stdClass::class, actual: $input['properties']);
		self::assertSame(expected: [], actual: $input['required']);
	}//end testCreateWithoutPropertiesSerialisesAnObject()

	/**
	 * Update requires only the id, followed by every cleaned property.
	 *
	 * @return void
	 */
	public function testUpdateRequiresOnlyTheId(): void {
		$input = $this->describe(
			verb: 'update',
			properties: ['title' => ['type' => 'string', '$ref' => 'x']],
			required: ['title']
		)['inputSchema'];

		self::assertSame(expected: ['id'], actual: $input['required']);
		self::assertSame(expected: ['id', 'title'], actual: array_keys($input['properties']));
		self::assertSame(expected: ['type' => 'string'], actual: $input['properties']['title']);
	}//end testUpdateRequiresOnlyTheId()

	/**
	 * Search and get publish the result envelope; write verbs publish no output schema.
	 *
	 * @return void
	 */
	public function testOnlyReadVerbsPublishAnOutputSchema(): void {
		$search = $this->describe(verb: 'search', properties: ['title' => ['type' => 'string']]);
		self::assertSame(expected: ['results', 'total', 'hasMore'], actual: array_keys($search['outputSchema']['properties']));
		self::assertSame(expected: 'boolean', actual: $search['outputSchema']['properties']['hasMore']['type']);

		self::assertSame(expected: ['type' => 'object'], actual: $this->describe(verb: 'get')['outputSchema']);

		foreach (['create', 'update', 'delete', 'archive'] as $verb) {
			self::assertArrayNotHasKey(key: 'outputSchema', array: $this->describe(verb: $verb), message: $verb);
		}
	}//end testOnlyReadVerbsPublishAnOutputSchema()

	/**
	 * Declared hints, scope and reach are carried as declared; undeclared ones are left out.
	 *
	 * @return void
	 */
	public function testDeclaredHintsScopeAndReachAreCarried(): void {
		$declared = $this->describe(
			verb: 'delete',
			verbConfig: [
				'readOnlyHint'    => false,
				'destructiveHint' => true,
				'idempotentHint'  => true,
				'scope'           => 'write',
				'reach'           => 'own',
				'unrelated'       => 'ignored',
			]
		);

		self::assertFalse(condition: $declared['readOnlyHint']);
		self::assertTrue(condition: $declared['destructiveHint']);
		self::assertTrue(condition: $declared['idempotentHint']);
		self::assertSame(expected: 'write', actual: $declared['scope']);
		self::assertSame(expected: 'own', actual: $declared['reach']);
		self::assertArrayNotHasKey(key: 'unrelated', array: $declared);

		$bare = $this->describe(verb: 'delete');
		foreach (['readOnlyHint', 'destructiveHint', 'idempotentHint', 'scope', 'reach'] as $key) {
			self::assertArrayNotHasKey(key: $key, array: $bare, message: $key);
		}
	}//end testDeclaredHintsScopeAndReachAreCarried()
}//end class
