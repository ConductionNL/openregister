<?php

/**
 * ParentReferenceTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\SchemaMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\SchemaMapper;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.


use OCA\OpenRegister\Db\SchemaMapper\ParentReference;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A parent entry of a schema's allOf, anyOf or oneOf reads as the parent's id, slug or last $ref segment.
 */
#[CoversClass(\OCA\OpenRegister\Db\SchemaMapper\ParentReference::class)]
class ParentReferenceTest extends TestCase {

	/**
	 * Entries and the reference each reads as.
	 *
	 * @return array<string, array{0: mixed, 1: string|int|null}>
	 */
	public static function entries(): array {
		return [
			'a slug'                        => ['dossiers', 'dossiers'],
			'an id'                         => [42, 42],
			'an empty string'               => ['', null],
			'id zero'                       => [0, null],
			'a $ref path'                   => [['$ref' => '#/components/schemas/dossiers'], 'dossiers'],
			'a $ref url'                    => [['$ref' => 'https://example.org/schemas/7'], '7'],
			'a $ref without a slash'        => [['$ref' => 'dossiers'], 'dossiers'],
			'a $ref ending in a slash'      => [['$ref' => '#/components/schemas/'], null],
			'an empty $ref'                 => [['$ref' => ''], null],
			'a $ref that is not a string'   => [['$ref' => 7], null],
			'an array without a $ref'       => [['type' => 'object'], null],
			'null'                          => [null, null],
			'a float'                       => [1.5, null],
			'a boolean'                     => [true, null],
		];
	}//end entries()

	#[DataProvider('entries')]
	public function testAnEntryReadsAsItsReference(mixed $entry, string|int|null $expected): void {
		$this->assertSame($expected, (new ParentReference())->fromEntry(entry: $entry));
	}//end testAnEntryReadsAsItsReference()
}//end class
