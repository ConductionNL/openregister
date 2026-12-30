<?php

/**
 * How a schema reads raw stored values: JSON strings, junk, and the fallbacks.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/schema-driven-read-coercion/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use OCA\OpenRegister\Db\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * Characterises the readers of raw column values, the date hydration and the
 * name a schema prints as.
 */
#[CoversClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\TopLevelAnnotationFold::class)]
final class SchemaRawValueReadsTest extends TestCase {

	/**
	 * A schema with a raw value written straight into a field, as the database hydration does.
	 *
	 * @param string $field The field.
	 * @param mixed  $value The raw value.
	 *
	 * @return Schema
	 */
	private function withRaw(string $field, mixed $value): Schema {
		$schema = new Schema();
		(new ReflectionProperty(Schema::class, $field))->setValue($schema, $value);

		return $schema;
	}//end withRaw()

	/**
	 * Raw `required` values and what getRequired() reads.
	 *
	 * @return array<string, array{mixed, array}>
	 */
	public static function requiredCases(): array {
		return [
			'null'  => [null, []],
			'array' => [['a', 'b'], ['a', 'b']],
		];
	}//end requiredCases()

	/**
	 * GetRequired() reads the stored list and falls back to an empty list.
	 *
	 * @param mixed $raw      The stored value.
	 * @param array $expected The read.
	 *
	 * @return void
	 */
	#[DataProvider('requiredCases')]
	public function testGetRequiredReadsRawValues(mixed $raw, array $expected): void {
		$this->assertSame($expected, $this->withRaw(field: 'required', value: $raw)->getRequired());
	}//end testGetRequiredReadsRawValues()

	/**
	 * Raw `configuration` values and what getConfiguration() reads.
	 *
	 * @return array<string, array{mixed, array|null}>
	 */
	public static function configurationCases(): array {
		return [
			'null'         => [null, null],
			'array'        => [['a' => 1], ['a' => 1]],
			'json object'  => ['{"b":2}', ['b' => 2]],
			'invalid json' => ['{nope', null],
			'json null'    => ['null', null],
		];
	}//end configurationCases()

	/**
	 * GetConfiguration() reads arrays and JSON objects and falls back to null.
	 *
	 * @param mixed      $raw      The stored value.
	 * @param array|null $expected The read.
	 *
	 * @return void
	 */
	#[DataProvider('configurationCases')]
	public function testGetConfigurationReadsRawValues(mixed $raw, ?array $expected): void {
		$this->assertSame($expected, $this->withRaw(field: 'configuration', value: $raw)->getConfiguration());
	}//end testGetConfigurationReadsRawValues()

	/**
	 * The calendar provider block is returned only when it is an enabled array.
	 *
	 * @return void
	 */
	public function testCalendarProviderConfigNeedsAnEnabledBlock(): void {
		$this->assertNull($this->withRaw(field: 'configuration', value: null)->getCalendarProviderConfig());
		$this->assertNull($this->withRaw(field: 'configuration', value: ['x' => 1])->getCalendarProviderConfig());
		$this->assertNull($this->withRaw(field: 'configuration', value: ['calendarProvider' => 'on'])->getCalendarProviderConfig());
		$this->assertNull($this->withRaw(field: 'configuration', value: ['calendarProvider' => ['enabled' => false]])->getCalendarProviderConfig());
		$this->assertNull($this->withRaw(field: 'configuration', value: ['calendarProvider' => []])->getCalendarProviderConfig());
		$this->assertSame(
			['enabled' => true, 'a' => 1],
			$this->withRaw(field: 'configuration', value: '{"calendarProvider":{"enabled":true,"a":1}}')->getCalendarProviderConfig()
		);
	}//end testCalendarProviderConfigNeedsAnEnabledBlock()

