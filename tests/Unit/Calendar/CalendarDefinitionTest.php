<?php

/**
 * Tests for what CalendarDefinition hands out: the schema and config it was
 * built with, and the configured start field.
 *
 * The all-day decision has its own test (CalendarDefinitionAllDayTest).
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Calendar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Calendar;

use OCA\OpenRegister\Calendar\CalendarDefinition;
use OCA\OpenRegister\Db\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * @spec openspec/specs/calendar-integration/spec.md
 */
#[CoversClass(CalendarDefinition::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class CalendarDefinitionTest extends TestCase {

	/**
	 * The definition exposes the very schema and config it was given.
	 *
	 * @return void
	 */
	public function testItExposesTheSchemaAndConfigItWasBuiltWith(): void {
		$schema = new Schema();
		$config = ['dtstart' => 'start', 'allDay' => false];

		$definition = new CalendarDefinition(schema: $schema, config: $config);

		$this->assertSame(expected: $schema, actual: $definition->schema);
		$this->assertSame(expected: $config, actual: $definition->config);
	}//end testItExposesTheSchemaAndConfigItWasBuiltWith()

	/**
	 * The start field is the configured `dtstart` name, untouched.
	 *
	 * @return void
	 */
	public function testDtstartFieldIsTheConfiguredName(): void {
		$definition = new CalendarDefinition(schema: new Schema(), config: ['dtstart' => 'Starts at', 'title' => 'name']);

		$this->assertSame(expected: 'Starts at', actual: $definition->dtstartField());
	}//end testDtstartFieldIsTheConfiguredName()

	/**
	 * Without a `dtstart` entry there is no start field, whatever else is configured.
	 *
	 * @return void
	 */
	public function testDtstartFieldIsNullWhenNotConfigured(): void {
		$this->assertNull(actual: (new CalendarDefinition(schema: new Schema(), config: []))->dtstartField());
		$this->assertNull(actual: (new CalendarDefinition(schema: new Schema(), config: ['allDay' => true]))->dtstartField());
	}//end testDtstartFieldIsNullWhenNotConfigured()
}//end class
