<?php

/**
 * RbacRowPredicateTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Db\MagicMapper\RbacAccessCall;
use OCA\OpenRegister\Db\MagicMapper\RbacRowPredicate;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacQueryInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The RBAC row predicate is null when the caller bypasses RBAC, a false condition when no rule admits a row, and the
 * OR of the admitting conditions otherwise.
 */
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacAccessCall::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\RbacRowPredicate::class)]
class RbacRowPredicateTest extends TestCase {

	/**
	 * The predicate for a call whose RBAC query answers this.
	 *
	 * @param array<string, mixed> $result The RBAC query's answer.
	 *
	 * @return string|null
	 */
	private function predicate(array $result): ?string {
		$call = new RbacAccessCall(schema: new Schema());
		$rbac = $this->createMock(MagicRbacQueryInterface::class);
		$rbac->expects($this->once())->method('buildRbacConditionsSql')->with($call)->willReturn($result);

		return (new RbacRowPredicate(rbac: $rbac))->forCall(call: $call);
	}//end predicate()

	public function testABypassingCallHasNoPredicate(): void {
		$this->assertNull($this->predicate(['bypass' => true, 'conditions' => ['owner = :u']]));
	}//end testABypassingCallHasNoPredicate()

	public function testNoAdmittingConditionDeniesEveryRow(): void {
		$this->assertSame('1 = 0', $this->predicate(['bypass' => false, 'conditions' => []]));
		$this->assertSame('1 = 0', $this->predicate([]));
		$this->assertSame(RbacRowPredicate::NONE, $this->predicate(['bypass' => 'yes']));
	}//end testNoAdmittingConditionDeniesEveryRow()

	public function testTheAdmittingConditionsAreOredTogether(): void {
		$this->assertSame('(owner = :u)', $this->predicate(['conditions' => ['owner = :u']]));
		$this->assertSame("(owner = :u OR _public = 'true')", $this->predicate(['bypass' => false, 'conditions' => ['owner = :u', "_public = 'true'"]]));
	}//end testTheAdmittingConditionsAreOredTogether()
}//end class
