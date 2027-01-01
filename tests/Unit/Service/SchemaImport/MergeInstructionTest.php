<?php

/**
 * Unit test for MergeInstruction.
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

use OCA\OpenRegister\Service\SchemaImport\MergeInstruction;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\SchemaImport\MergeInstruction::class)]
class MergeInstructionTest extends TestCase {

	private function instruction(): MergeInstruction {
		return new MergeInstruction(
			baseline: ['name' => ['type' => 'string'], 'age' => ['type' => 'integer']],
			current: ['name' => ['type' => 'string'], 'nickname' => ['type' => 'string']],
			incoming: ['age' => ['type' => 'number'], 'email' => ['type' => 'string']],
			resolved: ['age']
		);
	}

	public function testNamesListsEveryPropertyOnceInOrderOfFirstAppearance(): void {
		$this->assertSame(expected: ['name', 'age', 'nickname', 'email'], actual: array_values($this->instruction()->names()));
	}

	public function testTheResolvedListBecomesALookupSet(): void {
		$this->assertSame(expected: ['age' => true], actual: $this->instruction()->resolvedSet());
		$this->assertSame(expected: [], actual: (new MergeInstruction(baseline: [], current: [], incoming: []))->resolvedSet());
	}

	public function testNothingIsKeptUntilWithKeptSaysSo(): void {
		$instruction = $this->instruction();

		$this->assertSame(expected: [], actual: $instruction->kept());
		$this->assertSame(expected: [], actual: $instruction->keptSet());
	}

	public function testWithKeptReturnsACopyWithAReindexedList(): void {
		$instruction = $this->instruction();

		$kept = $instruction->withKept(kept: [3 => 'nickname', 'x' => 'email']);

		$this->assertSame(expected: ['nickname', 'email'], actual: $kept->kept());
		$this->assertSame(expected: ['nickname' => true, 'email' => true], actual: $kept->keptSet());
		$this->assertSame(expected: [], actual: $instruction->kept());
		$this->assertSame(expected: ['age'], actual: $kept->resolved);
	}

	public function testUnresolvedDropsTheResolvedAndKeptNames(): void {
		$instruction = $this->instruction()->withKept(kept: ['nickname']);

		$unresolved = $instruction->unresolved();

		$this->assertSame(expected: [], actual: $unresolved->resolved);
		$this->assertSame(expected: [], actual: $unresolved->kept());
		$this->assertSame(expected: $instruction->baseline, actual: $unresolved->baseline);
		$this->assertSame(expected: $instruction->current, actual: $unresolved->current);
		$this->assertSame(expected: $instruction->incoming, actual: $unresolved->incoming);
	}
}//end class
