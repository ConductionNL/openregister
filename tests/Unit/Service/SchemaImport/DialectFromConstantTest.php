<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport;

use OCA\OpenRegister\Service\SchemaImport\DialectFromConstant;
use OCA\OpenRegister\Service\SchemaImport\JsonSchema\JsonSchemaImporter;
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfImporter;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * REQ-SIE-006: an importer that names its dialect in a DIALECT constant answers dialect() with it.
 *
 * @covers \OCA\OpenRegister\Service\SchemaImport\DialectFromConstant
 */
class DialectFromConstantTest extends TestCase
{
	public function testDialectIsTheUsingClassConstant(): void {
		$first = new class {
			use DialectFromConstant;

			public const DIALECT = 'first';
		};
		$second = new class {
			use DialectFromConstant;

			public const DIALECT = 'second';
		};

		$this->assertSame(expected: 'first', actual: $first->dialect());
		$this->assertSame(expected: 'second', actual: $second->dialect());
	}

	public function testBothLiveImportersTakeItsDialect(): void {
		foreach ([JsonSchemaImporter::class => 'json-schema', RdfImporter::class => 'rdf'] as $class => $dialect) {
			$reflection = new ReflectionClass($class);
			$this->assertContains(needle: DialectFromConstant::class, haystack: $reflection->getTraitNames(), message: $class);
			$this->assertSame(expected: $dialect, actual: $reflection->getConstant(name: 'DIALECT'), message: $class);
		}
	}
}
