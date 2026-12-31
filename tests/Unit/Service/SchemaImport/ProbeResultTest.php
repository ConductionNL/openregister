<?php

/**
 * Unit test for ProbeResult.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/schema-import/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport;

use OCA\OpenRegister\Service\SchemaImport\ProbeResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\SchemaImport\ProbeResult::class)]
class ProbeResultTest extends TestCase {

	public function testARecordWithoutDetailGetsAnEmptyOne(): void {
		$result = new ProbeResult(record: ['reachable' => true, 'message' => 'Reached the catalogue.']);

		$this->assertTrue(condition: $result->reachable);
		$this->assertSame(expected: 'Reached the catalogue.', actual: $result->message);
		$this->assertSame(expected: [], actual: $result->detail);
		$this->assertSame(
			expected: ['reachable' => true, 'message' => 'Reached the catalogue.', 'detail' => []],
			actual: $result->toArray()
		);
	}

	public function testTheDetailIsKeptAsGiven(): void {
		$result = new ProbeResult(record: ['reachable' => false, 'message' => 'Timed out.', 'detail' => ['status' => 504]]);

		$this->assertFalse(condition: $result->reachable);
		$this->assertSame(
			expected: ['reachable' => false, 'message' => 'Timed out.', 'detail' => ['status' => 504]],
			actual: $result->toArray()
		);
	}
}//end class
