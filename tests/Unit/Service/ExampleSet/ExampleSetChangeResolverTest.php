<?php

/**
 * Unit tests for ExampleSetChangeResolver: which object a change finds, and what it makes of it.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-set-may-change-an-object-it-did-not-create-and-undo-exactly-that-req-exs-011
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use DateTimeImmutable;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeResolver;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetValues;
use OCA\OpenRegister\Tests\Unit\Service\ExampleSet\Fake\FakeExampleSetStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ExampleSetChangeResolver::class)]
#[UsesClass(ExampleSetValues::class)]
class ExampleSetChangeResolverTest extends TestCase {
	/**
	 * @var FakeExampleSetStore The store of the running case.
	 */
	private FakeExampleSetStore $store;

	/**
	 * @var ExampleSetChangeResolver The resolver under test.
	 */
	private ExampleSetChangeResolver $resolver;

	protected function setUp(): void {
		$this->store = new FakeExampleSetStore();
		$this->store->offer('site', 'portal');
		$this->resolver = new ExampleSetChangeResolver($this->store, new ExampleSetValues());
	}

	/**
	 * @param array<string, mixed> $extra The change beyond its register and schema.
	 *
	 * @return array<string, mixed>
	 */
	private function change(array $extra): array {
		return array_merge(['register' => 'site', 'schema' => 'portal'], $extra);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function context(): array {
		return ['cast' => ['anna' => ['uid' => 'anna']], 'objects' => [], 'today' => new DateTimeImmutable('2026-03-02')];
	}

	public function testOneMatchGivesTheRowAndTheRowAsTheChangeMakesIt(): void {
		$this->store->seed('site', 'portal', ['slug' => 'p', 'a' => 1, 'tags' => ['x']]);

		$change = $this->change(['where' => ['slug' => 'p'], 'set' => ['a' => 2, 'b.c' => 'z'], 'append' => ['tags' => 'y']]);
		$answer = $this->resolver->resolve($change, $this->context());

		$this->assertSame('', $answer['refusal']);
		$this->assertSame(1, $answer['row']['a']);
		$this->assertSame(2, $answer['merged']['a']);
		$this->assertSame('z', $answer['merged']['b']['c']);
		$this->assertSame(['x', 'y'], $answer['merged']['tags']);
		$this->assertSame(['a' => 2, 'b.c' => 'z'], $answer['set']);
		$this->assertSame(['tags' => 'y'], $answer['append']);
	}

	public function testAValueAlreadyInTheListIsNotAppendedTwice(): void {
		$this->store->seed('site', 'portal', ['slug' => 'p', 'tags' => ['x']]);

		$answer = $this->resolver->resolve($this->change(['where' => ['slug' => 'p'], 'append' => ['tags' => 'x']]), $this->context());

		$this->assertSame(['x'], $answer['merged']['tags']);
	}

	public function testAPlaceholderThatCannotBeFilledRefusesAndNamesIt(): void {
		$answer = $this->resolver->resolve($this->change(['where' => ['slug' => '{{cast:nobody.uid}}'], 'set' => ['a' => 1]]), $this->context());

		$this->assertStringStartsWith('cannot resolve ', $answer['refusal']);
		$this->assertStringContainsString('nobody', $answer['refusal']);
		$this->assertSame([], $answer['merged']);
		$this->assertArrayNotHasKey('skippable', $answer);
	}

	public function testMoreThanOneMatchRefuses(): void {
		$this->store->seed('site', 'portal', ['slug' => 'p']);
		$this->store->seed('site', 'portal', ['slug' => 'p']);

		$answer = $this->resolver->resolve($this->change(['where' => ['slug' => 'p'], 'set' => ['a' => 1]]), $this->context());

		$this->assertSame('2 site portal rows match {"slug":"p"}; a change needs exactly one to change', $answer['refusal']);
		$this->assertSame([], $answer['row']);
	}

	public function testNoMatchRefusesAndAnObjectOfTheFragmentIsNamed(): void {
		$this->store->seed('site', 'portal', ['slug' => 'q']);

		$none = $this->resolver->resolve($this->change(['where' => ['slug' => 'p'], 'set' => ['a' => 1]]), $this->context());
		$this->assertSame('no site portal with {"slug":"p"} to change', $none['refusal']);

		$unwritten = $this->resolver->resolve($this->change(['object' => 'mine', 'set' => ['a' => 1]]), $this->context());
		$this->assertSame('object "mine" is not written earlier in this fragment', $unwritten['refusal']);
	}

	public function testOnlyAnOptionalChangeThatFoundNothingMayBeLeftOut(): void {
		$optional = $this->change(['where' => ['slug' => 'p'], 'set' => ['a' => 1], 'optional' => true]);
		$this->assertTrue($this->resolver->resolve($optional, $this->context())['skippable']);

		$required = $this->change(['where' => ['slug' => 'p'], 'set' => ['a' => 1]]);
		$this->assertArrayNotHasKey('skippable', $this->resolver->resolve($required, $this->context()));

		$named = $this->change(['object' => 'mine', 'set' => ['a' => 1], 'optional' => true]);
		$this->assertArrayNotHasKey('skippable', $this->resolver->resolve($named, $this->context()));

		$this->store->seed('site', 'portal', ['slug' => 'p']);
		$this->store->seed('site', 'portal', ['slug' => 'p']);
		$this->assertArrayNotHasKey('skippable', $this->resolver->resolve($optional, $this->context()));
	}
}
