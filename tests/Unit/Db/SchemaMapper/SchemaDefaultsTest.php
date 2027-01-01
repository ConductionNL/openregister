<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * SchemaDefaults: a schema saved without identifiers gets a uuid, a slug from
 * its title, version 0.0.1 and source "internal", while values it already has
 * are kept; its required list is built from the properties marked required,
 * unless it already has one.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\SchemaMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\SchemaDefaults;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class SchemaDefaultsTest extends TestCase {

	public function testABareSchemaGetsAUuidASlugFromItsTitleAVersionAndASource(): void {
		$schema = new Schema();
		$schema->setTitle('  Open Cases & Appeals -- 2026 ');

		(new SchemaDefaults())->ensureIdentifiers($schema);

		$this->assertTrue(Uuid::isValid((string) $schema->getUuid()));
		$this->assertSame('open-cases-appeals-2026', $schema->getSlug());
		$this->assertSame('0.0.1', $schema->getVersion());
		$this->assertSame('internal', $schema->getSource());
	}

	public function testASchemaWithoutATitleIsSluggedAsSchema(): void {
		$schema = new Schema();

		(new SchemaDefaults())->ensureIdentifiers($schema);

		$this->assertSame('schema', $schema->getSlug());
	}

	public function testValuesTheSchemaAlreadyHasAreKept(): void {
		$schema = new Schema();
		$schema->setUuid('7b1c1a52-0000-4000-8000-000000000001');
		$schema->setSlug('moduleVersie');
		$schema->setTitle('Something else');
		$schema->setVersion('2.3.0');
		$schema->setSource('https://example.org/schemas/module');

		(new SchemaDefaults())->ensureIdentifiers($schema);

		$this->assertSame('7b1c1a52-0000-4000-8000-000000000001', $schema->getUuid());
		$this->assertSame('moduleVersie', $schema->getSlug());
		$this->assertSame('2.3.0', $schema->getVersion());
		$this->assertSame('https://example.org/schemas/module', $schema->getSource());
	}

	public function testAnEmptySourceBecomesInternal(): void {
		$schema = new Schema();
		$schema->setSource('');

		(new SchemaDefaults())->ensureIdentifiers($schema);

		$this->assertSame('internal', $schema->getSource());
	}

	public function testTheRequiredListIsBuiltFromThePropertiesMarkedRequired(): void {
		$schema = new Schema();
		$schema->setProperties([
			'title'   => ['type' => 'string', 'required' => true],
			'status'  => ['type' => 'string', 'required' => ' TRUE '],
			'note'    => ['type' => 'string', 'required' => false],
			'summary' => ['type' => 'string', 'required' => 'false'],
			'count'   => ['type' => 'integer', 'required' => 1],
			'plain'   => ['type' => 'string'],
			'broken'  => 'not a property',
		]);

		(new SchemaDefaults())->buildRequired($schema);

		$this->assertSame(['title', 'status'], $schema->getRequired());
	}

	public function testARequiredListTheSchemaAlreadyHasIsKept(): void {
		$schema = new Schema();
		$schema->setRequired(['status']);
		$schema->setProperties(['title' => ['type' => 'string', 'required' => true]]);

		(new SchemaDefaults())->buildRequired($schema);

		$this->assertSame(['status'], $schema->getRequired());
	}
}
