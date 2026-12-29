<?php

/**
 * The by-key item operations a schema with an identity adds to the OpenAPI document.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Oas
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-modelling-composite-identity/specs/objects-crud/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Oas;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Oas\OasByKeyPaths;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for OasByKeyPaths.
 */
class OasByKeyPathsTest extends TestCase {

	/**
	 * A schema without an identity gets no by-key path item.
	 *
	 * @return void
	 */
	public function testASchemaWithoutAnIdentityHasNoByKeyPath(): void {
		$this->assertNull(OasByKeyPaths::pathItem(schema: $this->schema(configuration: []), itemPath: $this->itemPath()));

		$reportOnly = ['uniqueConstraints' => [['name' => 'k', 'properties' => ['code'], 'action' => 'report', 'identity' => true]]];
		$this->assertNull(OasByKeyPaths::pathItem(schema: $this->schema(configuration: $reportOnly), itemPath: $this->itemPath()));

		$notIdentity = ['uniqueConstraints' => [['name' => 'k', 'properties' => ['code'], 'action' => 'refuse']]];
		$this->assertNull(OasByKeyPaths::pathItem(schema: $this->schema(configuration: $notIdentity), itemPath: $this->itemPath()));
	}//end testASchemaWithoutAnIdentityHasNoByKeyPath()

	/**
	 * An object without configuration accessors is read as a schema without an identity.
	 *
	 * @return void
	 */
	public function testAnObjectWithoutAccessorsHasNoByKeyPath(): void {
		$this->assertNull(OasByKeyPaths::pathItem(schema: new \stdClass(), itemPath: $this->itemPath()));
	}//end testAnObjectWithoutAccessorsHasNoByKeyPath()

	/**
	 * A configuration getter that gives no array is read as no configuration, so no identity.
	 *
	 * @return void
	 */
	public function testAConfigurationThatIsNoArrayHasNoByKeyPath(): void {
		$schema = new class {
			/**
			 * A configuration that is not an array.
			 *
			 * @return string
			 */
			public function getConfiguration(): string {
				return 'not a configuration';
			}//end getConfiguration()
		};

		$this->assertNull(OasByKeyPaths::pathItem(schema: $schema, itemPath: $this->itemPath()));
	}//end testAConfigurationThatIsNoArrayHasNoByKeyPath()

	/**
	 * Only the four item methods the by-key routes serve are carried over.
	 *
	 * @return void
	 */
	public function testOnlyTheServedMethodsAreCarriedOver(): void {
		$item = OasByKeyPaths::pathItem(schema: $this->identitySchema(), itemPath: $this->itemPath() + ['post' => ['operationId' => 'x']]);

		$this->assertSame(['get', 'put', 'patch', 'delete'], array_keys(array: $item));

		$onlyGet = OasByKeyPaths::pathItem(schema: $this->identitySchema(), itemPath: ['get' => $this->operation(id: 'getZaak')]);
		$this->assertSame(['get'], array_keys(array: $onlyGet));
	}//end testOnlyTheServedMethodsAreCarriedOver()

	/**
	 * The id path parameter gives way to one required query parameter per key property, in declared order and typed.
	 *
	 * @return void
	 */
	public function testTheKeyPropertiesReplaceTheIdParameter(): void {
		$get = OasByKeyPaths::pathItem(schema: $this->identitySchema(), itemPath: $this->itemPath())['get'];

		$names = array_column(array: $get['parameters'], column_key: 'name');
		$this->assertSame(['gemeentecode', 'volgnummer', 'jaar', '_extend'], $names);
		$this->assertNotContains('id', $names);

		$this->assertSame('query', $get['parameters'][0]['in']);
		$this->assertTrue($get['parameters'][0]['required']);
		$this->assertSame(['type' => 'string'], $get['parameters'][0]['schema']);
		$this->assertSame(['type' => 'integer'], $get['parameters'][1]['schema']);
		$this->assertSame(['type' => 'number'], $get['parameters'][2]['schema']);
		$this->assertSame('Value of the key property volgnummer.', $get['parameters'][1]['description']);
	}//end testTheKeyPropertiesReplaceTheIdParameter()

	/**
	 * A key property the schema does not define, or defines with a non-numeric type, is a string parameter.
	 *
	 * @return void
	 */
	public function testAnUndefinedOrOtherTypedKeyPropertyIsAString(): void {
		$schema = $this->schema(
			configuration: ['uniqueConstraints' => [['name' => 'k', 'properties' => ['onbekend', 'actief'], 'action' => 'refuse', 'identity' => true]]],
			properties: ['actief' => ['type' => 'boolean']]
		);

		$parameters = OasByKeyPaths::pathItem(schema: $schema, itemPath: $this->itemPath())['delete']['parameters'];

		$this->assertSame(['type' => 'string'], $parameters[0]['schema']);
		$this->assertSame(['type' => 'string'], $parameters[1]['schema']);
	}//end testAnUndefinedOrOtherTypedKeyPropertyIsAString()

