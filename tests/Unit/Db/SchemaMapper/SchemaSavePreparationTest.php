<?php

/**
 * A schema is given its identifiers and required list before its save checks.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\SchemaMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\SchemaMapper;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\SchemaSavePreparation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SchemaSavePreparation::class)]
class SchemaSavePreparationTest extends TestCase {

	/**
	 * A new schema gets a uuid, a slug from its title and the required list its properties declare.
	 *
	 * @return void
	 */
	public function testANewSchemaIsPrepared(): void {
		$schema = new Schema();
		$schema->setTitle('Case file');
		$schema->setProperties([
			'title' => ['type' => 'string', 'required' => true],
			'note' => ['type' => 'string'],
		]);

		SchemaSavePreparation::prepare(schema: $schema);

		$this->assertNotEmpty($schema->getUuid());
		$this->assertNotEmpty($schema->getSlug());
		$this->assertSame(['title'], $schema->getRequired());
	}//end testANewSchemaIsPrepared()
}//end class
