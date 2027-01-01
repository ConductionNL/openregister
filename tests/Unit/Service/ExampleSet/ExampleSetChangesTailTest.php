<?php

/**
 * ExampleSetChangesTailTest: an optional change whose object is absent may be left out.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-set-may-change-an-object-it-did-not-create-and-undo-exactly-that-req-exs-011
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Service\ExampleSet\ExampleSetChanges;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetStore;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetValues;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * ExampleSetChanges::resolve() for a change whose object is not there.
 */
#[CoversClass(ExampleSetChanges::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeResolver::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeFields::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeFollower::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeReadBack::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFillRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFillScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPlannedTargets::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetValues::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetWrittenValue::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeTarget::class)]
class ExampleSetChangesTailTest extends TestCase {

	/**
	 * Whether the change is optional, and whether its refusal is then skippable.
	 *
	 * @return array<string, array{0: bool}>
	 */
	public static function optionality(): array {
		return [
			'optional' => [true],
			'required' => [false],
		];
	}//end optionality()

	/**
	 * An absent object refuses the change; only an optional change may be skipped for it.
	 *
	 * @param bool $optional Whether the change is optional.
	 *
	 * @return void
	 */
	#[DataProvider('optionality')]
	public function testAnAbsentObjectRefusesAndOnlyAnOptionalChangeIsSkippable(bool $optional): void {
		$store = $this->createMock(ExampleSetStore::class);
		$store->method('rowsMatching')->willReturn([]);

		$resolved = (new ExampleSetChanges(store: $store, values: new ExampleSetValues()))->resolve(
			change: ['key' => 'bind-form', 'register' => 'cases', 'schema' => 'case', 'optional' => $optional, 'where' => ['title' => 'Warmtenet Oost'], 'set' => ['formBinding' => 'form-7']],
			context: []
		);

		$this->assertStringContainsString('no cases case with {"title":"Warmtenet Oost"} to change', $resolved['refusal']);
		$this->assertSame($optional, ($resolved['skippable'] ?? false));
	}//end testAnAbsentObjectRefusesAndOnlyAnOptionalChangeIsSkippable()
}//end class
