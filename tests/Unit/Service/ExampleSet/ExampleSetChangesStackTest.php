<?php

/**
 * Several changes on one object of the fragment: each builds on the ones before it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetChanges;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetValues;
use OCA\OpenRegister\Tests\Unit\Service\ExampleSet\Fake\FakeExampleSetStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A change that names its object reads that object as the instance holds it, so
 * an earlier change on it is kept (live 29 Nov 2026: of four changes on one case
 * type only the last stayed; the others were "written but not kept").
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-set-may-change-an-object-it-did-not-create-and-undo-exactly-that-req-exs-011
 */
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChanges::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeFields::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeFollower::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeReadBack::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFillRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFillScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPathValue::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPaths::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetProof::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetProofPlace::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetValues::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetWrittenValue::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ObjectRef::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRowValues::class)]
class ExampleSetChangesStackTest extends TestCase {

	/**
	 * The in-memory register the changes read and write.
	 *
	 * @var FakeExampleSetStore
	 */
	private FakeExampleSetStore $store;

	protected function setUp(): void {
		$this->store = new FakeExampleSetStore();
		$this->store->offer(register: 'cases', schema: 'caseType');
	}//end setUp()

	private function changes(): ExampleSetChanges {
		return new ExampleSetChanges(store: $this->store, values: new ExampleSetValues());
	}//end changes()

	private static function change(string $key, array $set): array {
		return ['key' => $key, 'register' => 'cases', 'schema' => 'caseType', 'object' => 'type-v4', 'set' => $set];
	}//end change()

	/**
	 * Apply one change the way the installer does: resolve against the context, then write.
	 *
	 * @param ExampleSetChanges    $changes The changes writer.
	 * @param array<string, mixed> $change  The declared change.
	 * @param array<string, mixed> $context The install context with the fragment's objects.
	 *
	 * @return array<string, mixed> What apply() answered.
	 */
	private function make(ExampleSetChanges $changes, array $change, array $context): array {
		$resolved = $changes->resolve($change, $context);
		$this->assertSame('', $resolved['refusal'], $change['key']);

		return $changes->apply($change, $resolved);
	}//end make()

	public function testASecondChangeOnTheSameObjectKeepsTheFirst(): void {
		$written = ['title' => 'Omgevingsvergunning', 'isDraft' => true, 'rules' => []];
		$id      = $this->store->seed(register: 'cases', schema: 'caseType', data: $written);
		// The fragment's objects hold the row as the set wrote it, before any change.
		$context = ['objects' => ['type-v4' => (['id' => $id] + $written)]];
		$changes = $this->changes();

		$first  = $this->make($changes, self::change('rules', ['rules' => [['when' => 'a', 'then' => 'b']]]), $context);
		$second = $this->make($changes, self::change('published', ['isDraft' => false]), $context);

		$row = $this->store->row(ref: new ObjectRef(register: 'cases', schema: 'caseType', id: $id));
		$this->assertSame([['when' => 'a', 'then' => 'b']], $row['rules']);
		$this->assertFalse($row['isDraft']);
		$this->assertSame([], $changes->lost($first['entry']), 'the first change is still on the instance');
		$this->assertSame([], $changes->lost($second['entry']));
	}//end testASecondChangeOnTheSameObjectKeepsTheFirst()

	public function testTheSecondChangeRecordsTheFirstChangesValueAsWhatItReplaced(): void {
		$written = ['title' => 'Omgevingsvergunning', 'status' => 'concept'];
		$id      = $this->store->seed(register: 'cases', schema: 'caseType', data: $written);
		$context = ['objects' => ['type-v4' => (['id' => $id] + $written)]];
		$changes = $this->changes();

		$this->make($changes, self::change('review', ['status' => 'review']), $context);
		$second = $this->make($changes, self::change('publish', ['status' => 'published']), $context);

		$this->assertSame('review', $second['entry']['set'][0]['old'], 'remove puts back the value the first change wrote');
	}//end testTheSecondChangeRecordsTheFirstChangesValueAsWhatItReplaced()

	public function testAnObjectTheInstanceDoesNotHoldIsChangedAsTheSetWroteIt(): void {
		// A check writes nothing: the object is only in the fragment's objects.
		$context  = ['objects' => ['type-v4' => ['id' => '00000000-0000-4000-8000-999999999999', 'title' => 'Omgevingsvergunning', 'isDraft' => true]]];
		$resolved = $this->changes()->resolve(self::change('published', ['isDraft' => false]), $context);

		$this->assertSame('', $resolved['refusal']);
		$this->assertSame('Omgevingsvergunning', $resolved['merged']['title']);
		$this->assertFalse($resolved['merged']['isDraft']);
	}//end testAnObjectTheInstanceDoesNotHoldIsChangedAsTheSetWroteIt()

	public function testAFailedReadChangesTheObjectAsTheSetWroteIt(): void {
		$written = ['title' => 'Omgevingsvergunning', 'isDraft' => true];
		$id      = $this->store->seed(register: 'cases', schema: 'caseType', data: $written);
		$this->store->unreadable[] = $id;
		$context  = ['objects' => ['type-v4' => (['id' => $id] + $written)]];
		$resolved = $this->changes()->resolve(self::change('published', ['isDraft' => false]), $context);

		$this->assertSame('', $resolved['refusal']);
		$this->assertSame('Omgevingsvergunning', $resolved['merged']['title']);
	}//end testAFailedReadChangesTheObjectAsTheSetWroteIt()
}//end class
