<?php

/**
 * JsonColumnValueTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\Schema;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Schema\JsonColumnValue;
use PHPUnit\Framework\TestCase;

/**
 * Tests the JSON column decoding moved out of Schema, and that Schema's setters and getter still use it.
 */
class JsonColumnValueTest extends TestCase {

	/**
	 * Valid JSON decodes with objects as associative arrays; invalid JSON is null.
	 *
	 * @return void
	 */
	public function testDecodedOrNull(): void {
		$column = new JsonColumnValue();

		$this->assertSame(['a' => ['b' => 1]], $column->decodedOrNull(json: '{"a":{"b":1}}'));
		$this->assertSame(['x', 'y'], $column->decodedOrNull(json: '["x","y"]'));
		$this->assertSame(5, $column->decodedOrNull(json: '5'));
		$this->assertNull($column->decodedOrNull(json: '{broken'));
		$this->assertNull($column->decodedOrNull(json: ''));
	}//end testDecodedOrNull()

	/**
	 * Only a decoded array survives arrayOrEmpty; everything else is [].
	 *
	 * @return void
	 */
	public function testArrayOrEmpty(): void {
		$column = new JsonColumnValue();

		$this->assertSame(['name', 'bsn'], $column->arrayOrEmpty(json: '["name","bsn"]'));
		$this->assertSame([], $column->arrayOrEmpty(json: '"name"'));
		$this->assertSame([], $column->arrayOrEmpty(json: 'null'));
		$this->assertSame([], $column->arrayOrEmpty(json: '[broken'));
	}//end testArrayOrEmpty()

	/**
	 * Schema reads JSON strings for required and facets as before.
	 *
	 * @return void
	 */
	public function testSchemaColumnsDecodeJsonStrings(): void {
		$schema = new Schema();

		$schema->setRequired('["name"]');
		$this->assertSame(['name'], $schema->getRequired());

		$schema->setRequired('not json');
		$this->assertSame([], $schema->getRequired());

		$schema->setRequired('"name"');
		$this->assertSame([], $schema->getRequired());

		$schema->setFacets('{"status":{"type":"terms"}}');
		$this->assertSame(['status' => ['type' => 'terms']], $schema->getFacets());

		$schema->setFacets('{broken');
		$this->assertNull($schema->getFacets());
	}//end testSchemaColumnsDecodeJsonStrings()
}//end class
