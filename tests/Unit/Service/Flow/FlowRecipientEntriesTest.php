<?php

/**
 * The split of a recipient field into addresses and user entries.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Kernel\Contracts\Notifications\MessageAudienceInterface;
use OCA\OpenRegister\Service\Flow\FlowRecipientEntries;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowRecipientEntries::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowScalarText::class)]
final class FlowRecipientEntriesTest extends TestCase {

	/**
	 * The splitter, where only the given uids exist as users.
	 *
	 * @param list<string> $users The existing uids.
	 *
	 * @return FlowRecipientEntries
	 */
	private function splitter(array $users): FlowRecipientEntries {
		$audience = $this->createMock(MessageAudienceInterface::class);
		$audience->method('userExists')->willReturnCallback(static fn (string $uid): bool => in_array($uid, $users, true));

		return new FlowRecipientEntries(recipientResolver: $audience);
	}//end splitter()

	/**
	 * A bare address that names no user is an address; a uid that looks like one stays a user entry.
	 *
	 * @return void
	 */
	public function testABareAddressIsSplitOffUnlessItIsAUser(): void {
		$split = $this->splitter(['odd@uid'])->split(value: [' bob@example.com ', 'odd@uid', 'carol']);

		$this->assertSame([['address' => 'bob@example.com', 'name' => '']], $split['addresses']);
		$this->assertSame(['odd@uid', 'carol'], $split['rest']);
	}//end testABareAddressIsSplitOffUnlessItIsAUser()

	/**
	 * A mapped entry with an email and no user id is an address with its name; one with a user id stays.
	 *
	 * @return void
	 */
	public function testAMappedEntryIsAnAddressOnlyWithoutAUserId(): void {
		$split = $this->splitter([])->split(value: [
			['email' => 'dave@example.com', 'displayName' => 'Dave'],
			['uid' => 'erin', 'email' => 'erin@example.com'],
			['name' => 'nobody'],
		]);

		$this->assertSame([['address' => 'dave@example.com', 'name' => 'Dave']], $split['addresses']);
		$this->assertSame([['uid' => 'erin', 'email' => 'erin@example.com'], ['name' => 'nobody']], $split['rest']);
	}//end testAMappedEntryIsAnAddressOnlyWithoutAUserId()

	/**
	 * A single string is treated as a list of one, and a value that is neither text nor a list passes through.
	 *
	 * @return void
	 */
	public function testAStringIsAListOfOneAndOtherValuesPassThrough(): void {
		$one = $this->splitter([])->split(value: 'fay@example.com');
		$this->assertSame([['address' => 'fay@example.com', 'name' => '']], $one['addresses']);
		$this->assertSame([], $one['rest']);

		$this->assertSame(['rest' => 7, 'addresses' => []], $this->splitter([])->split(value: 7));
		$this->assertSame(['rest' => null, 'addresses' => []], $this->splitter([])->split(value: null));
	}//end testAStringIsAListOfOneAndOtherValuesPassThrough()
}//end class
