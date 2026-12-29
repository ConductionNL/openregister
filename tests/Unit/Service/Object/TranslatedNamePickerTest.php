<?php

declare(strict_types=1);

/**
 * TranslatedNamePicker Unit Tests.
 *
 * Which translated text replaces an object's name for a reader: only a property whose stored
 * language map carries the name counts, the configured name field wins, else the first
 * translation that differs from the stored name.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\TranslatedNamePicker;
use OCA\OpenRegister\Service\Object\TranslatedNameSource;
use PHPUnit\Framework\TestCase;

/**
 * Tests for TranslatedNamePicker.
 */
class TranslatedNamePickerTest extends TestCase {

	/**
	 * A schema with the given configuration.
	 *
	 * @param array<string, mixed> $configuration The configuration.
	 *
	 * @return Schema
	 */
	private function schema(array $configuration=[]): Schema {
		$schema = new Schema();
		$schema->setConfiguration($configuration);
		return $schema;
	}//end schema()

	/**
	 * Picks through a source built the way TranslationHandler builds it: one entry per property, in order.
	 *
	 * @param array<string, mixed> $stored   The stored object data.
	 * @param array<string, mixed> $resolved The data after resolving translations.
	 * @param array<int, string>   $order    The properties, in the order a name is looked for.
	 * @param Schema               $schema   The schema.
	 * @param string               $name     The stored name.
	 *
	 * @return string|null
	 */
	private function pick(array $stored, array $resolved, array $order, Schema $schema, string $name): ?string {
		$keyed  = array_combine($order, $order);
		$source = new TranslatedNameSource(
			maps: array_map(static fn (string $prop): mixed => ($stored[$prop] ?? null), $keyed),
			texts: array_map(static fn (string $prop): mixed => ($resolved[$prop] ?? null), $keyed)
		);

		return (new TranslatedNamePicker())->pick(source: $source, schema: $schema, name: $name);
	}//end pick()

	/**
	 * The translation of the property whose language map carries the name is picked.
	 *
	 * @return void
	 */
	public function testPicksTheTranslationOfTheNameProperty(): void {
		$stored   = ['title' => ['nl' => 'Huis', 'en' => 'House'], 'code' => 'H-1'];
		$resolved = ['title' => 'House', 'code' => 'H-1'];

		$this->assertSame(
			'House',
			$this->pick($stored, $resolved, ['title', 'code'], $this->schema(), 'Huis')
		);
	}//end testPicksTheTranslationOfTheNameProperty()

	/**
	 * A property whose map does not carry the name, a map that is not language keyed, or a
	 * property that is not a map does not count.
	 *
	 * @return void
	 */
	public function testOnlyMapsCarryingTheNameCount(): void {
		$stored   = [
			'subject' => ['nl' => 'Iets anders', 'en' => 'Something else'],
			'address' => ['street' => 'Huis'],
			'label'   => 'Huis',
		];
		$resolved = ['subject' => 'Something else', 'address' => 'Main street', 'label' => 'House'];

		$this->assertNull(
			$this->pick($stored, $resolved, ['subject', 'address', 'label'], $this->schema(), 'Huis')
		);
	}//end testOnlyMapsCarryingTheNameCount()

	/**
	 * A blank or missing resolved text is no translation.
	 *
	 * @return void
	 */
	public function testBlankTranslationIsIgnored(): void {
		$stored = ['title' => ['nl' => 'Huis'], 'name' => ['nl' => 'Huis']];

		$this->assertNull(
			$this->pick($stored, ['title' => ''], ['title', 'name'], $this->schema(), 'Huis')
		);
	}//end testBlankTranslationIsIgnored()

	/**
	 * The configured name field wins over an earlier property carrying the name.
	 *
	 * @return void
	 */
	public function testConfiguredNameFieldWins(): void {
		$stored   = ['subject' => ['nl' => 'Huis'], 'title' => ['nl' => 'Huis', 'en' => 'House']];
		$resolved = ['subject' => 'Home', 'title' => 'House'];

		$this->assertSame(
			'House',
			$this->pick($stored, $resolved, ['subject', 'title'], $this->schema(['objectNameField' => 'title']), 'Huis')
		);
	}//end testConfiguredNameFieldWins()

	/**
	 * Without a name field, a property left in the source language is skipped for the next translated one.
	 *
	 * @return void
	 */
	public function testUntranslatedPropertyIsSkipped(): void {
		$stored   = ['subject' => ['nl' => 'Huis'], 'title' => ['nl' => 'Huis', 'en' => 'House']];
		$resolved = ['subject' => 'Huis', 'title' => 'House'];

		$this->assertSame(
			'House',
			$this->pick($stored, $resolved, ['subject', 'title'], $this->schema(), 'Huis')
		);
	}//end testUntranslatedPropertyIsSkipped()

	/**
	 * When every candidate equals the stored name, the stored name stays.
	 *
	 * @return void
	 */
	public function testNoOtherTextKeepsTheStoredName(): void {
		$this->assertNull(
			$this->pick(['title' => ['nl' => 'Huis']], ['title' => 'Huis'], ['title'], $this->schema(), 'Huis')
		);
	}//end testNoOtherTextKeepsTheStoredName()
}//end class
