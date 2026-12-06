<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use DateTime;
use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Object\DraftExpiry;
use OCA\OpenRegister\Service\Object\DraftExpiryPair;
use OCA\OpenRegister\Service\Object\ExpiredDraftLister;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Which drafts have expired: a draft whose last change (or creation) lies before the cutoff,
 * listed per register and schema through two queries, read up to the page cap and counted beyond it.
 */
class ExpiredDraftListerTest extends TestCase {
	/**
	 * The cutoff used throughout.
	 *
	 * @return DateTimeImmutable
	 */
	private function cutoff(): DateTimeImmutable {
		return new DateTimeImmutable(datetime: '2026-11-05T12:00:00+00:00');
	}//end cutoff()

	/**
	 * An object with the given status and moments.
	 *
	 * @param string      $uuid    The uuid.
	 * @param string      $status  The status.
	 * @param string|null $updated The updated moment.
	 * @param string|null $created The created moment.
	 *
	 * @return ObjectEntity
	 */
	private function object(string $uuid, string $status, ?string $updated, ?string $created): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setStatus($status);
		if ($updated !== null) {
			$object->setUpdated(new DateTime(datetime: $updated));
		}

		if ($created !== null) {
			$object->setCreated(new DateTime(datetime: $created));
		}

		return $object;
	}//end object()

	/**
	 * A register and schema pair with ids 3 and 7.
	 *
	 * @return DraftExpiryPair
	 */
	private function pair(): DraftExpiryPair {
		$register = new Register();
		$register->setId(3);
		$register->setSlug('woo');
		$schema = new Schema();
		$schema->setId(7);
		$schema->setSlug('besluit');

		return new DraftExpiryPair(register: $register, schema: $schema, cutoff: $this->cutoff());
	}//end pair()

	/**
	 * A lister over the given objects double.
	 *
	 * @param ObjectOperationsInterface $objects The objects double.
	 *
	 * @return ExpiredDraftLister
	 */
	private function lister(ObjectOperationsInterface $objects): ExpiredDraftLister {
		return new ExpiredDraftLister(objects: $objects, logger: $this->createMock(originalClassName: LoggerInterface::class));
	}//end lister()

	/**
	 * Whether a draft with these fields is expired at the cutoff.
	 *
	 * @param ExpiredDraftLister $lister  The lister.
	 * @param string             $uuid    The uuid.
	 * @param string             $status  The status.
	 * @param string|null        $updated The updated moment.
	 * @param string|null        $created The created moment.
	 *
	 * @return boolean
	 */
	private function expired(ExpiredDraftLister $lister, string $uuid, string $status, ?string $updated, ?string $created): bool {
		$candidate = $this->object(uuid: $uuid, status: $status, updated: $updated, created: $created);

		return $lister->isExpired(candidate: $candidate, cutoff: $this->cutoff());
	}//end expired()

	/**
	 * Only a draft with a uuid whose last change lies strictly before the cutoff is expired.
	 *
	 * @return void
	 */
	public function testIsExpiredOnlyForAnOldDraft(): void {
		$lister = $this->lister(objects: $this->createMock(originalClassName: ObjectOperationsInterface::class));
		$cutoff = $this->cutoff();

		$this->assertTrue(condition: $this->expired(lister: $lister, uuid: 'a', status: 'draft', updated: '2026-11-01', created: null));
		$this->assertTrue(condition: $this->expired(lister: $lister, uuid: 'b', status: 'draft', updated: null, created: '2026-10-01'));
		$this->assertFalse(condition: $this->expired(lister: $lister, uuid: 'c', status: 'draft', updated: '2026-11-20', created: '2026-10-01'));
		$this->assertFalse(condition: $this->expired(lister: $lister, uuid: 'd', status: 'draft', updated: '2026-11-05T12:00:00+00:00', created: null));
		$this->assertFalse(condition: $this->expired(lister: $lister, uuid: 'e', status: 'published', updated: '2026-01-01', created: null));
		$this->assertFalse(condition: $this->expired(lister: $lister, uuid: '', status: 'draft', updated: '2026-01-01', created: null));
		$this->assertFalse(condition: $this->expired(lister: $lister, uuid: 'f', status: 'draft', updated: null, created: null));
		$this->assertFalse(condition: $lister->isExpired(candidate: ['uuid' => 'g'], cutoff: $cutoff));
	}//end testIsExpiredOnlyForAnOldDraft()

	/**
	 * Two queries, changed-before and never-changed-created-before, both scoped to the pair and the draft lens,
	 * without RBAC or multitenancy; the uuids found by both are listed once.
	 *
	 * @return void
	 */
	public function testTwoQueriesAreAskedAndTheUuidsListedOnce(): void {
		$queries = [];
		$objects = $this->createMock(originalClassName: ObjectOperationsInterface::class);
		$objects->expects($this->exactly(count: 2))->method('searchObjects')->willReturnCallback(
			function (array $query, bool $_rbac, bool $_multitenancy) use (&$queries): array {
				$queries[] = [$query, $_rbac, $_multitenancy];
				return [$this->object(uuid: 'old', status: 'draft', updated: null, created: '2026-10-01')];
			}
		);

		[$expired, $unread] = $this->lister(objects: $objects)->expiredIn(pair: $this->pair());

		$this->assertSame(expected: ['old'], actual: $expired);
		$this->assertSame(expected: 0, actual: $unread);
		$this->assertSame(expected: ['register' => '3', 'schema' => '7', 'updated' => ['lt' => '2026-11-05 12:00:00']], actual: $queries[0][0]['@self']);
		$this->assertSame(
			expected: ['register' => '3', 'schema' => '7', 'updated' => 'IS NULL', 'created' => ['lt' => '2026-11-05 12:00:00']],
			actual: $queries[1][0]['@self']
		);
		$this->assertSame(expected: 'true', actual: $queries[0][0]['_drafts']);
		$this->assertSame(expected: [DraftExpiry::PAGE_SIZE, 0], actual: [$queries[0][0]['_limit'], $queries[0][0]['_offset']]);
		$this->assertSame(expected: [false, false], actual: [$queries[0][1], $queries[0][2]]);
	}//end testTwoQueriesAreAskedAndTheUuidsListedOnce()

	/**
	 * A list that cannot be read stops the pair: nothing more is asked and nothing is counted unread.
	 *
	 * @return void
	 */
	public function testAListThatCannotBeReadStopsThePair(): void {
		$objects = $this->createMock(originalClassName: ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('searchObjects')->willThrowException(new RuntimeException(message: 'database gone'));
		$objects->expects($this->never())->method('countSearchObjects');
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		$result = (new ExpiredDraftLister(objects: $objects, logger: $logger))->expiredIn(pair: $this->pair());

		$this->assertSame(expected: [[], 0], actual: $result);
	}//end testAListThatCannotBeReadStopsThePair()

	/**
	 * Full pages are read up to the cap; beyond it the rest is counted as unread, and the second query is only counted.
	 *
	 * @return void
	 */
	public function testBeyondTheCapTheRestIsCounted(): void {
		$draft   = $this->object(uuid: 'same', status: 'draft', updated: '2026-10-01', created: null);
		$page    = array_fill(start_index: 0, count: DraftExpiry::PAGE_SIZE, value: $draft);
		$objects = $this->createMock(originalClassName: ObjectOperationsInterface::class);
		$objects->expects($this->exactly(count: DraftExpiry::MAX_PAGES))->method('searchObjects')->willReturn($page);
		$objects->expects($this->exactly(count: 2))->method('countSearchObjects')->willReturnCallback(
			static function (array $query): int {
				if (isset($query['@self']['created']) === true) {
					return 12;
				}

				return ((DraftExpiry::MAX_PAGES * DraftExpiry::PAGE_SIZE) + 30);
			}
		);

		[$expired, $unread] = $this->lister(objects: $objects)->expiredIn(pair: $this->pair());

		$this->assertSame(expected: ['same'], actual: $expired);
		$this->assertSame(expected: 42, actual: $unread);
	}//end testBeyondTheCapTheRestIsCounted()
}//end class
