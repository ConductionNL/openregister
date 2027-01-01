<?php

/**
 * IdentifierFilterLiftValueTest: which `id`/`uuid` values name identifiers.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\IdentifierFilterLift;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A value that names no identifier is dropped without a condition; when both keys are
 * given, the first lifted (`uuid`) wins and both leave the object-field filters.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\IdentifierFilterLift::class)]
class IdentifierFilterLiftValueTest extends TestCase {

	/**
	 * Values that name no identifier.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function noIdentifier(): array {
		return [
			'empty string'         => [''],
			'empty list'           => [[]],
			'a map, not a list'    => [['a' => 'x']],
			'a list with a blank'  => [['x', '']],
			'a list with a number' => [['x', 4]],
			'a number'             => [12],
			'null'                 => [null],
		];
	}

	/**
	 * The key is removed and no `@self` condition is added.
	 *
	 * @param mixed $value The filter value.
	 *
	 * @return void
	 */
	#[DataProvider('noIdentifier')]
	public function testAValueThatNamesNoIdentifierIsDropped(mixed $value): void {
		$query = (new IdentifierFilterLift())->lift(query: ['id' => $value, 'name' => 'n'], properties: null);

		self::assertSame(['name' => 'n'], $query);
	}

	/**
	 * With both `uuid` and `id`, `uuid` is lifted first and `id` does not replace it.
	 *
	 * @return void
	 */
	public function testUuidIsLiftedBeforeId(): void {
		$query = (new IdentifierFilterLift())->lift(query: ['id' => 'b', 'uuid' => 'a'], properties: null);

		self::assertSame(['@self' => ['uuid' => 'a']], $query);
	}

	/**
	 * An explicit `@self.uuid` that is null still wins: the key is present.
	 *
	 * @return void
	 */
	public function testAPresentButNullSelfUuidStillWins(): void {
		$query = (new IdentifierFilterLift())->lift(query: ['id' => 'a', '@self' => ['uuid' => null, 'owner' => 'o']], properties: []);

		self::assertSame(['@self' => ['uuid' => null, 'owner' => 'o']], $query);
	}
}
