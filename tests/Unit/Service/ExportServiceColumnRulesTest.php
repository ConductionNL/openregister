<?php

/**
 * The column and value rules of an export, pinned at their stateless helpers.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\Export\ExportFilters;
use OCA\OpenRegister\Service\ExportService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use stdClass;

/**
 * Characterises ExportService's static column, filter and value helpers.
 */
class ExportServiceColumnRulesTest extends TestCase {

	/**
	 * Call a private static helper of ExportService.
	 *
	 * @param string $method The helper.
	 * @param array  $args   Its named arguments.
	 *
	 * @return mixed What it returned.
	 */
	private static function call(string $method, array $args): mixed {
		return (new ReflectionMethod(ExportService::class, $method))->invokeArgs(null, $args);
	}//end call()

	/**
	 * Columns are keyed A..Z, then AA.
	 *
	 * @return void
	 */
	public function testColumnsAreKeyedBySpreadsheetLetter(): void {
		$names   = array_map(static fn (int $i): string => 'c'.$i, range(1, 28));
		$headers = self::call('byColumnLetter', ['names' => $names]);

		$this->assertSame('c1', $headers['A']);
		$this->assertSame('c26', $headers['Z']);
		$this->assertSame('c27', $headers['AA']);
		$this->assertSame('c28', $headers['AB']);
	}//end testColumnsAreKeyedBySpreadsheetLetter()

	/**
	 * Every admin metadata column is an `@self.` column.
	 *
	 * @return void
	 */
	public function testAdminMetadataColumnsAreSelfColumns(): void {
		$columns = self::call('adminMetadataColumns', []);

		$this->assertNotSame([], $columns);
		foreach ($columns as $column) {
			$this->assertStringStartsWith('@self.', $column);
		}
	}//end testAdminMetadataColumnsAreSelfColumns()

	/**
	 * `_multi` counts as explicit only when given, and then only for an admin or when it narrows.
	 *
	 * @return void
	 */
	public function testMultiIsExplicitOnlyWhenGiven(): void {
		$this->assertFalse((new ExportFilters())->multiExplicitlySet(filters: [], isAdmin: true));
		$this->assertTrue((new ExportFilters())->multiExplicitlySet(filters: ['_multi' => 'false'], isAdmin: true));
		$this->assertTrue((new ExportFilters())->multiExplicitlySet(filters: ['multi' => 'false'], isAdmin: true));
	}//end testMultiIsExplicitOnlyWhenGiven()

	/**
	 * Control, metadata and route parameters are not property filters.
	 *
	 * @return void
	 */
	public function testOnlyPlainKeysArePropertyFilters(): void {
		$this->assertTrue((new ExportFilters())->isPropertyFilter(key: 'status'));
		$this->assertFalse((new ExportFilters())->isPropertyFilter(key: '_limit'));
		$this->assertFalse((new ExportFilters())->isPropertyFilter(key: '@self.owner'));
	}//end testOnlyPlainKeysArePropertyFilters()

	/**
	 * Which definitions reference another object by UUID.
	 *
	 * @return array<string, array{0: array, 1: bool}>
	 */
	public static function definitions(): array {
		return [
			'uuid format'  => [['format' => 'uuid'], true],
			'a $ref'       => [['$ref' => '#/components/schemas/x'], true],
			'an empty ref' => [['$ref' => ''], false],
			'plain string' => [['type' => 'string'], false],
		];
	}//end definitions()

	/**
	 * A UUID reference is a uuid format or a non-empty $ref.
	 *
	 * @param array $definition The definition.
	 * @param bool  $expected   Whether it references by UUID.
	 *
	 * @return void
	 */
	#[DataProvider('definitions')]
	public function testReferencesByUuid(array $definition, bool $expected): void {
		$this->assertSame($expected, self::call('referencesByUuid', ['definition' => $definition]));
	}//end testReferencesByUuid()

	/**
	 * Arrays and objects without a string form are JSON; scalars and stringables are not.
	 *
	 * @return void
	 */
	public function testWhatExportsAsJson(): void {
		$stringable = new class {

			/**
			 * The string form.
			 *
			 * @return string
			 */
			public function __toString(): string {
				return 's';
			}//end __toString()
		};

		$this->assertTrue(self::call('exportsAsJson', ['value' => [1]]));
		$this->assertTrue(self::call('exportsAsJson', ['value' => new stdClass()]));
		$this->assertFalse(self::call('exportsAsJson', ['value' => $stringable]));
		$this->assertFalse(self::call('exportsAsJson', ['value' => 'x']));
		$this->assertFalse(self::call('exportsAsJson', ['value' => 3]));
	}//end testWhatExportsAsJson()
}//end class
