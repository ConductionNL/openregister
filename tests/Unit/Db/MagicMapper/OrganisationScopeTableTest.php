<?php

/**
 * OrganisationScopeTable: the table a caller named when asking for its organisation scope.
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

use OCA\OpenRegister\Db\MagicMapper\OrganisationScopeTable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A table counts as named when the register or the schema is known; naming neither gives no shared master data widening.
 */
#[CoversClass(OrganisationScopeTable::class)]
final class OrganisationScopeTableTest extends TestCase {

	/**
	 * Every combination of a known and an unknown register and schema, and whether the table is named.
	 *
	 * @return array<string, array{0: int|null, 1: int|null, 2: bool}>
	 */
	public static function tables(): array {
		return [
			'register and schema' => [1, 2, true],
			'register only'       => [1, null, true],
			'schema only'         => [null, 2, true],
			'neither'             => [null, null, false],
		];
	}//end tables()

	/**
	 * Whether the table is named follows from the register and the schema.
	 *
	 * @param int|null $registerId The register of the table.
	 * @param int|null $schemaId   The schema of the table.
	 * @param bool     $named      Whether the table counts as named.
	 *
	 * @return void
	 */
	#[DataProvider('tables')]
	public function testATableIsNamedWhenTheRegisterOrTheSchemaIsKnown(?int $registerId, ?int $schemaId, bool $named): void {
		$table = new OrganisationScopeTable(registerId: $registerId, schemaId: $schemaId);

		$this->assertSame(expected: $named, actual: $table->isNamed());
	}//end testATableIsNamedWhenTheRegisterOrTheSchemaIsKnown()

	/**
	 * The register and the schema are kept as given.
	 *
	 * @return void
	 */
	public function testItHoldsTheRegisterAndTheSchema(): void {
		$table = new OrganisationScopeTable(registerId: 7, schemaId: null);

		$this->assertSame(expected: 7, actual: $table->registerId);
		$this->assertNull(actual: $table->schemaId);
	}//end testItHoldsTheRegisterAndTheSchema()
}//end class
