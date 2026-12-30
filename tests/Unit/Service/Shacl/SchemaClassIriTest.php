<?php

/**
 * SchemaClassIri: the class IRI a schema's shapes are matched against.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Shacl
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Shacl;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Shacl\SchemaClassIri;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The IRI is `x-rdf-class`, else an absolute `jsonld.type`, else none.
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
#[CoversClass(SchemaClassIri::class)]
final class SchemaClassIriTest extends TestCase {

	/**
	 * @return array<string, array{0: array<string, mixed>|null, 1: string|null}>
	 */
	public static function configurations(): array {
		return [
			'x-rdf-class is the IRI'                      => [['x-rdf-class' => 'https://example.org/Person'], 'https://example.org/Person'],
			'an absolute jsonld type is the IRI'          => [['jsonld' => ['type' => 'https://example.org/Person']], 'https://example.org/Person'],
			'x-rdf-class wins over the jsonld type'       => [
				['x-rdf-class' => 'https://example.org/A', 'jsonld' => ['type' => 'https://example.org/B']],
				'https://example.org/A',
			],
			'a relative x-rdf-class falls to jsonld type' => [
				['x-rdf-class' => 'Person', 'jsonld' => ['type' => 'urn:example:Person']],
				'urn:example:Person',
			],
			'a relative jsonld type is no IRI'            => [['jsonld' => ['type' => 'Person']], null],
			'a non-string x-rdf-class is no IRI'          => [['x-rdf-class' => ['https://example.org/Person']], null],
			'a jsonld that is not an array is ignored'    => [['jsonld' => 'https://example.org/Person'], null],
			'an empty configuration has none'             => [[], null],
			'no configuration has none'                   => [null, null],
		];
	}//end configurations()

	/**
	 * @param array<string, mixed>|null $configuration The schema configuration.
	 * @param string|null               $expected      The IRI, or null.
	 *
	 * @return void
	 */
	#[DataProvider('configurations')]
	public function testTheSchemaNamesItsClassIri(?array $configuration, ?string $expected): void {
		$schema = new Schema();
		$schema->setConfiguration($configuration);

		$this->assertSame($expected, (new SchemaClassIri())->of(schema: $schema));
	}//end testTheSchemaNamesItsClassIri()
}//end class
