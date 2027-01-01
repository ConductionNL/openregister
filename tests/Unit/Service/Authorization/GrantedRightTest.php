<?php

/**
 * Direct test of the granted-right value object.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Authorization
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Authorization;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Authorization\GrantedRight;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Pins how a granted right names its register, schema and action.
 */
#[CoversClass(\OCA\OpenRegister\Service\Authorization\GrantedRight::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class GrantedRightTest extends TestCase {

	/**
	 * A schema with the given id and slug.
	 *
	 * @param int         $id   The schema id.
	 * @param string|null $slug The schema slug.
	 *
	 * @return Schema
	 */
	private static function schema(int $id, ?string $slug): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setSlug($slug);

		return $schema;
	}//end schema()

	/**
	 * The schema is named by its slug, next to the register and the action.
	 *
	 * @return void
	 */
	public function testTheSchemaIsNamedBySlug(): void {
		$right = new GrantedRight(schema: self::schema(7, 'meldingen'), action: 'update', register: 'zaken');

		$this->assertSame(['register' => 'zaken', 'schema' => 'meldingen', 'action' => 'update'], $right->named());
	}//end testTheSchemaIsNamedBySlug()

	/**
	 * Without a slug, or with an empty one, the schema is named by its id.
	 *
	 * @return void
	 */
	public function testASchemaWithoutASlugIsNamedById(): void {
		$noSlug    = new GrantedRight(schema: self::schema(7, null), action: 'read');
		$emptySlug = new GrantedRight(schema: self::schema(9, ''), action: 'read');

		$this->assertSame(['register' => null, 'schema' => '7', 'action' => 'read'], $noSlug->named());
		$this->assertSame('9', $emptySlug->named()['schema']);
	}//end testASchemaWithoutASlugIsNamedById()
}//end class
