<?php

/**
 * Edge tests for ObjectAccessHistory.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use DateTime;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Service\Audit\ObjectTrailReader;
use OCA\OpenRegister\Service\Rbac\ObjectAccessHistory;
use PHPUnit\Framework\TestCase;

/**
 * Malformed changes, unreadable moments and undated entries never produce an "as of" answer.
 *
 * Every timestamp carries an explicit UTC offset, so nothing depends on the server timezone.
 *
 * @covers \OCA\OpenRegister\Service\Rbac\ObjectAccessHistory
 * @uses \OCA\OpenRegister\Service\Rbac\ObjectPermissionsResolver
 * @uses \OCA\OpenRegister\Db\AuditTrail
 * @uses \OCA\OpenRegister\Service\Rbac\DenyResolver
 * @uses \OCA\OpenRegister\Service\Rbac\HoldersRun
 * @uses \OCA\OpenRegister\Service\Rbac\PermissionCatalogue
 * @uses \OCA\OpenRegister\Service\Rbac\RuleOrigin
 * @uses   \OCA\OpenRegister\Db\AuditTrail
 * @uses   \OCA\OpenRegister\Service\Rbac\DenyResolver
 * @uses   \OCA\OpenRegister\Service\Rbac\HoldersRun
 * @uses   \OCA\OpenRegister\Service\Rbac\PermissionCatalogue
 * @uses   \OCA\OpenRegister\Service\Rbac\RuleOrigin
 * @uses \OCA\OpenRegister\Service\Audit\ObjectTrailReader
 * @uses   \OCA\OpenRegister\Db\AuditTrail\ActionLookupOptions
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 */
class ObjectAccessHistoryEdgeTest extends TestCase {

	/**
	 * An audit entry.
	 *
	 * @param mixed       $changed The change set.
	 * @param string|null $at      When, or null for an undated entry.
	 *
	 * @return AuditTrail
	 */
	private function entry(mixed $changed, ?string $at): AuditTrail {
		$entry = new AuditTrail();
		$entry->setChanged($changed);
		$entry->setUser('admin');
		$entry->setAction('update');
		if ($at !== null) {
			$entry->setCreated(new DateTime($at));
		}

		return $entry;
	}//end entry()

	/**
	 * Malformed change payloads are skipped, and unreadable blocks read as null.
	 *
	 * @return void
	 */
	public function testMalformedChangesAreSkippedAndBlocksNormalised(): void {
		$history = (new ObjectAccessHistory())->forEntries(
			entries: $this->trailOf([
				$this->entry(changed: ['authorization' => 'not-a-diff'], at: '2026-03-01T00:00:00+00:00'),
				$this->entry(changed: null, at: '2026-03-01T00:00:00+00:00'),
				$this->entry(changed: ['authorization' => ['old' => '{broken', 'new' => '']], at: '2026-02-01T00:00:00+00:00'),
			])
		);

		$this->assertCount(1, $history['changes']);
		$this->assertNull($history['changes'][0]['from']);
		$this->assertNull($history['changes'][0]['to']);
		$this->assertSame('2026-02-01T00:00:00+00:00', $history['changes'][0]['at']);
		$this->assertNull($history['asOf'], 'No moment was asked, so there is no as-of answer.');
	}//end testMalformedChangesAreSkippedAndBlocksNormalised()

	/**
	 * A blank or unreadable moment gives no as-of answer.
	 *
	 * @return void
	 */
	public function testUnreadableMomentGivesNoAnswer(): void {
		$entries = [$this->entry(changed: ['authorization' => ['old' => null, 'new' => ['read' => ['a']]]], at: '2026-01-01T00:00:00+00:00')];

		$this->assertNull((new ObjectAccessHistory())->forEntries(entries: $this->trailOf($entries), moment: '  ')['asOf']);
		$this->assertNull((new ObjectAccessHistory())->forEntries(entries: $this->trailOf($entries), moment: 'not a moment at all')['asOf']);
	}//end testUnreadableMomentGivesNoAnswer()

	/**
	 * An undated change cannot answer; the next dated one before the moment does,
	 * and names the undated change as what came afterwards.
	 *
	 * @return void
	 */
	public function testUndatedChangeIsPassedOver(): void {
		$history = (new ObjectAccessHistory())->forEntries(
			entries: $this->trailOf([
				$this->entry(changed: ['authorization' => ['old' => ['read' => ['a']], 'new' => ['read' => ['b']]]], at: null),
				$this->entry(changed: ['authorization' => ['old' => null, 'new' => ['read' => ['a']]]], at: '2026-01-01T00:00:00+00:00'),
			]),
			moment: '2026-06-01T00:00:00+00:00'
		);

		$this->assertSame('2026-01-01T00:00:00+00:00', $history['asOf']['at']);
		$this->assertSame('admin', $history['asOf']['setBy']);
		$this->assertSame(['at' => null, 'by' => 'admin', 'to' => ['read' => ['b']]], $history['asOf']['changedAfterwardsBy']);
	}//end testUndatedChangeIsPassedOver()

	/**
	 * The rows as the trail reader hands them to the history: the fields, newest first.
	 *
	 * @param array<int, AuditTrail> $rows The rows.
	 *
	 * @return list<array<string, mixed>> The entries.
	 */
	private function trailOf(array $rows): array {
		$mapper = $this->createMock(AuditTrailMapperInterface::class);
		$mapper->method('findObjectActions')->willReturn($rows);

		return (new ObjectTrailReader(mapper: $mapper))->objectTrail(objectUuid: 'object-1', limit: 50);
	}//end trailOf()

	/**
	 * A block stored as JSON text that is not a map reads as null, and a change after the moment does not answer.
	 *
	 * @return void
	 */
	public function testScalarJsonBlockAndALaterChange(): void {
		$history = (new ObjectAccessHistory())->forEntries(
			entries: $this->trailOf([
				$this->entry(changed: ['authorization' => ['old' => '5', 'new' => '"text"']], at: '2026-09-01T00:00:00+00:00'),
				$this->entry(changed: ['authorization' => ['old' => null, 'new' => '{"read":["a"]}']], at: '2026-01-01T00:00:00+00:00'),
			]),
			moment: '2026-06-01T00:00:00+00:00'
		);

		$this->assertNull($history['changes'][0]['from']);
		$this->assertNull($history['changes'][0]['to']);
		$this->assertSame(['read' => ['a']], $history['changes'][1]['to']);
		$this->assertSame('2026-01-01T00:00:00+00:00', $history['asOf']['at']);
		$this->assertSame('2026-09-01T00:00:00+00:00', $history['asOf']['changedAfterwardsBy']['at']);
	}//end testScalarJsonBlockAndALaterChange()
}//end class
