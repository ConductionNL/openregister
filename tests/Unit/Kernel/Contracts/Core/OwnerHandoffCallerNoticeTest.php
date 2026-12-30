<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core;

use OCA\OpenRegister\Kernel\Contracts\Core\CallerNotice;
use OCA\OpenRegister\Kernel\Contracts\Core\OwnerHandoff;
use PHPUnit\Framework\TestCase;

/**
 * A handover says whether the caller hears of it with CallerNotice, not a boolean flag.
 *
 * @spec openspec/changes/flow-write-owner/specs/flow-object-write-node/spec.md
 */
final class OwnerHandoffCallerNoticeTest extends TestCase {

	/**
	 * A plain handover tells the previous owner, the caller included.
	 *
	 * @return void
	 */
	public function testAPlainHandoverSendsTheNotice(): void {
		$handoff = new OwnerHandoff(newOwner: 'kees');

		$this->assertSame('kees', $handoff->newOwner);
		$this->assertSame(CallerNotice::Send, $handoff->callerNotice);
	}//end testAPlainHandoverSendsTheNotice()

	/**
	 * A handover can skip the notice to a caller who was the owner.
	 *
	 * @return void
	 */
	public function testAHandoverCanSkipTheCallersNotice(): void {
		$handoff = new OwnerHandoff(newOwner: 'kees', callerNotice: CallerNotice::Skip);

		$this->assertSame(CallerNotice::Skip, $handoff->callerNotice);
	}//end testAHandoverCanSkipTheCallersNotice()

	/**
	 * The contract's constructor takes no boolean argument any more.
	 *
	 * @return void
	 */
	public function testTheConstructorTakesNoBooleanFlag(): void {
		$types = array_map(
			static fn (\ReflectionParameter $parameter): string => (string) $parameter->getType(),
			(new \ReflectionMethod(OwnerHandoff::class, '__construct'))->getParameters()
		);

		$this->assertNotContains('bool', $types);
	}//end testTheConstructorTakesNoBooleanFlag()
}//end class
