<?php

/**
 * RelatedRowColumnSqlTest: the field, metadata and list expressions a related-row clause reads with.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Query
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Query;

use InvalidArgumentException;
use OCA\OpenRegister\Service\Query\RelatedRowColumnSql;
use OCA\OpenRegister\Service\Query\RelatedRowExistsClause;
use OCA\OpenRegister\Service\Query\RelatedRowField;
use OCA\OpenRegister\Service\Query\RelatedRowSqlTarget;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Query\RelatedRowColumnSql
 * @uses \OCA\OpenRegister\Service\Query\RelatedRowSqlTarget
 * @uses \OCA\OpenRegister\Service\Query\RelatedRowField
 */
final class RelatedRowColumnSqlTest extends TestCase {

	/**
	 * A declared column is read quoted for the engine; a JSON field from the object blob.
	 *
	 * @return void
	 */
	public function testAFieldIsAQuotedColumnOrAJsonRead(): void {
		$sql   = new RelatedRowColumnSql();
		$field = new RelatedRowField('r', 'case_id');

		$this->assertSame('r."case_id"', $sql->field(target: self::target(engine: RelatedRowExistsClause::ENGINE_POSTGRES, storage: RelatedRowExistsClause::STORAGE_COLUMNS), field: $field));
		$this->assertSame('r.`case_id`', $sql->field(target: self::target(engine: RelatedRowExistsClause::ENGINE_MARIADB, storage: RelatedRowExistsClause::STORAGE_COLUMNS), field: $field));
		$this->assertSame("r.object ->> 'case_id'", $sql->field(target: self::target(engine: RelatedRowExistsClause::ENGINE_POSTGRES, storage: RelatedRowExistsClause::STORAGE_JSON), field: $field));
		$this->assertSame("JSON_UNQUOTE(JSON_EXTRACT(r.object, '$.case_id'))", $sql->field(target: self::target(engine: RelatedRowExistsClause::ENGINE_MARIADB, storage: RelatedRowExistsClause::STORAGE_JSON), field: $field));
	}//end testAFieldIsAQuotedColumnOrAJsonRead()

	/**
	 * A metadata column carries an underscore in a magic table and none in the objects table.
	 *
	 * @return void
	 */
	public function testAMetadataColumnFollowsTheStorage(): void {
		$sql = new RelatedRowColumnSql();

		$this->assertSame('_uuid', $sql->metadataColumn(storage: RelatedRowExistsClause::STORAGE_COLUMNS, name: 'uuid'));
		$this->assertSame('deleted', $sql->metadataColumn(storage: RelatedRowExistsClause::STORAGE_JSON, name: 'deleted'));
		$this->expectException(InvalidArgumentException::class);
		$sql->metadataColumn(storage: 'blob', name: 'uuid');
	}//end testAMetadataColumnFollowsTheStorage()

	/**
	 * A list field in the object blob is read as a JSON value, not as text.
	 *
	 * @return void
	 */
	public function testAListFieldIsReadAsJson(): void {
		$sql   = new RelatedRowColumnSql();
		$field = new RelatedRowField('o', "tag's");

		$this->assertSame("o.object -> 'tag''s'", $sql->list(target: self::target(engine: RelatedRowExistsClause::ENGINE_POSTGRES, storage: RelatedRowExistsClause::STORAGE_JSON), field: $field));
		$this->assertSame("JSON_EXTRACT(o.object, '$.tag''s')", $sql->list(target: self::target(engine: RelatedRowExistsClause::ENGINE_MARIADB, storage: RelatedRowExistsClause::STORAGE_JSON), field: $field));
		$this->assertSame('o."tags"', $sql->list(target: self::target(engine: RelatedRowExistsClause::ENGINE_POSTGRES, storage: RelatedRowExistsClause::STORAGE_COLUMNS), field: new RelatedRowField('o', 'tags')));
	}//end testAListFieldIsReadAsJson()

	/**
	 * A column name that is not a plain identifier never reaches the SQL.
	 *
	 * @return void
	 */
	public function testANameThatIsNotAnIdentifierIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		(new RelatedRowColumnSql())->quoted(name: 'a"; DROP', engine: RelatedRowExistsClause::ENGINE_POSTGRES);
	}//end testANameThatIsNotAnIdentifierIsRefused()

	/**
	 * A target on the given engine and storage.
	 *
	 * @param string $engine  The engine.
	 * @param string $storage The storage.
	 *
	 * @return RelatedRowSqlTarget The target.
	 */
	private static function target(string $engine, string $storage): RelatedRowSqlTarget {
		return new RelatedRowSqlTarget($engine, 'oc_t', 'o', $storage);
	}//end target()
}//end class
