<?php

/**
 * CascadeRestoreClassifierTest: the cascade restore classifier keeps its own contract.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Deletion
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Deletion;

use DateTimeImmutable;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreClassifier;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreContext;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreService;
use OCA\OpenRegister\Service\Deletion\DeletedObjectAuthorizerInterface;
use OCA\OpenRegister\Service\Deletion\DeletionWindowService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Sorts each cascade audit row into restore, already, gone or forbidden.
 */
#[CoversClass(CascadeRestoreClassifier::class)]
final class CascadeRestoreClassifierTest extends TestCase {

	/**
	 * @var DeletedObjectAuthorizerInterface&MockObject
	 */
	private DeletedObjectAuthorizerInterface $authorizer;

	/**
	 * @var DeletionWindowService&MockObject
	 */
	private DeletionWindowService $windows;

	/**
	 * Builds the mocks: the user may do anything and no object has a window.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->authorizer = $this->createMock(DeletedObjectAuthorizerInterface::class);
		$this->authorizer->method('userMayActOnDeletedObject')->willReturn(true);
		$this->windows = $this->createMock(DeletionWindowService::class);
		$this->windows->method('windowOf')->willReturn(null);
	}//end setUp()

	/**
	 * Builds a stored object, soft-deleted at the given moment when one is given.
	 *
	 * @param string      $uuid      The uuid.
	 * @param string|null $deletedAt The deletion moment, or null for a live object.
	 *
	 * @return ObjectEntity The object.
	 */
	private function object(string $uuid, ?string $deletedAt): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setDeleted($deletedAt === null ? null : ['deletedAt' => $deletedAt]);

		return $object;
	}//end object()

	/**
	 * Builds an audit row.
	 *
	 * @param string $uuid   The object uuid.
	 * @param string $action The action.
	 *
	 * @return AuditTrail The row.
	 */
	private function row(string $uuid, string $action): AuditTrail {
		$row = new AuditTrail();
		$row->setObjectUuid($uuid);
		$row->setAction($action);

		return $row;
	}//end row()

	/**
	 * Classifies one cascade-delete row against the root and the found objects.
	 *
	 * @param array<string, ObjectEntity> $found The stored objects by uuid.
	 *
	 * @return string The class of the item.
	 */
	private function classOf(array $found, string $action=CascadeRestoreService::ACTION_CASCADE_DELETE): string {
		$context = new CascadeRestoreContext(
			root: $this->object('root', '2026-12-29T10:00:00+00:00'),
			now: new DateTimeImmutable('2026-12-29T12:00:00+00:00'),
			found: $found
		);

		return (new CascadeRestoreClassifier($this->authorizer, $this->windows))
			->classify($this->row('dep', $action), $context)->class;
	}//end classOf()

	/**
	 * A row whose object is no longer stored reads as gone.
	 *
	 * @return void
	 */
	public function testAMissingObjectIsGone(): void {
		self::assertSame(CascadeRestoreService::CLASS_GONE, $this->classOf([]));
	}//end testAMissingObjectIsGone()

	/**
	 * A dependant deleted with the root is restored.
	 *
	 * @return void
	 */
	public function testADependantDeletedWithTheRootIsRestored(): void {
		$found = ['dep' => $this->object('dep', '2026-12-29T09:59:59+00:00')];

		self::assertSame(CascadeRestoreService::CLASS_RESTORE, $this->classOf($found));
	}//end testADependantDeletedWithTheRootIsRestored()

	/**
	 * A dependant that is live again, or was deleted by another act, is left alone as already.
	 *
	 * @return void
	 */
	public function testALiveOrLaterDeletedDependantIsAlready(): void {
		self::assertSame(CascadeRestoreService::CLASS_ALREADY, $this->classOf(['dep' => $this->object('dep', null)]));
		self::assertSame(
			CascadeRestoreService::CLASS_ALREADY,
			$this->classOf(['dep' => $this->object('dep', '2026-12-29T11:00:00+00:00')])
		);
	}//end testALiveOrLaterDeletedDependantIsAlready()

	/**
	 * A dependant the user may not update is forbidden and no longer visible.
	 *
	 * @return void
	 */
	public function testADependantTheUserMayNotUpdateIsForbidden(): void {
		$authorizer = $this->createMock(DeletedObjectAuthorizerInterface::class);
		$authorizer->method('userMayActOnDeletedObject')->willReturnCallback(
			static fn (ObjectEntity $object, string $action): bool => $action === 'read'
		);
		$this->authorizer = $authorizer;

		self::assertSame(
			CascadeRestoreService::CLASS_FORBIDDEN,
			$this->classOf(['dep' => $this->object('dep', '2026-12-29T10:00:00+00:00')])
		);
	}//end testADependantTheUserMayNotUpdateIsForbidden()

	/**
	 * Deleted-with holds from one second before the root to the cascade span after it, and when a time is missing.
	 *
	 * @return void
	 */
	public function testDeletedWithHonoursTheCascadeSpan(): void {
		$classifier = new CascadeRestoreClassifier($this->authorizer, $this->windows);
		$root       = $this->object('root', '2026-12-29T10:00:00+00:00');
		$span       = CascadeRestoreService::CASCADE_SPAN_SECONDS;

		self::assertTrue($classifier->deletedWith($this->object('d', '2026-12-29T09:59:59+00:00'), $root));
		self::assertTrue($classifier->deletedWith($this->object('d', '2026-12-29T10:00:00+00:00'), $root));
		self::assertTrue($classifier->deletedWith($this->object('d', '2026-12-29T10:00:01+00:00'), $root));
		self::assertFalse($classifier->deletedWith($this->object('d', '2026-12-29T10:00:02+00:00'), $root));
		self::assertTrue($classifier->deletedWith($this->object('d', '2026-12-29T09:55:00+00:00'), $root));
		self::assertFalse($classifier->deletedWith($this->object('d', '2026-12-29T09:54:59+00:00'), $root));
		self::assertSame(300, $span);
		self::assertTrue($classifier->deletedWith($this->object('d', null), $root));
	}//end testDeletedWithHonoursTheCascadeSpan()
}//end class
