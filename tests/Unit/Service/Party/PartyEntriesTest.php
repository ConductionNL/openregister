<?php

/**
 * Unit tests for PartyEntries: the normalisers of a party's stored addresses and indicators.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Party;

use OCA\OpenRegister\Service\Party\PartyEntries;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Party\PartyEntries::class)]
final class PartyEntriesTest extends TestCase {

	private PartyEntries $entries;

	protected function setUp(): void {
		$this->entries = new PartyEntries();
	}

	public function testAnythingButAListHoldsNoEntries(): void {
		$this->assertSame([], $this->entries->addresses(raw: 'a@example.org'));
		$this->assertSame([], $this->entries->indicators(raw: null));
	}

	public function testAPlainStringIsACorrespondenceEmailAddress(): void {
		$this->assertSame(
			[['kind' => 'correspondence', 'type' => 'email', 'value' => 'a@example.org', 'label' => null]],
			$this->entries->addresses(raw: ['  a@example.org '])
		);
	}

	public function testAnAddressReadsValueThenEmailThenAddressAndKeepsItsKindTypeAndLabel(): void {
		$this->assertSame(
			[
				['kind' => 'visiting', 'type' => 'postal', 'value' => 'Main St 1', 'label' => 'Office'],
				['kind' => 'correspondence', 'type' => 'email', 'value' => 'b@example.org', 'label' => null],
				['kind' => 'correspondence', 'type' => 'email', 'value' => 'c@example.org', 'label' => null],
			],
			$this->entries->addresses(raw: [
				['value' => 'Main St 1', 'kind' => 'visiting', 'type' => 'postal', 'label' => 'Office', 'email' => 'ignored'],
				['email' => 'b@example.org', 'address' => 'ignored'],
				['address' => 'c@example.org'],
			])
		);
	}

	public function testAnAddressWithoutAValueOrOfAnotherShapeIsDropped(): void {
		$this->assertSame([], $this->entries->addresses(raw: [['value' => '   '], ['kind' => 'visiting'], 42, ['value' => ['x']]]));
	}

	public function testAPlainStringIsAWarningIndicatorLabelledByItsKey(): void {
		$this->assertSame(
			[['key' => 'deceased', 'label' => 'deceased', 'effect' => 'warn', 'note' => null]],
			$this->entries->indicators(raw: ['deceased'])
		);
	}

	public function testAnIndicatorKeepsAKnownEffectAndFallsBackToWarn(): void {
		$this->assertSame(
			[
				['key' => 'secret', 'label' => 'Secret address', 'effect' => 'refuse-publication', 'note' => 'court order'],
				['key' => 'other', 'label' => 'other', 'effect' => 'warn', 'note' => null],
			],
			$this->entries->indicators(raw: [
				['key' => 'secret', 'label' => 'Secret address', 'effect' => 'refuse-publication', 'note' => 'court order'],
				['key' => 'other', 'effect' => 'explode'],
				['label' => 'no key'],
			])
		);
	}

	public function testTextTrimsScalarsAndAnswersNullForEmptyOrNonScalar(): void {
		$this->assertSame('7', $this->entries->text(value: 7));
		$this->assertSame('x', $this->entries->text(value: ' x '));
		$this->assertNull($this->entries->text(value: '  '));
		$this->assertNull($this->entries->text(value: ['x']));
		$this->assertNull($this->entries->text(value: null));
	}

	public function testAValueIsComparedTrimmedAndLowercased(): void {
		$this->assertSame('ä@example.org', $this->entries->value(value: '  Ä@Example.ORG '));
	}
}
