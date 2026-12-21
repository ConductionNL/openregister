<?php

/**
 * MemberOfRowFilter keeps the membership rows that pass the operand's `where` and validity window.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\OperatorEvaluator;
use OCA\OpenRegister\Service\Rbac\MemberOfRowFilter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(MemberOfRowFilter::class)]
#[UsesClass(OperatorEvaluator::class)]
#[UsesClass(ObjectEntity::class)]
class MemberOfRowFilterTest extends TestCase {

	private function filter(): MemberOfRowFilter {
		return new MemberOfRowFilter(new OperatorEvaluator(new NullLogger()));
	}

	/**
	 * Anna is inkijker in adm-1, boekhouder in adm-2 until yesterday, and boekhouder in adm-4 with no end.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function memberships(): array {
		$yesterday = date('Y-m-d', strtotime('-1 day'));

		return [
			['administrationId' => 'adm-1', 'role' => 'inkijker', 'validFrom' => '2020-01-01', 'validUntil' => null],
			['administrationId' => 'adm-2', 'role' => 'boekhouder', 'validFrom' => '2020-01-01', 'validUntil' => $yesterday . 'T00:00:00+00:00'],
			['administrationId' => 'adm-4', 'role' => 'boekhouder', 'validFrom' => '2020-01-01', 'validUntil' => null],
		];
	}

	public function testTheRoleFilterAndValidityWindowNarrowTheSet(): void {
		$spec = ['where' => ['role' => ['$in' => ['boekhouder']]], 'current' => ['from' => 'validFrom', 'until' => 'validUntil']];

		$kept = $this->filter()->countedRows($this->memberships(), $spec);

		$this->assertSame(['adm-4'], array_column($kept, 'administrationId'));
	}

	public function testAPlainWhereValueMatchesExactlyAndNoWindowKeepsExpiredRows(): void {
		$spec = ['where' => ['role' => 'boekhouder'], 'current' => null];

		$this->assertSame(['adm-2', 'adm-4'], array_column($this->filter()->countedRows($this->memberships(), $spec), 'administrationId'));
	}

	public function testARowThatHasNotStartedYetDoesNotCount(): void {
		$future = date('Y-m-d', strtotime('+3 days'));
		$rows = [['administrationId' => 'adm-9', 'role' => 'boekhouder', 'validFrom' => $future, 'validUntil' => null]];

		$this->assertSame([], $this->filter()->countedRows($rows, ['where' => [], 'current' => ['from' => 'validFrom', 'until' => 'validUntil']]));
	}

	public function testObjectRowsAreReadThroughTheirDataAndNonArrayRowsAreDropped(): void {
		$entity = new ObjectEntity();
		$entity->setObject(['administrationId' => 'adm-7', 'role' => 'boekhouder']);

		$kept = $this->filter()->countedRows([$entity, 'not a row', 42], ['where' => ['role' => 'boekhouder'], 'current' => null]);

		$this->assertSame(['adm-7'], array_column($kept, 'administrationId'));
	}
}
