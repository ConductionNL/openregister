<?php

/**
 * Direct tests for CasePlanDefinition::originOf(): a node flagged discretionary with a literal true is
 * discretionary; every other node is defined.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Case;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\CaseItem;
use OCA\OpenRegister\Service\Case\CasePlanDefinition;
use OCA\OpenRegister\Service\Case\CaseSentryEvaluator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Case\CasePlanDefinition::class)]
final class CasePlanOriginOfTest extends TestCase {

	/**
	 * The origin of a node.
	 *
	 * @param array  $node     The plan node.
	 * @param string $expected The origin.
	 *
	 * @return void
	 */
	#[DataProvider('nodes')]
	public function testTheOriginFollowsTheDiscretionaryFlag(array $node, string $expected): void {
		$definition = new CasePlanDefinition($this->createStub(CaseSentryEvaluator::class));

		$this->assertSame($expected, $definition->originOf($node));
	}

	/**
	 * @return array<string, array{0: array, 1: string}>
	 */
	public static function nodes(): array {
		return [
			'discretionary'        => [['id' => 't1', 'discretionary' => true], CaseItem::ORIGIN_DISCRETIONARY],
			'explicitly defined'   => [['id' => 't1', 'discretionary' => false], CaseItem::ORIGIN_DEFINED],
			'no flag'              => [['id' => 't1'], CaseItem::ORIGIN_DEFINED],
			'string true'          => [['discretionary' => 'true'], CaseItem::ORIGIN_DEFINED],
			'one'                  => [['discretionary' => 1], CaseItem::ORIGIN_DEFINED],
			'empty node'           => [[], CaseItem::ORIGIN_DEFINED],
		];
	}

	/**
	 * The two origins are the stored values.
	 *
	 * @return void
	 */
	public function testTheOriginsAreTheStoredValues(): void {
		$this->assertSame('discretionary', CaseItem::ORIGIN_DISCRETIONARY);
		$this->assertSame('defined', CaseItem::ORIGIN_DEFINED);
	}
}//end class
