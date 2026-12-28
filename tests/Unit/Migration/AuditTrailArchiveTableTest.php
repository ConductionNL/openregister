<?php

/**
 * Unit tests for the audit trail archive table migration.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Migration;

use Doctrine\DBAL\Schema\Table;
use OCA\OpenRegister\Migration\Version1Date20261228140000;
use OCA\OpenRegister\Tests\Support\Schema\DoctrineTable;
use OCP\DB\Schema\ColumnType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The archive table copies the live table's columns and keeps ids as they are.
 */
#[CoversClass(Version1Date20261228140000::class)]
final class AuditTrailArchiveTableTest extends TestCase {

	/**
	 * Every live column is in the archive with its type and nullability; the id is not generated.
	 *
	 * @return void
	 */
	public function testTheArchiveMirrorsTheLiveColumns(): void {
		$live = new Table('openregister_audit_trails');
		$live->addColumn('id', 'bigint', ['autoincrement' => true, 'notnull' => true]);
		$live->addColumn('hash', 'string', ['length' => 64, 'notnull' => false]);
		$live->addColumn('created', 'datetime', ['notnull' => true]);
		$live->setPrimaryKey(['id']);

		$archive = new DoctrineTable(new Table('openregister_audit_trails_archive'));
		Version1Date20261228140000::mirror(source: new DoctrineTable($live), archive: $archive);

		$this->assertSame(expected: ['id', 'hash', 'created'], actual: array_map(static fn ($column): string => $column->getName(), array_values($archive->getColumns())));
		$this->assertFalse(condition: $archive->getColumn('id')->getAutoincrement());
		$this->assertSame(expected: ColumnType::Bigint, actual: $archive->getColumn('id')->getType());
		$this->assertSame(expected: 64, actual: $archive->getColumn('hash')->getLength());
		$this->assertFalse(condition: $archive->getColumn('hash')->getNotnull());
		$this->assertTrue(condition: $archive->hasPrimaryKey());
		$this->assertTrue(condition: $archive->hasIndex('or_audit_archive_created_idx'));
	}//end testTheArchiveMirrorsTheLiveColumns()
}//end class
