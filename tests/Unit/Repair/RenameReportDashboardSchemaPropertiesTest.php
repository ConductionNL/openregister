<?php

/**
 * Tests for the stored report dashboard schema rename.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Repair
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.openregister.app
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Repair\RenameReportDashboardSchemaProperties;
use OCA\OpenRegister\Repair\SchemaListing;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Repair\RenameReportDashboardSchemaProperties::class)]
#[UsesClass(\OCA\OpenRegister\Repair\SchemaListing::class)]
class RenameReportDashboardSchemaPropertiesTest extends TestCase {
	/**
	 * A schema the way an earlier bundle import stored it.
	 *
	 * @param string $slug     The schema slug.
	 * @param string $activity The processing activity in its configuration.
	 *
	 * @return Schema
	 */
	private static function dutchSchema(string $slug = 'dashboard', string $activity = 'rapportage-rendering'): Schema {
		$schema = new Schema();
		$schema->setSlug($slug);
		$schema->setProperties(
			[
				'titel' => ['type' => 'string', 'title' => 'Titel'],
				'beschrijving' => ['type' => 'string', 'title' => 'Beschrijving'],
				'category' => ['type' => 'string', 'title' => 'Category'],
				'widgets' => ['type' => 'array'],
			]
		);
		$schema->setRequired(['titel', 'widgets']);
		$schema->setConfiguration(['objectNameField' => 'titel', 'x-openregister-processing-activity' => $activity]);

		return $schema;
	}//end dutchSchema()

	/**
	 * Run the step over the given stored schemas and return what it wrote.
	 *
	 * @param array<int, Schema> $stored The stored schemas.
	 *
	 * @return array<int, Schema> The schemas passed to update().
	 */
	private function runOver(array $stored): array {
		$written = [];
		$mapper = $this->createMock(SchemaMapperInterface::class);
		$mapper->method('findAll')->willReturn($stored);
		$mapper->method('update')->willReturnCallback(
			static function (Schema $schema) use (&$written): Schema {
				$written[] = $schema;
				return $schema;
			}
		);
		$step = new RenameReportDashboardSchemaProperties($mapper, $this->createMock(LoggerInterface::class));
		$step->run($this->createMock(IOutput::class));

		return $written;
	}//end runOver()

	/**
	 * The Dutch properties, the required list and the object name field are renamed; the order and the rest stay.
	 *
	 * @return void
	 */
	public function testTheDutchDashboardSchemaIsRewritten(): void {
		$written = $this->runOver([self::dutchSchema()]);

		$this->assertCount(1, $written);
		$this->assertSame(['title', 'description', 'category', 'widgets'], array_keys($written[0]->getProperties()));
		$this->assertSame('Title', $written[0]->getProperties()['title']['title']);
		$this->assertSame('Description', $written[0]->getProperties()['description']['title']);
		$this->assertSame('Category', $written[0]->getProperties()['category']['title']);
		$this->assertSame(['title', 'widgets'], $written[0]->getRequired());
		$this->assertSame('title', $written[0]->getConfiguration()['objectNameField']);
		$this->assertSame('rapportage-rendering', $written[0]->getConfiguration()['x-openregister-processing-activity']);
	}//end testTheDutchDashboardSchemaIsRewritten()

	/**
	 * Another register's `dashboard` schema, and a schema that is already English, are not written.
	 *
	 * @return void
	 */
	public function testOtherSchemasAreLeftAlone(): void {
		$english = self::dutchSchema();
		$english->setProperties(['title' => ['type' => 'string'], 'description' => ['type' => 'string'], 'widgets' => ['type' => 'array']]);

		$written = $this->runOver([self::dutchSchema(activity: 'something-else'), self::dutchSchema(slug: 'kpis'), $english]);

		$this->assertSame([], $written);
	}//end testOtherSchemasAreLeftAlone()

	/**
	 * A second run over the rewritten schema writes nothing.
	 *
	 * @return void
	 */
	public function testARepeatRunChangesNothing(): void {
		$first = $this->runOver([self::dutchSchema()]);

		$this->assertSame([], $this->runOver($first));
	}//end testARepeatRunChangesNothing()
}//end class
