<?php

/**
 * ScanSubject: the schema a scan reads, with its magic table.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Error;
use OCA\OpenRegister\Db\MagicMapper\ScanSubject;
use OCA\OpenRegister\Db\MagicMapper\ScanTable;
use OCA\OpenRegister\Db\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A scan subject pairs the scanned schema with the table that holds its objects.
 */
#[CoversClass(ScanSubject::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ScanTable::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class ScanSubjectTest extends TestCase {

	/**
	 * The schema and table it was given are the very instances it holds.
	 *
	 * @return void
	 */
	public function testItHoldsTheScannedSchemaAndItsTable(): void {
		$schema = new Schema();
		$table  = new ScanTable(name: 'zaak_table', platform: 'mysql');

		$subject = new ScanSubject(schema: $schema, table: $table);

		$this->assertSame(expected: $schema, actual: $subject->schema);
		$this->assertSame(expected: $table, actual: $subject->table);
		$this->assertSame(expected: 'zaak_table', actual: $subject->table->name);
	}//end testItHoldsTheScannedSchemaAndItsTable()

	/**
	 * A scan cannot be pointed at another table after the subject is built.
	 *
	 * @return void
	 */
	public function testTheSubjectCannotBeRepointedAfterConstruction(): void {
		$subject = new ScanSubject(schema: new Schema(), table: new ScanTable(name: 'zaak_table', platform: 'sqlite'));

		$this->expectException(exception: Error::class);
		$this->expectExceptionMessage(message: 'readonly');

		// @phpstan-ignore-next-line assign.readOnlyProperty
		$subject->table = new ScanTable(name: 'other_table', platform: 'sqlite');
	}//end testTheSubjectCannotBeRepointedAfterConstruction()
}//end class