	/**
	 * Each operation gets a distinct id, a summary and a description naming the identity.
	 *
	 * @return void
	 */
	public function testTheOperationIsRenamedAndNamesTheIdentity(): void {
		$put = OasByKeyPaths::pathItem(schema: $this->identitySchema(), itemPath: $this->itemPath())['put'];

		$this->assertSame('putZaakByKey', $put['operationId']);
		$this->assertSame('Update a zaak by its key', $put['summary']);
		$this->assertSame('Replaces the object. Addressed by the identity "zaaksleutel" instead of the id.', $put['description']);

		$bare = OasByKeyPaths::pathItem(schema: $this->identitySchema(), itemPath: ['patch' => []])['patch'];
		$this->assertSame('ByKey', $bare['operationId']);
		$this->assertSame('Addressed by the identity "zaaksleutel" instead of the id.', $bare['description']);
	}//end testTheOperationIsRenamedAndNamesTheIdentity()

	/**
	 * The key's own 400 and 409 join the responses, the 404 is reworded, and all three reuse the 404's body.
	 *
	 * @return void
	 */
	public function testTheKeyErrorResponsesReuseTheNotFoundBody(): void {
		$get = OasByKeyPaths::pathItem(schema: $this->identitySchema(), itemPath: $this->itemPath())['get'];

		$this->assertSame([200, 404, 400, 409], array_keys(array: $get['responses']));
		$this->assertSame(['description' => 'The zaak.'], $get['responses']['200']);
		$this->assertSame('A value of the key is missing.', $get['responses']['400']['description']);
		$this->assertSame('More than one object has this key.', $get['responses']['409']['description']);
		$this->assertSame('No object has this key, or the schema declares no identity.', $get['responses']['404']['description']);
		foreach (['400', '404', '409'] as $status) {
			$this->assertSame(['application/problem+json' => ['schema' => ['type' => 'object']]], $get['responses'][$status]['content']);
		}
	}//end testTheKeyErrorResponsesReuseTheNotFoundBody()

	/**
	 * Without a 404 body to reuse, the error responses name the document's Error schema.
	 *
	 * @return void
	 */
	public function testWithoutANotFoundBodyTheErrorSchemaIsUsed(): void {
		$delete = OasByKeyPaths::pathItem(schema: $this->identitySchema(), itemPath: ['delete' => ['operationId' => 'deleteZaak']])['delete'];

		$error = ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]];
		$this->assertSame($error, $delete['responses']['400']['content']);
		$this->assertSame($error, $delete['responses']['404']['content']);
		$this->assertSame($error, $delete['responses']['409']['content']);
	}//end testWithoutANotFoundBodyTheErrorSchemaIsUsed()

	/**
	 * A declared 400 or 409 is kept; only the 404 is always replaced.
	 *
	 * @return void
	 */
	public function testADeclaredBadRequestIsKept(): void {
		$operation = $this->operation(id: 'patchZaak');
		$operation['responses']['400'] = ['description' => 'Invalid body.'];

		$patch = OasByKeyPaths::pathItem(schema: $this->identitySchema(), itemPath: ['patch' => $operation])['patch'];

		$this->assertSame(['description' => 'Invalid body.'], $patch['responses']['400']);
	}//end testADeclaredBadRequestIsKept()

	/**
	 * A real schema entity with the given configuration and properties.
	 *
	 * @param array<string, mixed> $configuration The configuration.
	 * @param array<string, mixed> $properties    The property definitions.
	 *
	 * @return Schema
	 */
	private function schema(array $configuration, array $properties=[]): Schema {
		$schema = new Schema();
		$schema->setConfiguration($configuration);
		$schema->setProperties($properties);

		return $schema;
	}//end schema()

	/**
	 * A schema whose identity is gemeentecode + volgnummer + jaar.
	 *
	 * @return Schema
	 */
	private function identitySchema(): Schema {
		return $this->schema(
			configuration: [
				'uniqueConstraints' => [
					['name' => 'zaaksleutel', 'properties' => ['gemeentecode', 'volgnummer', 'jaar'], 'action' => 'refuse', 'identity' => true],
				],
			],
			properties: [
				'gemeentecode' => ['type' => 'string'],
				'volgnummer' => ['type' => 'integer'],
				'jaar' => ['type' => 'number'],
			]
		);
	}//end identitySchema()

	/**
	 * The finished `.../{id}` path item with all four item methods.
	 *
	 * @return array<string, mixed>
	 */
	private function itemPath(): array {
		$put = $this->operation(id: 'putZaak');
		$put['summary']     = 'Update a zaak';
		$put['description'] = 'Replaces the object.';

		return [
			'get' => $this->operation(id: 'getZaak'),
			'put' => $put,
			'patch' => $this->operation(id: 'patchZaak'),
			'delete' => $this->operation(id: 'deleteZaak'),
		];
	}//end itemPath()

	/**
	 * One `.../{id}` operation with an id path parameter, a query parameter and a 404 body.
	 *
	 * @param string $id The operation id.
	 *
	 * @return array<string, mixed>
	 */
	private function operation(string $id): array {
		return [
			'operationId' => $id,
			'summary' => 'Read a zaak',
			'parameters' => [
				['name' => 'id', 'in' => 'path', 'required' => true],
				['name' => '_extend', 'in' => 'query'],
			],
			'responses' => [
				'200' => ['description' => 'The zaak.'],
				'404' => ['description' => 'Not found.', 'content' => ['application/problem+json' => ['schema' => ['type' => 'object']]]],
			],
		];
	}//end operation()
}//end class
