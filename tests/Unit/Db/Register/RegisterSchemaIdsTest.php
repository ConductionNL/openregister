<?php

/**
 * RegisterSchemaIdsTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\Register
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\Register;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Db\Register\RegisterSchemaIds;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A register's schema list reads from an array or a JSON string, keeps only ids and slugs, and finds an id in it.
 */
#[CoversClass(\OCA\OpenRegister\Db\Register\RegisterSchemaIds::class)]
class RegisterSchemaIdsTest extends TestCase {

	public function testAnArrayKeepsOnlyIdsAndSlugsWithTheirKeys(): void {
		$this->assertSame(
			[0 => 3, 1 => 'dossiers', 3 => '7'],
			(new RegisterSchemaIds())->fromInput([3, 'dossiers', ['id' => 5], '7', null, 1.5])
		);
	}//end testAnArrayKeepsOnlyIdsAndSlugsWithTheirKeys()

	public function testAJsonStringIsDecodedFirst(): void {
		$this->assertSame([3, 'dossiers'], (new RegisterSchemaIds())->fromInput('[3, "dossiers"]'));
	}//end testAJsonStringIsDecodedFirst()

	public function testUnreadableInputIsNoSchemas(): void {
		$ids = new RegisterSchemaIds();

		$this->assertSame([], $ids->fromInput('not json'));
		$this->assertSame([], $ids->fromInput('"dossiers"'));
		$this->assertSame([], $ids->fromInput(null));
		$this->assertSame([], $ids->fromInput(12));
	}//end testUnreadableInputIsNoSchemas()

	public function testContainsMatchesANumericIdOrNumericString(): void {
		$ids = new RegisterSchemaIds();

		$this->assertTrue($ids->contains(schemas: [3, 'dossiers'], schemaId: 3));
		$this->assertTrue($ids->contains(schemas: ['dossiers', '7'], schemaId: 7));
		$this->assertFalse($ids->contains(schemas: [3, 'dossiers'], schemaId: 7));
		$this->assertFalse($ids->contains(schemas: ['7dossiers'], schemaId: 7));
		$this->assertFalse($ids->contains(schemas: [], schemaId: 7));
	}//end testContainsMatchesANumericIdOrNumericString()
}//end class
