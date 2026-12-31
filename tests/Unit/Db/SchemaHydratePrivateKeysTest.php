<?php

/**
 * SchemaHydratePrivateKeysTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A schema body key naming a private property or the entity's internal state
 * is dropped by hydrate() instead of throwing an uncaught Error.
 */
#[CoversClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\TopLevelAnnotationFold::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\AuthorizationCheckState::class)]
class SchemaHydratePrivateKeysTest extends TestCase {
	/**
	 * Body keys that are not entity fields.
	 *
	 * @return array<string, array{0: string, 1: mixed}>
	 */
	public static function internalKeys(): array {
		return [
			'authUnchecked'      => ['authUnchecked', true],
			'authorizationCheck' => ['authorizationCheck', true],
			'droppedKeys'        => ['droppedKeys', ['x']],
			'configurationCheck' => ['configurationCheck', 'forged'],
			'configBeforeCheck'  => ['configBeforeCheck', ['a' => 1]],
			'_updatedFields'     => ['_updatedFields', ['title' => true]],
			'_fieldTypes'        => ['_fieldTypes', ['title' => 'integer']],
		];
	}

	/**
	 * @param string $key   The body key.
	 * @param mixed  $value The value it carries.
	 *
	 * @return void
	 */
	#[DataProvider('internalKeys')]
	public function testAKeyNamingInternalStateIsDroppedAndTheRestHydrates(string $key, mixed $value): void {
		$schema = (new Schema())->hydrate(['title' => 'Kept', $key => $value]);

		$this->assertSame('Kept', $schema->getTitle());
		$this->assertSame('string', $schema->getFieldTypes()['title'] ?? 'string');
	}

	public function testAnAuthUncheckedKeyDoesNotMarkTheSchemaUnchecked(): void {
		$schema = (new Schema())->hydrate(['title' => 'x', 'authUnchecked' => true]);

		$this->assertFalse($schema->getAuthorizationCheck()->isPending());
	}
}
