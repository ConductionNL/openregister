<?php

/**
 * ImportService::refusedRow(): the spreadsheet row of an object the bulk save refused.
 *
 * A refused item whose object is not an array cannot be matched to a row, so it
 * answers null and claims no row; a later refused object still gets the row.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\Import\RefusedRowNumbers;
use OCA\OpenRegister\Service\ImportService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Service\ImportService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\RefusedRowNumbers::class)]
class ImportServiceRefusedRowTest extends TestCase {
	private static function refusedRow(RefusedRowNumbers $rows, mixed $invalidItem): ?int {
		$method = new ReflectionMethod(ImportService::class, 'refusedRow');
		$method->setAccessible(true);

		return $method->invoke(null, $rows, $invalidItem);
	}//end refusedRow()

	public function testANonArrayRefusedObjectHasNoRowAndClaimsNone(): void {
		$rows = new RefusedRowNumbers(objects: [['name' => 'Ada']], rows: [0 => 7]);

		$this->assertNull(self::refusedRow($rows, ['object' => 'not an object', 'index' => 0]));
		$this->assertNull(self::refusedRow($rows, 'a bare string item'));

		// The row was not claimed by the unmatched items above.
		$this->assertSame(7, self::refusedRow($rows, ['object' => ['name' => 'Ada'], 'index' => 0]));
	}//end testANonArrayRefusedObjectHasNoRowAndClaimsNone()

	public function testANonIntegerIndexFallsBackToMatchingTheObject(): void {
		$rows = new RefusedRowNumbers(objects: [['name' => 'Ada'], ['name' => 'Bob']], rows: [0 => 3, 1 => 4]);

		$this->assertSame(4, self::refusedRow($rows, ['object' => ['name' => 'Bob'], 'index' => '0']));
	}//end testANonIntegerIndexFallsBackToMatchingTheObject()
}//end class
