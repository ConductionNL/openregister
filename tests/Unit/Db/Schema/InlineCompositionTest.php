<?php

/**
 * Direct tests of InlineComposition: which allOf/oneOf/anyOf entries become validator subschemas, and how
 * their nested maps and lists are turned into JSON objects.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\Schema;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Schema\InlineComposition;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use stdClass;

#[CoversClass(\OCA\OpenRegister\Db\Schema\InlineComposition::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\ParentReference::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class InlineCompositionTest extends TestCase {

	/**
	 * No composition at all yields no keywords.
	 *
	 * @return void
	 */
	public function testNothingDeclaredYieldsNothing(): void {
		$this->assertSame([], (new InlineComposition())->keywords(null, null, null));
	}

	/**
	 * allOf keeps only its inline entries; references and empty entries are dropped.
	 *
	 * @return void
	 */
	public function testAllOfKeepsOnlyInlineEntries(): void {
		$keywords = (new InlineComposition())->keywords(
			[['required' => ['email']], ['$ref' => '#/components/schemas/base'], 'parent', []],
			null,
			null
		);

		$this->assertSame(['allOf'], array_keys($keywords));
		$this->assertCount(1, $keywords['allOf']);
		$this->assertInstanceOf(stdClass::class, $keywords['allOf'][0]);
		$this->assertSame(['email'], $keywords['allOf'][0]->required);
	}

	/**
	 * oneOf/anyOf are passed on only when every entry is inline: one reference drops the whole list.
	 *
	 * @return void
	 */
	public function testOneOfAndAnyOfAreAllOrNothing(): void {
		$keywords = (new InlineComposition())->keywords(
			null,
			[['required' => ['phone']], ['required' => ['email']]],
			[['required' => ['a']], ['$ref' => 'other']]
		);

		$this->assertSame(['oneOf'], array_keys($keywords));
		$this->assertCount(2, $keywords['oneOf']);
		$this->assertSame(['phone'], $keywords['oneOf'][0]->required);
	}

	/**
	 * Nested maps become objects, maps inside lists become objects, scalars in lists stay, an empty list
	 * keyword stays a list and any other empty array becomes an empty object.
	 *
	 * @return void
	 */
	public function testNestedValuesAreConvertedToJson(): void {
		$keywords = (new InlineComposition())->keywords(
			[
				[
					'properties' => ['fuelType' => ['enum' => ['diesel', 'petrol']]],
					'prefixItems' => [['type' => 'string'], 'plain'],
					'enum'       => [],
					'default'    => [],
					'title'      => 'Car',
				],
			],
			null,
			null
		);

		$entry = $keywords['allOf'][0];
		$this->assertInstanceOf(stdClass::class, $entry->properties);
		$this->assertInstanceOf(stdClass::class, $entry->properties->fuelType);
		$this->assertSame(['diesel', 'petrol'], $entry->properties->fuelType->enum);
		$this->assertInstanceOf(stdClass::class, $entry->prefixItems[0]);
		$this->assertSame('string', $entry->prefixItems[0]->type);
		$this->assertSame('plain', $entry->prefixItems[1]);
		$this->assertSame([], $entry->enum);
		$this->assertEquals(new stdClass(), $entry->default);
		$this->assertSame('Car', $entry->title);
	}
}//end class
