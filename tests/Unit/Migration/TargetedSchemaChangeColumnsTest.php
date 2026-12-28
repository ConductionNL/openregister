<?php

/**
 * TargetedSchemaChange adjusts the step's columns the way Nextcloud's migrators do before it compares.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Migration
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-migration-step-reads-only-the-tables-it-changes
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Migration;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\TextType;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use OCA\OpenRegister\Migration\TargetedSchemaChange;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class TargetedSchemaChangeColumnsTest extends TestCase {
	/**
	 * A schema with one table holding a long string, a short string and a commented integer.
	 *
	 * @return Schema The schema.
	 */
	private function schema(): Schema {
		$schema = new Schema();
		$table  = $schema->createTable('oc_openregister_example');
		$table->addColumn('body', Types::STRING, ['length' => 8000, 'comment' => 'long']);
		$table->addColumn('slug', Types::STRING, ['length' => 255]);
		$table->addColumn('size', Types::INTEGER, ['comment' => 'bytes']);
		$schema->createTable('oc_openregister_other')->addColumn('name', Types::STRING, ['length' => 4000]);

		return $schema;
	}

	/**
	 * Run the private asNextcloudStores on the schema, without a server connection.
	 *
	 * @param Schema $schema       The schema to adjust.
	 * @param bool   $withComments Whether the database stores column comments.
	 *
	 * @return void
	 */
	private function adjust(Schema $schema, bool $withComments): void {
		$class  = new ReflectionClass(TargetedSchemaChange::class);
		$change = $class->newInstanceWithoutConstructor();
		$class->getMethod('asNextcloudStores')->invoke($change, $schema, $withComments);
	}

	public function testAStringLongerThan4000BecomesTextWithoutALength(): void {
		$schema = $this->schema();
		$this->adjust(schema: $schema, withComments: true);

		$body = $schema->getTable('oc_openregister_example')->getColumn('body');
		$this->assertInstanceOf(TextType::class, $body->getType());
		$this->assertNull($body->getLength());
	}

	public function testStringsUpTo4000KeepTheirTypeAndLength(): void {
		$schema = $this->schema();
		$this->adjust(schema: $schema, withComments: true);

		$slug = $schema->getTable('oc_openregister_example')->getColumn('slug');
		$this->assertSame(Type::getType(Types::STRING), $slug->getType());
		$this->assertSame(255, $slug->getLength());
		$this->assertSame(4000, $schema->getTable('oc_openregister_other')->getColumn('name')->getLength());
	}

	public function testCommentsStayWhereTheDatabaseStoresThem(): void {
		$schema = $this->schema();
		$this->adjust(schema: $schema, withComments: true);

		$table = $schema->getTable('oc_openregister_example');
		$this->assertSame('long', $table->getColumn('body')->getComment());
		$this->assertSame('bytes', $table->getColumn('size')->getComment());
	}

	public function testCommentsAreDroppedWhereTheDatabaseHasNone(): void {
		$schema = $this->schema();
		$this->adjust(schema: $schema, withComments: false);

		$table = $schema->getTable('oc_openregister_example');
		$this->assertNull($table->getColumn('body')->getComment());
		$this->assertNull($table->getColumn('size')->getComment());
		$this->assertInstanceOf(TextType::class, $table->getColumn('body')->getType());
	}
}//end class
