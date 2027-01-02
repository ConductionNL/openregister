<?php

/**
 * Schema.org Import JSON-LD Output Test
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Service\SchemaImport
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/specs/schema-import/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\JsonLd\JsonLdContextService;
use OCA\OpenRegister\Service\JsonLd\JsonLdSerializer;
use OCA\OpenRegister\Service\SchemaImport\ImportOptions;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderPresets;
use OCA\OpenRegister\Service\SchemaImport\SchemaOrgImporter;
use OCA\OpenRegister\Service\SchemaImport\SchemaOrgSnapshot;
use OCA\OpenRegister\Service\SchemaImport\SourceReference;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;

/**
 * An object of a schema imported from schema:Person serialises as Schema.org JSON-LD.
 */
class SchemaOrgImportJsonLdOutputTest extends TestCase {
	public function testJsonLdOutputOfAnImportedTypeIsSchemaOrgConformant(): void {
		$snapshot = new SchemaOrgSnapshot(dirname(__DIR__, 4) . '/lib/Resources/schemaorg/schemaorg-current-https.jsonld', 'test-version');
		$imported = (new SchemaOrgImporter($snapshot))->import(
			new SourceReference((new SchemaProviderPresets())->get('schemaorg'), 'Person'),
			new ImportOptions(['propertySubset' => ['givenName', 'email']])
		);
		$definition = $imported->toSchemaArray();

		$schema = new Schema();
		$schema->setId(7);
		$schema->setSlug('person');
		$schema->setProperties($definition['properties']);
		$schema->setConfiguration($definition['configuration']);
		$register = new Register();
		$register->setSlug('people');

		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRouteAbsolute')->willReturnCallback(
			static fn (string $route, array $params = []): string => 'https://nc.test/' . $route . '/' . implode('/', $params)
		);
		$contexts = new JsonLdContextService($urls);
		$uri = 'https://nc.test/api/objects/people/person/1';
		$document = (new JsonLdSerializer($contexts, $urls))->serializeIn(
			renderedObject: [
				'givenName' => 'Ada',
				'email' => 'ada@example.org',
				'@self' => ['id' => '1', 'uri' => $uri, 'register' => 'people', 'schema' => 'person'],
			],
			table: new RegisterSchema(register: $register, schema: $schema)
		);

		$thing = $document['@graph'][0];
		$this->assertSame($uri . '#this', $thing['@id']);
		$this->assertSame('https://schema.org/Person', $thing['@type']);
		$this->assertSame('Ada', $thing['givenName']);

		$context = $contexts->buildSchemaContext($register, $schema);
		$this->assertSame('https://schema.org/givenName', self::iri(term: $context['givenName']));
		$this->assertSame('https://schema.org/email', self::iri(term: $context['email']));
	}

	/**
	 * The IRI a context term maps to, in its string or `{"@id": ...}` form.
	 *
	 * @param mixed $term The context entry.
	 *
	 * @return mixed
	 */
	private static function iri(mixed $term): mixed {
		if (is_array($term) === true) {
			return $term['@id'] ?? null;
		}

		return $term;
	}
}
