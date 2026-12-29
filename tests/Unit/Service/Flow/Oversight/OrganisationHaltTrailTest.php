<?php

/**
 * Unit tests for OrganisationHaltTrail.
 *
 * Pins the one audit entry a halt or resume writes: the action, the changed
 * values, a fresh uuid and moment, and the acting user or the system.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Oversight
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Oversight;

use DateTimeImmutable;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditEntry;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditEntryWriterInterface;
use OCA\OpenRegister\Service\Flow\Oversight\OrganisationHaltTrail;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * Pins the audit entry of an organisation halt.
 */
final class OrganisationHaltTrailTest extends TestCase {

	/**
	 * Record one action and return the entries the writer was given.
	 *
	 * @param IUser|null          $user    The signed-in user, if any.
	 * @param string              $action  The action recorded.
	 * @param array<string,mixed> $changed The changed values.
	 *
	 * @return list<mixed>
	 */
	private function recorded(?IUser $user, string $action, array $changed): array {
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$written = [];
		$audit   = $this->createMock(originalClassName: AuditEntryWriterInterface::class);
		$audit->expects($this->once())->method('writeAuditEntries')->willReturnCallback(
			static function (array $entries) use (&$written): void {
				$written = $entries;
			}
		);

		(new OrganisationHaltTrail(audit: $audit, session: $session))->record(action: $action, changed: $changed);

		return $written;
	}//end recorded()

	/**
	 * A halt by a signed-in user is one entry with the action, the values and the user.
	 *
	 * @return void
	 */
	public function testAHaltByAUserIsRecordedAsThatUser(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('alice');
		$user->method('getDisplayName')->willReturn('Alice Admin');

		$before  = new DateTimeImmutable();
		$entries = $this->recorded(user: $user, action: 'organisation.halted', changed: ['organisation' => 'org-1', 'reason' => 'audit']);
		$after   = new DateTimeImmutable();

		$this->assertCount(expectedCount: 1, haystack: $entries);
		$entry = $entries[0];
		$this->assertInstanceOf(expected: AuditEntry::class, actual: $entry);
		$this->assertSame(expected: 'organisation.halted', actual: $entry->change->action);
		$this->assertSame(expected: ['organisation' => 'org-1', 'reason' => 'audit'], actual: $entry->change->changed);
		$this->assertNull(actual: $entry->change->objectUuid);
		$this->assertGreaterThanOrEqual(expected: $before, actual: $entry->change->created);
		$this->assertLessThanOrEqual(expected: $after, actual: $entry->change->created);
		$this->assertSame(expected: 'alice', actual: $entry->actor->user);
		$this->assertSame(expected: 'Alice Admin', actual: $entry->actor->userName);
		$this->assertNull(actual: $entry->flowHop);
		$this->assertMatchesRegularExpression(
			pattern: '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/',
			string: $entry->uuid
		);
	}//end testAHaltByAUserIsRecordedAsThatUser()

	/**
	 * Without a signed-in user the entry names the system.
	 *
	 * @return void
	 */
	public function testWithoutAUserTheSystemIsTheActor(): void {
		$entries = $this->recorded(user: null, action: 'organisation.resumed', changed: []);

		$this->assertSame(expected: 'system', actual: $entries[0]->actor->user);
		$this->assertSame(expected: 'System', actual: $entries[0]->actor->userName);
		$this->assertSame(expected: 'organisation.resumed', actual: $entries[0]->change->action);
		$this->assertSame(expected: [], actual: $entries[0]->change->changed);
	}//end testWithoutAUserTheSystemIsTheActor()

	/**
	 * Every entry gets its own uuid.
	 *
	 * @return void
	 */
	public function testEveryEntryHasItsOwnUuid(): void {
		$first  = $this->recorded(user: null, action: 'organisation.halted', changed: []);
		$second = $this->recorded(user: null, action: 'organisation.halted', changed: []);

		$this->assertNotSame(expected: $first[0]->uuid, actual: $second[0]->uuid);
	}//end testEveryEntryHasItsOwnUuid()
}//end class
