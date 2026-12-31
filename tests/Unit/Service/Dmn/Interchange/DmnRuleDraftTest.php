<?php

/**
 * Unit tests for DmnRuleDraft.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Dmn\Interchange
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Dmn\Interchange;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Dmn\Interchange\DmnRuleDraft;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Dmn\Interchange\DmnRuleDraft::class)]
class DmnRuleDraftTest extends TestCase {

	public function testAnEmptyRuleHasItsIdAndNoCellsAndNoDescription(): void {
		$this->assertSame(['id' => 'r1', 'inputEntries' => [], 'outputEntries' => []], (new DmnRuleDraft('r1', []))->toArray());
	}

	public function testCellsAreKeptInTheOrderTheyWereRead(): void {
		$draft = new DmnRuleDraft('r1', [['name' => 'answer']]);
		$draft->addInput('< 2');
		$draft->addInput('"gold"');
		$draft->addOutput(true);
		$draft->addOutput(null);

		$this->assertSame(['< 2', '"gold"'], $draft->toArray()['inputEntries']);
		$this->assertSame([true, null], $draft->toArray()['outputEntries']);
	}

	public function testTheInputPlaceCountsFromOneAndMovesOnWithEachCell(): void {
		$draft = new DmnRuleDraft('r7', []);
		$this->assertSame('rule r7, input 1', $draft->inputWhere());

		$draft->addInput('-');
		$this->assertSame('rule r7, input 2', $draft->inputWhere());
	}

	public function testTheOutputPlaceIsTheColumnNameOrItsPositionWhenUnnamed(): void {
		$draft = new DmnRuleDraft('r7', [['name' => 'answer'], ['label' => 'no name']]);
		$this->assertSame('rule r7, output answer', $draft->outputWhere());

		$draft->addOutput('yes');
		$this->assertSame('rule r7, output 1', $draft->outputWhere());

		$draft->addOutput('no');
		$this->assertSame('rule r7, output 2', $draft->outputWhere());
	}

	public function testTheDescriptionIsKeptEvenWhenEmptyAndTheLastOneWins(): void {
		$draft = new DmnRuleDraft('r1', []);
		$draft->describe('');
		$this->assertSame('', $draft->toArray()['description']);

		$draft->describe('Gold customers');
		$this->assertSame(['id' => 'r1', 'inputEntries' => [], 'outputEntries' => [], 'description' => 'Gold customers'], $draft->toArray());
	}
}
