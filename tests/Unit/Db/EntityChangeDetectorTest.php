<?php

/**
 * Characterisation of the check that tells a real change of an entity from a re-save.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec exclude characterisation of an existing helper of the schema and register mappers; no requirement owns the comparison
 */
declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTimeImmutable;
use JsonSerializable;
use OCA\OpenRegister\Db\EntityChangeDetector;
use OCP\AppFramework\Db\Entity;
use PHPUnit\Framework\TestCase;

/**
 * Two entities differ only when their serialised fields differ, apart from `updated` and representation.
 */
final class EntityChangeDetectorTest extends TestCase {

	/**
	 * An entity that serialises to the given fields.
	 *
	 * @param array<string, mixed> $fields The serialised fields.
	 *
	 * @return Entity The entity.
	 */
	private static function entity(array $fields): Entity {
		return new class($fields) extends Entity implements JsonSerializable {
			/**
			 * Hold the fields.
			 *
			 * @param array<string, mixed> $fields The serialised fields.
			 */
			public function __construct(private readonly array $fields) {
			}

			/**
			 * The fields.
			 *
			 * @return array<string, mixed> The fields.
			 */
			public function jsonSerialize(): array {
				return $this->fields;
			}
		};
	}//end entity()

	/**
	 * Whether the detector sees a change between the two field sets.
	 *
	 * @param array<string, mixed> $old The old fields.
	 * @param array<string, mixed> $new The new fields.
	 *
	 * @return bool True when changed.
	 */
	private static function changed(array $old, array $new): bool {
		return (new EntityChangeDetector())->changed(old: self::entity(fields: $old), new: self::entity(fields: $new));
	}//end changed()

	/**
	 * The same fields are no change, and a different value is one.
	 *
	 * @return void
	 */
	public function testADifferentValueIsAChangeAndTheSameFieldsAreNot(): void {
		$this->assertFalse(condition: self::changed(old: ['title' => 'A', 'version' => '1.0.0'], new: ['title' => 'A', 'version' => '1.0.0']));
		$this->assertTrue(condition: self::changed(old: ['title' => 'A'], new: ['title' => 'B']));
		$this->assertTrue(condition: self::changed(old: ['title' => 'A'], new: ['title' => 'A', 'summary' => 'new']));
	}//end testADifferentValueIsAChangeAndTheSameFieldsAreNot()

	/**
	 * A different `updated` stamp alone is no change.
	 *
	 * @return void
	 */
	public function testOnlyTheUpdatedStampDifferingIsNoChange(): void {
		$this->assertFalse(
			condition: self::changed(
				old: ['title' => 'A', 'updated' => '2026-01-01T00:00:00+00:00'],
				new: ['title' => 'A', 'updated' => '2026-12-28T09:00:00+00:00']
			)
		);
	}//end testOnlyTheUpdatedStampDifferingIsNoChange()

	/**
	 * Key order of a map, and an int, bool or date against its string form, are no change.
	 *
	 * @return void
	 */
	public function testRepresentationAloneIsNoChange(): void {
		$this->assertFalse(condition: self::changed(old: ['a' => 1, 'b' => ['y' => 2, 'x' => 1]], new: ['b' => ['x' => 1, 'y' => 2], 'a' => 1]));
		$this->assertFalse(condition: self::changed(old: ['count' => 3, 'hard' => true], new: ['count' => '3', 'hard' => '1']));
		$this->assertFalse(condition: self::changed(old: ['hard' => false], new: ['hard' => '0']));

		$date = new DateTimeImmutable('2026-12-28T09:00:00+00:00');
		$this->assertFalse(condition: self::changed(old: ['created' => $date], new: ['created' => $date->format('c')]));
	}//end testRepresentationAloneIsNoChange()

	/**
	 * The order of a list is a change: a list is not sorted.
	 *
	 * @return void
	 */
	public function testTheOrderOfAListIsAChange(): void {
		$this->assertTrue(condition: self::changed(old: ['required' => ['a', 'b']], new: ['required' => ['b', 'a']]));
	}//end testTheOrderOfAListIsAChange()

	/**
	 * A nested serialisable value is compared by what it serialises to.
	 *
	 * @return void
	 */
	public function testANestedSerialisableIsComparedByItsSerialisation(): void {
		$config = new class implements JsonSerializable {
			/**
			 * The serialised form.
			 *
			 * @return array<string, mixed> The form.
			 */
			public function jsonSerialize(): array {
				return ['mode' => 'strict', 'level' => 2];
			}
		};

		$this->assertFalse(condition: self::changed(old: ['configuration' => $config], new: ['configuration' => ['level' => '2', 'mode' => 'strict']]));
		$this->assertTrue(condition: self::changed(old: ['configuration' => $config], new: ['configuration' => ['level' => 3, 'mode' => 'strict']]));
	}//end testANestedSerialisableIsComparedByItsSerialisation()

	/**
	 * Null is not the same as an empty string.
	 *
	 * @return void
	 */
	public function testNullAndAnEmptyStringDiffer(): void {
		$this->assertTrue(condition: self::changed(old: ['summary' => null], new: ['summary' => '']));
	}//end testNullAndAnEmptyStringDiffer()
}//end class
