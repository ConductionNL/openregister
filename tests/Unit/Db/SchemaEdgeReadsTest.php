<?php

/**
 * Schema reads and hydration on inputs the other Schema tests leave out:
 * no properties, an unknown field, a disabled calendar provider and a
 * configuration that is neither an array nor valid JSON.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Db
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\PropertySourceConfigShape::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\TopLevelAnnotationFold::class)]
class SchemaEdgeReadsTest extends TestCase {

	/**
	 * A schema without properties has no write-only properties.
	 *
	 * @return void
	 */
	public function testNoPropertiesMeansNoWriteOnlyProperties(): void {
		$schema = new Schema();
		$schema->setProperties([]);

		$this->assertSame([], $schema->getWriteOnlyProperties());
	}//end testNoPropertiesMeansNoWriteOnlyProperties()

	/**
	 * Hydrating a field the schema has no setter for is ignored, the rest still lands.
	 *
	 * @return void
	 */
	public function testHydrateIgnoresAFieldWithoutASetter(): void {
		$schema = new Schema();

		$schema->hydrate(['title' => 'Zaak', 'noSuchField' => 'x']);

		$this->assertSame('Zaak', $schema->getTitle());
		$this->assertArrayNotHasKey('noSuchField', $schema->jsonSerialize());
	}//end testHydrateIgnoresAFieldWithoutASetter()

	/**
	 * A calendar provider that is present but not enabled reads as null; an enabled one is returned.
	 *
	 * @return void
	 */
	public function testCalendarProviderNeedsEnabled(): void {
		$schema = new Schema();
		$schema->setConfiguration(['calendarProvider' => ['enabled' => false, 'dtstart' => 'start']]);
		$this->assertNull($schema->getCalendarProviderConfig());

		$schema->setConfiguration(['calendarProvider' => ['enabled' => true, 'dtstart' => 'start']]);
		$this->assertSame(['enabled' => true, 'dtstart' => 'start'], $schema->getCalendarProviderConfig());
	}//end testCalendarProviderNeedsEnabled()

	/**
	 * Configuration input that is invalid JSON or not a string/array is stored as null.
	 *
	 * @return void
	 */
	public function testUnparseableConfigurationBecomesNull(): void {
		$schema = new Schema();
		$schema->setConfiguration('{not json');
		$this->assertNull($schema->getConfiguration());

		$schema->setConfiguration(42);
		$this->assertNull($schema->getConfiguration());

		$schema->setConfiguration('{"a":1}');
		$this->assertSame(['a' => 1], $schema->getConfiguration());
	}//end testUnparseableConfigurationBecomesNull()
}//end class