	/**
	 * The write-only paths keep only non-empty strings, re-indexed.
	 *
	 * @return void
	 */
	public function testWriteOnlyPathsKeepNonEmptyStrings(): void {
		$this->assertSame([], $this->withRaw(field: 'configuration', value: null)->getWriteOnlyPaths());
		$this->assertSame([], $this->withRaw(field: 'configuration', value: '{"x":1}')->getWriteOnlyPaths());
		$this->assertSame([], $this->withRaw(field: 'configuration', value: [Schema::WRITEONLY_PATHS_ANNOTATION => 'a'])->getWriteOnlyPaths());
		$this->assertSame(
			['a', 'b.c'],
			$this->withRaw(field: 'configuration', value: [Schema::WRITEONLY_PATHS_ANNOTATION => ['', 'a', 3, null, 'b.c']])->getWriteOnlyPaths()
		);
	}//end testWriteOnlyPathsKeepNonEmptyStrings()

	/**
	 * Hydrated dates: DateTime kept, strings parsed, junk and empty values dropped.
	 *
	 * @return void
	 */
	public function testHydratedDates(): void {
		$date   = new DateTime('2024-01-02T03:04:05+00:00');
		$schema = new Schema();
		$schema->hydrate(object: ['created' => $date, 'updated' => '2025-06-07T08:09:10+00:00', 'deleted' => 'not a date']);

		$this->assertSame($date, $schema->getCreated());
		$this->assertSame('2025-06-07T08:09:10+00:00', $schema->getUpdated()?->format('c'));
		$this->assertNull($schema->getDeleted());

		$empty = new Schema();
		$empty->hydrate(object: ['created' => '', 'updated' => 12]);
		$this->assertNull($empty->getCreated());
		$this->assertNull($empty->getUpdated());
	}//end testHydratedDates()

	/**
	 * A schema prints as its slug, else its title, else its id.
	 *
	 * @return void
	 */
	public function testToStringFallsBackFromSlugToTitleToId(): void {
		$schema = new Schema();
		$this->assertSame('Schema #unknown', (string)$schema);

		$schema->setId(7);
		$this->assertSame('Schema #7', (string)$schema);

		$schema->setTitle('');
		$this->assertSame('Schema #7', (string)$schema);

		$schema->setTitle('Case');
		$this->assertSame('Case', (string)$schema);

		$schema->setSlug('');
		$this->assertSame('Case', (string)$schema);

		$schema->setSlug('case');
		$this->assertSame('case', (string)$schema);
	}//end testToStringFallsBackFromSlugToTitleToId()

	/**
	 * Top-level vocabularies fold into the configuration in declaration order; an explicit entry wins.
	 *
	 * @return void
	 */
	public function testTopLevelVocabulariesFoldInOrder(): void {
		$schema = new Schema();
		$schema->hydrate(object: ['partyKinds' => [], 'linkRoles' => [], 'configuration' => ['partyKinds' => null]]);

		$this->assertSame(['partyKinds' => null, 'linkRoles' => []], $schema->getConfiguration());

		$stringBase = new Schema();
		(new ReflectionProperty(Schema::class, 'configuration'))->setValue($stringBase, '{"a":1}');
		$stringBase->hydrate(object: ['linkRoles' => []]);
		$this->assertSame(['a' => 1, 'linkRoles' => []], $stringBase->getConfiguration());
	}//end testTopLevelVocabulariesFoldInOrder()

	/**
	 * A top-level exportable folds into a JSON-string stored configuration; false is not written.
	 *
	 * @return void
	 */
	public function testTopLevelExportableFoldsOntoAStoredJsonConfiguration(): void {
		$schema = new Schema();
		(new ReflectionProperty(Schema::class, 'configuration'))->setValue($schema, '{"a":1}');
		$schema->hydrate(object: ['exportable' => true]);
		$this->assertSame(['a' => 1, 'exportable' => true], $schema->getConfiguration());

		$off = new Schema();
		$off->hydrate(object: ['exportable' => false, 'configuration' => ['a' => 1]]);
		$this->assertSame(['a' => 1], $off->getConfiguration());
	}//end testTopLevelExportableFoldsOntoAStoredJsonConfiguration()
}//end class
