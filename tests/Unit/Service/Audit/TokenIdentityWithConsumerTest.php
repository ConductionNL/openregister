<?php

/**
 * Direct tests for TokenIdentity: withConsumer(), isAttributable() and toArray().
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Kernel\Contracts\Value\NamedIdentifier;
use OCA\OpenRegister\Kernel\Contracts\Value\TokenIdentity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Kernel\Contracts\Value\TokenIdentity::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\NamedIdentifier::class)]
final class TokenIdentityWithConsumerTest extends TestCase {

	/**
	 * withConsumer keeps mechanism, token and owner, sets the consumer, and leaves the original alone.
	 *
	 * @return void
	 */
	public function testWithConsumerCopiesEverythingElse(): void {
		$identity = new TokenIdentity(
			'app-password',
			new NamedIdentifier('tok-1', 'Koppeling'),
			new NamedIdentifier('alice', 'Alice de Vries'),
		);

		$named = $identity->withConsumer(new NamedIdentifier('c-9', 'Zaaksysteem'));

		$this->assertNotSame($identity, $named);
		$this->assertSame(
			[
				'mechanism'    => 'app-password',
				'reference'    => 'tok-1',
				'name'         => 'Koppeling',
				'ownerUid'     => 'alice',
				'ownerName'    => 'Alice de Vries',
				'consumerUuid' => 'c-9',
				'consumer'     => 'Zaaksysteem',
			],
			$named->toArray()
		);
		$this->assertNull($identity->consumerUuid());
		$this->assertNull($identity->consumerName());
	}//end testWithConsumerCopiesEverythingElse()

	/**
	 * A later withConsumer replaces an earlier consumer.
	 *
	 * @return void
	 */
	public function testWithConsumerReplacesAnEarlierConsumer(): void {
		$identity = new TokenIdentity('oauth', null, null, new NamedIdentifier('c-1', 'Oud'));

		$named = $identity->withConsumer(new NamedIdentifier('c-2', 'Nieuw'));

		$this->assertSame('c-2', $named->consumerUuid());
		$this->assertSame('Nieuw', $named->consumerName());
		$this->assertSame('oauth', $named->mechanism());
		$this->assertNull($named->reference());
		$this->assertNull($named->ownerUid());
	}//end testWithConsumerReplacesAnEarlierConsumer()

	/**
	 * Attributable needs a non-empty token reference or a non-empty consumer name.
	 *
	 * @return void
	 */
	public function testAttributableNeedsATokenOrANamedConsumer(): void {
		$this->assertFalse((new TokenIdentity('session'))->isAttributable());
		$this->assertFalse((new TokenIdentity('basic', new NamedIdentifier('', 'naam')))->isAttributable());
		$this->assertTrue((new TokenIdentity('basic', new NamedIdentifier('tok', null)))->isAttributable());
		$this->assertFalse((new TokenIdentity('oauth', null, null, new NamedIdentifier('c-1', '')))->isAttributable());
		$this->assertFalse((new TokenIdentity('oauth', null, null, new NamedIdentifier('c-1', null)))->isAttributable());
		$this->assertTrue((new TokenIdentity('oauth', null, null, new NamedIdentifier(null, 'Zaaksysteem')))->isAttributable());
		$this->assertTrue((new TokenIdentity('session'))->withConsumer(new NamedIdentifier(null, 'Zaaksysteem'))->isAttributable());
	}//end testAttributableNeedsATokenOrANamedConsumer()

	/**
	 * Without any identifiers every reader is null and the array names only the mechanism.
	 *
	 * @return void
	 */
	public function testABareIdentity(): void {
		$identity = new TokenIdentity('session');

		$this->assertSame('session', $identity->mechanism());
		$this->assertNull($identity->name());
		$this->assertNull($identity->ownerName());
		$this->assertSame(
			[
				'mechanism'    => 'session',
				'reference'    => null,
				'name'         => null,
				'ownerUid'     => null,
				'ownerName'    => null,
				'consumerUuid' => null,
				'consumer'     => null,
			],
			$identity->toArray()
		);
	}//end testABareIdentity()
}//end class
