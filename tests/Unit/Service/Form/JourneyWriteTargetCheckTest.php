<?php

/**
 * Unit tests for JourneyWriteTargetCheck: the `targetBy` and `targets` findings of a repeating journey write.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Form
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-write-may-repeat-per-list-item-each-item-to-its-own-target-req-fjr-009
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Form;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Form\JourneyListField;
use OCA\OpenRegister\Service\Form\JourneyRepeatingWriteCheck;
use OCA\OpenRegister\Service\Form\JourneyWriteTargetCheck;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

final class JourneyWriteTargetCheckTest extends TestCase {

	private function check(): JourneyWriteTargetCheck {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf(str_replace(['%1$s', '%2$s'], '%s', $text), $parameters)
		);

		return new JourneyWriteTargetCheck($l10n);
	}

	private function list(): JourneyListField {
		return new JourneyListField(
			['key' => 'producten', 'type' => 'product-list', 'columns' => [['key' => 'product', 'options' => ['parkeren', 'afval']]]]
		);
	}

	public function testTargetsOfKeysEachTargetByItsValueAndReadsANonArrayTargetAsEmpty(): void {
		$write = ['targets' => ['parkeren' => ['register' => 'r', 'schema' => 'p'], 'afval' => 'kapot']];

		$this->assertSame(['parkeren' => ['register' => 'r', 'schema' => 'p'], 'afval' => []], $this->check()->targetsOf($write));
	}

	public function testTargetsOfIsEmptyForAWriteWithoutAMapOfTargets(): void {
		$this->assertSame([], $this->check()->targetsOf([]));
		$this->assertSame([], $this->check()->targetsOf(['targets' => []]));
		$this->assertSame([], $this->check()->targetsOf(['targets' => [['register' => 'r', 'schema' => 's']]]));
		$this->assertSame([], $this->check()->targetsOf(['targets' => 'r/s']));
	}

	public function testAWriteWithATargetForEveryValueHasNoFindings(): void {
		$write = [
			'targetBy' => 'product',
			'targets'  => ['parkeren' => ['register' => 'r', 'schema' => 'p'], 'afval' => ['register' => 'r', 'schema' => 'a']],
		];

		$this->assertSame([], $this->check()->findings($write, $this->list()));
	}

	public function testTargetsWithoutTargetByAreFound(): void {
		$findings = $this->check()->findings(['targets' => ['parkeren' => ['register' => 'r', 'schema' => 'p']]], $this->list());

		$this->assertSame([JourneyRepeatingWriteCheck::TARGET_BY_MISSING], array_column($findings, 'code'));
	}

	public function testATargetWithoutASchemaIsFoundAndNamesItsValue(): void {
		$write = [
			'targetBy' => 'product',
			'targets'  => ['parkeren' => ['register' => 'r'], 'afval' => ['register' => 'r', 'schema' => 'a']],
		];

		$findings = $this->check()->findings($write, $this->list());

		$this->assertCount(1, $findings);
		$this->assertSame(JourneyRepeatingWriteCheck::TARGET_INVALID, $findings[0]['code']);
		$this->assertSame('parkeren', $findings[0]['product']);
		$this->assertSame('parkeren: the target needs a register and a schema.', $findings[0]['message']);
	}

	public function testAValueTheListCanHoldWithoutATargetIsFound(): void {
		$write = ['targetBy' => 'product', 'targets' => ['parkeren' => ['register' => 'r', 'schema' => 'p']]];

		$findings = $this->check()->findings($write, $this->list());

		$this->assertCount(1, $findings);
		$this->assertSame(JourneyRepeatingWriteCheck::TARGET_MISSING, $findings[0]['code']);
		$this->assertSame('afval', $findings[0]['product']);
		$this->assertSame('afval can be chosen for product, but the write has no target for it.', $findings[0]['message']);
	}

	public function testMissingValuesAreNotCheckedWithoutAList(): void {
		$write = ['targetBy' => 'product', 'targets' => ['parkeren' => ['register' => 'r', 'schema' => 'p']]];

		$this->assertSame([], $this->check()->findings($write, null));
	}

	public function testFindingsComeInOrderTargetByThenInvalidThenMissing(): void {
		$write = ['targets' => ['parkeren' => ['register' => 'r']]];

		$codes = array_column($this->check()->findings($write, $this->list()), 'code');

		$this->assertSame([JourneyRepeatingWriteCheck::TARGET_BY_MISSING, JourneyRepeatingWriteCheck::TARGET_INVALID], $codes);
	}
}
