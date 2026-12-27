<?php

/**
 * Unit tests for ObjectWriteOwnerPort.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Kernel\Contracts\Core\CallerNotice;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteItem;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteOwnerPort;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Tests for ObjectWriteOwnerPort::handoff(): which kind of handoff an owner option becomes.
 */
final class ObjectWriteOwnerPortTest extends TestCase {

	/**
	 * An item asking for $owner, taken from the run's identity or not.
	 *
	 * @param string $owner           The requested owner.
	 * @param bool   $fromRunIdentity Whether the owner is the run's own identity.
	 *
	 * @return ObjectWriteItem
	 */
	private function item(string $owner, bool $fromRunIdentity): ObjectWriteItem {
		$item = (new ReflectionClass(objectOrClass: ObjectWriteItem::class))->newInstanceWithoutConstructor();
		$item->owner = $owner;
		$item->ownerFromRunIdentity = $fromRunIdentity;
		return $item;
	}//end item()

	/**
	 * An owner named in the node tells the previous owner.
	 *
	 * @return void
	 */
	public function testANamedOwnerIsAnAnnouncedHandoff(): void {
		$handoff = (new ObjectWriteOwnerPort())->handoff(item: $this->item(owner: 'alice', fromRunIdentity: false));

		self::assertSame(expected: 'alice', actual: $handoff->newOwner);
		self::assertSame(expected: CallerNotice::Send, actual: $handoff->callerNotice);
	}//end testANamedOwnerIsAnAnnouncedHandoff()

	/**
	 * The run's own identity as owner stays quiet towards the caller.
	 *
	 * @return void
	 */
	public function testTheRunIdentityIsAQuietHandoff(): void {
		$handoff = (new ObjectWriteOwnerPort())->handoff(item: $this->item(owner: 'bob', fromRunIdentity: true));

		self::assertSame(expected: 'bob', actual: $handoff->newOwner);
		self::assertSame(expected: CallerNotice::Skip, actual: $handoff->callerNotice);
	}//end testTheRunIdentityIsAQuietHandoff()
}//end class
