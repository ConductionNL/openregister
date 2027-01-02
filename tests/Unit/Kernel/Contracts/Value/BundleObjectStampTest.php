<?php

/**
 * Unit tests for BundleObjectStamp.
 *
 * The stamp writes one property value onto the objects of named schemas in a bundle, in both
 * bundle shapes (components.objects and top-level objects), and leaves everything else alone.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Value
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Value;

use OCA\OpenRegister\Kernel\Contracts\Value\BundleObjectStamp;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Kernel\Contracts\Value\BundleObjectStamp::class)]
final class BundleObjectStampTest extends TestCase {

	/**
	 * A stamp for the 'location' and 'character' schemas that writes world = w-1.
	 *
	 * @return BundleObjectStamp
	 */
	private function worldStamp(): BundleObjectStamp {
		return new BundleObjectStamp(property: 'world', schemas: ['location', 'character'], value: 'w-1');
	}//end worldStamp()

	/**
	 * Stamps that miss a property, a value or schemas are empty.
	 *
	 * @return array<string, array{0: string, 1: array<int, string>, 2: string}>
	 */
	public static function emptyStamps(): array {
		return [
			'no property' => ['', ['location'], 'w-1'],
			'no value' => ['world', ['location'], ''],
			'no schemas' => ['world', [], 'w-1'],
		];
	}//end emptyStamps()

	/**
	 * An empty stamp says so and changes neither a bundle nor an object.
	 *
	 * @param string $property The property to stamp.
	 * @param array<int, string> $schemas The schemas to stamp.
	 * @param string $value The value to write.
	 *
	 * @return void
	 */
	#[DataProvider('emptyStamps')]
	public function testEmptyStampChangesNothing(string $property, array $schemas, string $value): void {
		$stamp = new BundleObjectStamp(property: $property, schemas: $schemas, value: $value);
		$bundle = ['objects' => [['@self' => ['schema' => 'location'], 'name' => 'Inn']]];

		$this->assertTrue(condition: $stamp->isEmpty());
		$this->assertSame(expected: $bundle, actual: $stamp->applyTo(bundle: $bundle));
		$this->assertSame(expected: ['name' => 'Inn'], actual: $stamp->applyToObject(schema: 'location', object: ['name' => 'Inn']));
	}//end testEmptyStampChangesNothing()

	/**
	 * A complete stamp is not empty.
	 *
	 * @return void
	 */
	public function testCompleteStampIsNotEmpty(): void {
		$this->assertFalse(condition: $this->worldStamp()->isEmpty());
	}//end testCompleteStampIsNotEmpty()

	/**
	 * An object of a named schema gets the value; an existing value is overwritten.
	 *
	 * @return void
	 */
	public function testApplyToObjectWritesTheValueForANamedSchema(): void {
		$stamp = $this->worldStamp();

		$this->assertSame(expected: ['name' => 'Inn', 'world' => 'w-1'], actual: $stamp->applyToObject(schema: 'location', object: ['name' => 'Inn']));
		$this->assertSame(expected: ['world' => 'w-1'], actual: $stamp->applyToObject(schema: 'character', object: ['world' => 'other']));
	}//end testApplyToObjectWritesTheValueForANamedSchema()

	/**
	 * An object of another schema is returned unchanged.
	 *
	 * @return void
	 */
	public function testApplyToObjectLeavesOtherSchemasAlone(): void {
		$this->assertSame(expected: ['name' => 'Sword'], actual: $this->worldStamp()->applyToObject(schema: 'item', object: ['name' => 'Sword']));
	}//end testApplyToObjectLeavesOtherSchemasAlone()

	/**
	 * Both bundle shapes are stamped by each object's own @self.schema, keys kept, and
	 * entries that are not arrays or have no schema stay as they are.
	 *
	 * @return void
	 */
	public function testApplyToStampsBothBundleShapes(): void {
		$bundle = [
			'components' => [
				'objects' => [
					'inn' => ['@self' => ['schema' => 'location'], 'name' => 'Inn'],
					'sword' => ['@self' => ['schema' => 'item'], 'name' => 'Sword'],
					'raw' => 'not an object',
				],
			],
			'objects' => [
				['@self' => ['schema' => 'character'], 'name' => 'Ada'],
				['name' => 'No self'],
			],
			'info' => ['title' => 'Bundle'],
		];

		$result = $this->worldStamp()->applyTo(bundle: $bundle);

		$this->assertSame(expected: 'w-1', actual: $result['components']['objects']['inn']['world']);
		$this->assertArrayNotHasKey(key: 'world', array: $result['components']['objects']['sword']);
		$this->assertSame(expected: 'not an object', actual: $result['components']['objects']['raw']);
		$this->assertSame(expected: 'w-1', actual: $result['objects'][0]['world']);
		$this->assertSame(expected: ['name' => 'No self'], actual: $result['objects'][1]);
		$this->assertSame(expected: ['title' => 'Bundle'], actual: $result['info']);
		$this->assertSame(expected: ['inn', 'sword', 'raw'], actual: array_keys(array: $result['components']['objects']));
	}//end testApplyToStampsBothBundleShapes()

	/**
	 * A bundle whose object lists are missing or not arrays is returned unchanged.
	 *
	 * @return void
	 */
	public function testApplyToLeavesABundleWithoutObjectListsAlone(): void {
		$bundle = ['components' => ['schemas' => []], 'objects' => 'none'];

		$this->assertSame(expected: $bundle, actual: $this->worldStamp()->applyTo(bundle: $bundle));
	}//end testApplyToLeavesABundleWithoutObjectListsAlone()
}//end class
