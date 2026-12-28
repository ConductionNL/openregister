<?php

/**
 * Tests for splitting a role field's value into user entries and external addresses.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-send-email-external-recipients/spec.md#requirement-a-send-email-step-reaches-an-address-only-as-far-as-the-step-allows
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit createMock takes its class positionally.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Kernel\Contracts\Notifications\MessageAudienceInterface;
use OCA\OpenRegister\Service\Flow\RecipientFieldAddresses;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * An address is taken out only when it names no user; everything else stays for the user lookup.
 */
#[CoversClass(RecipientFieldAddresses::class)]
class RecipientFieldAddressesTest extends TestCase {

	/**
	 * The splitter, with `known@example.org` as the only address-shaped uid.
	 *
	 * @return RecipientFieldAddresses
	 */
	private function splitter(): RecipientFieldAddresses {
		$audience = $this->createMock(MessageAudienceInterface::class);
		$audience->method('userExists')->willReturnCallback(
			static fn (string $uid): bool => $uid === 'known@example.org'
		);

		return new RecipientFieldAddresses(recipientResolver: $audience);
	}//end splitter()

	/**
	 * A single string with an `@` that names no user is an address, trimmed.
	 *
	 * @return void
	 */
	public function testABareAddressIsTakenOut(): void {
		$this->assertSame(
			expected: ['rest' => [], 'addresses' => [['address' => 'a@example.org', 'name' => '']]],
			actual: $this->splitter()->splitAddresses(value: '  a@example.org ')
		);
	}//end testABareAddressIsTakenOut()

	/**
	 * A uid that looks like an address stays a user, and a plain uid stays too.
	 *
	 * @return void
	 */
	public function testAUserWinsOverAnAddress(): void {
		$this->assertSame(
			expected: ['rest' => ['known@example.org', 'alice'], 'addresses' => []],
			actual: $this->splitter()->splitAddresses(value: ['known@example.org', ' alice '])
		);
	}//end testAUserWinsOverAnAddress()

	/**
	 * An object with an email and no user id is an address with its name; one with a user id stays.
	 *
	 * @return void
	 */
	public function testObjectsSplitOnTheirUserId(): void {
		$withUser = ['uid' => 'bob', 'email' => 'bob@example.org'];
		$value = [
			['email' => 'c@example.org', 'displayName' => 'Carol'],
			['emailAddress' => 'd@example.org'],
			$withUser,
			['name' => 'No address'],
		];

		$this->assertSame(
			expected: [
				'rest'      => [$withUser, ['name' => 'No address']],
				'addresses' => [
					['address' => 'c@example.org', 'name' => 'Carol'],
					['address' => 'd@example.org', 'name' => ''],
				],
			],
			actual: $this->splitter()->splitAddresses(value: $value)
		);
	}//end testObjectsSplitOnTheirUserId()

	/**
	 * A value that is neither a string nor a list is left as it is.
	 *
	 * @return void
	 */
	public function testAScalarIsLeftAlone(): void {
		$this->assertSame(
			expected: ['rest' => 42, 'addresses' => []],
			actual: $this->splitter()->splitAddresses(value: 42)
		);
	}//end testAScalarIsLeftAlone()
}//end class
