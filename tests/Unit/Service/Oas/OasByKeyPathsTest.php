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
		$this->assertNull(actual: OasByKeyPaths::pathItem(schema: $this->schema(configuration: []), itemPath: $this->itemPath()));

		$reportOnly = ['uniqueConstraints' => [['name' => 'k', 'properties' => ['code'], 'action' => 'report', 'identity' => true]]];
		$this->assertNull(actual: OasByKeyPaths::pathItem(schema: $this->schema(configuration: $reportOnly), itemPath: $this->itemPath()));

		$notIdentity = ['uniqueConstraints' => [['name' => 'k', 'properties' => ['code'], 'action' => 'refuse']]];
		$this->assertNull(actual: OasByKeyPaths::pathItem(schema: $this->schema(configuration: $notIdentity), itemPath: $this->itemPath()));
	}//end testASchemaWithoutAnIdentityHasNoByKeyPath()

	/**
	 * An object without configuration accessors is read as a schema without an identity.
	 *
	 * @return void
	 */
	public function testAnObjectWithoutAccessorsHasNoByKeyPath(): void {
		$this->assertNull(actual: OasByKeyPaths::pathItem(schema: new \stdClass(), itemPath: $this->itemPath()));
	}//end testAnObjectWithoutAccessorsHasNoByKeyPath()

	/**
	 * Only the four item methods the by-key routes serve are carried over.
	 *
	 * @return void
	 */
	public function testOnlyTheServedMethodsAreCarriedOver(): void {
		$item = OasByKeyPaths::pathItem(schema: $this->identitySchema(), itemPath: $this->itemPath() + ['post' => ['operationId' => 'x']]);

		$this->assertSame(expected: ['get', 'put', 'patch', 'delete'], actual: array_keys(array: $item));

		$onlyGet = OasByKeyPaths::pathItem(schema: $this->identitySchema(), itemPath: ['get' => $this->operation(id: 'getZaak')]);
		$this->assertSame(expected: ['get'], actual: array_keys(array: $onlyGet));
	}//end testOnlyTheServedMethodsAreCarriedOver()

	/**
	 * The id path parameter gives way to one required query parameter per key property, in declared order and typed.
	 *
	 * @return void
	 */
	public function testTheKeyPropertiesReplaceTheIdParameter(): void {
		$get = OasByKeyPaths::pathItem(schema: $this->identitySchema(), itemPath: $this->itemPath())['get'];

		$names = array_column(array: $get['parameters'], column_key: 'name');
		$this->assertSame(expected: ['gemeentecode', 'volgnummer', 'jaar', '_extend'], actual: $names);
		$this->assertNotContains(needle: 'id', haystack: $names);

		$this->assertSame(expected: 'query', actual: $get['parameters'][0]['in']);
		$this->assertTrue(condition: $get['parameters'][0]['required']);
		$this->assertSame(expected: ['type' => 'string'], actual: $get['parameters'][0]['schema']);
		$this->assertSame(expected: ['type' => 'integer'], actual: $get['parameters'][1]['schema']);
		$this->assertSame(expected: ['type' => 'number'], actual: $get['parameters'][2]['schema']);
		$this->assertSame(expected: 'Value of the key property volgnummer.', actual: $get['parameters'][1]['description']);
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

		$this->assertSame(expected: ['type' => 'string'], actual: $parameters[0]['schema']);
		$this->assertSame(expected: ['type' => 'string'], actual: $parameters[1]['schema']);
	}//end testAnUndefinedOrOtherTypedKeyPropertyIsAString()

	/**
	 * Each operation gets a distinct id, a summary and a description naming the identity.
	 *
	 * @return void
	 */
	public function testTheOperationIsRenamedAndNamesTheIdentity(): void {
		$put = OasByKeyPaths::pathItem(schema: $this->identitySchema(), itemPath: $this->itemPath())['put'];

		$this->assertSame(expected: 'putZaakByKey', actual: $put['operationId']);
		$this->assertSame(expected: 'Update a zaak by its key', actual: $put['summary']);
		$this->assertSame(expected: 'Replaces the object. Addressed by the identity "zaaksleutel" instead of the id.', actual: $put['description']);

		$bare = OasByKeyPaths::pathItem(schema: $this->identitySchema(), itemPath: ['patch' => []])['patch'];
		$this->assertSame(expected: 'ByKey', actual: $bare['operationId']);
		$this->assertSame(expected: 'Addressed by the identity "zaaksleutel" instead of the id.', actual: $bare['description']);
	}//end testTheOperationIsRenamedAndNamesTheIdentity()

	/**
	 * The key's own 400 and 409 join the responses, the 404 is reworded, and all three reuse the 404's body.
	 *
	 * @return void
	 */
	public function testTheKeyErrorResponsesReuseTheNotFoundBody(): void {
		$get = OasByKeyPaths::pathItem(schema: $this->identitySchema(), itemPath: $this->itemPath())['get'];

		$this->assertSame(expected: [200, 404, 400, 409], actual: array_keys(array: $get['responses']));
		$this->assertSame(expected: ['description' => 'The zaak.'], actual: $get['responses']['200']);
		$this->assertSame(expected: 'A value of the key is missing.', actual: $get['responses']['400']['description']);
		$this->assertSame(expected: 'More than one object has this key.', actual: $get['responses']['409']['description']);
		$this->assertSame(expected: 'No object has this key, or the schema declares no identity.', actual: $get['responses']['404']['description']);
		foreach (['400', '404', '409'] as $status) {
			$this->assertSame(expected: ['application/problem+json' => ['schema' => ['type' => 'object']]], actual: $get['responses'][$status]['content']);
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
		$this->assertSame(expected: $error, actual: $delete['responses']['400']['content']);
		$this->assertSame(expected: $error, actual: $delete['responses']['404']['content']);
		$this->assertSame(expected: $error, actual: $delete['responses']['409']['content']);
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

		$this->assertSame(expected: ['description' => 'Invalid body.'], actual: $patch['responses']['400']);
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
