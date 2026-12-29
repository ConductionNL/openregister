<?php

/**
 * The CascadeRestoreClassifier's own contract: one verdict per audit row, in the order the checks run.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Deletion
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Deletion;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreClassifier;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreContext;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreService;
use OCA\OpenRegister\Service\Deletion\DeletedObjectAuthorizerInterface;
use OCA\OpenRegister\Service\Deletion\DeletionRetention;
use OCA\OpenRegister\Service\Deletion\DeletionWindow;
use OCA\OpenRegister\Service\Deletion\DeletionWindowService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(CascadeRestoreClassifier::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\CascadeRestoreContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\CascadeRestoreItem::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\CascadeRestoreSubject::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\CascadeRelink::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\CascadeVerdict::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\CascadeSurvivorVerdicts::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\DeletionWindow::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\DeletionWindowQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\DeletionRetention::class)]
#[UsesClass(AuditTrail::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(Schema::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class CascadeRestoreClassifierTest extends TestCase {
	private const DELETED_AT = '2026-11-20T10:00:00+00:00';

	private DeletedObjectAuthorizerInterface&MockObject $authorizer;
	private DeletionWindowService&MockObject $windows;
	private bool $mayUpdate = true;
	private bool $windowExpired = false;
	private CascadeRestoreClassifier $classifier;

	protected function setUp(): void {
		parent::setUp();
		$this->authorizer = $this->createMock(DeletedObjectAuthorizerInterface::class);
		$this->windows    = $this->createMock(DeletionWindowService::class);
		$this->authorizer->method('userMayActOnDeletedObject')->willReturnCallback(
			fn (ObjectEntity $object, string $action): bool => ($action === 'update') ? $this->mayUpdate : true
		);
		$this->authorizer->method('resolveSchema')->willReturnCallback(static function (): Schema {
			$schema = new Schema();
			$schema->setSlug('people');

			return $schema;
		});
		$this->windows->method('windowOf')->willReturnCallback(
			fn (): DeletionWindow => new DeletionWindow(
				destroyableFrom: new DateTimeImmutable($this->windowExpired ? '2026-11-21T00:00:00+00:00' : '2027-01-01T00:00:00+00:00'),
				daysRemaining: 1,
				retention: new DeletionRetention(days: 30, source: DeletionWindow::SOURCE_DEFAULT),
				deletedAt: new DateTimeImmutable(self::DELETED_AT)
			)
		);
		$this->classifier = new CascadeRestoreClassifier(authorizer: $this->authorizer, windows: $this->windows);
	}//end setUp()

	private static function object(string $uuid, ?string $deletedAt=null): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setSchema('2');
		$object->setRegister('7');
		if ($deletedAt !== null) {
			$object->setDeleted(['deletedAt' => $deletedAt, 'deletedBy' => 'manager']);
		}

		return $object;
	}//end object()

	private static function row(string $uuid, string $action, array $changed=[]): AuditTrail {
		$row = new AuditTrail();
		$row->setObjectUuid($uuid);
		$row->setAction($action);
		$row->setChanged($changed);
		$row->setSchema(2);

		return $row;
	}//end row()

	private static function context(array $found): CascadeRestoreContext {
		return new CascadeRestoreContext(
			root: self::object('root-1', self::DELETED_AT),
			now: new DateTimeImmutable('2026-11-24T12:00:00+00:00'),
			found: $found
		);
	}//end context()

	private function classify(AuditTrail $row, array $found): array {
		$item = $this->classifier->classify(row: $row, context: self::context($found));

		return [$item->class, $item->reason];
	}//end classify()

	public function testAnObjectThatIsNoLongerStoredIsGone(): void {
		$this->assertSame(
			[CascadeRestoreService::CLASS_GONE, 'destroyed'],
			$this->classify(self::row('x', CascadeRestoreService::ACTION_CASCADE_DELETE), [])
		);
	}//end testAnObjectThatIsNoLongerStoredIsGone()

	public function testADependantDeletedWithTheRootAndInsideItsWindowIsRestored(): void {
		$row = self::row('dep', CascadeRestoreService::ACTION_CASCADE_DELETE);

		$this->assertSame(
			[CascadeRestoreService::CLASS_RESTORE, 'deleted with this object'],
			$this->classify($row, ['dep' => self::object('dep', self::DELETED_AT)])
		);
	}//end testADependantDeletedWithTheRootAndInsideItsWindowIsRestored()

	public function testADependantTheCallerMayNotUpdateIsForbidden(): void {
		$this->mayUpdate = false;

		$item = $this->classifier->classify(
			row: self::row('dep', CascadeRestoreService::ACTION_CASCADE_DELETE),
			context: self::context(['dep' => self::object('dep', self::DELETED_AT)])
		);

		$this->assertSame(CascadeRestoreService::CLASS_FORBIDDEN, $item->class);
		$this->assertFalse($item->subject->visible, 'A forbidden item hides itself from the caller.');
	}//end testADependantTheCallerMayNotUpdateIsForbidden()

	public function testTheSkipChecksRunInOrderAlreadyRestoredThenDeletedAgainThenWindowPassed(): void {
		$row = self::row('dep', CascadeRestoreService::ACTION_CASCADE_DELETE);
		$this->windowExpired = true;

		$this->assertSame(
			[CascadeRestoreService::CLASS_ALREADY, 'restored or recreated since'],
			$this->classify($row, ['dep' => self::object('dep')]),
			'Not soft-deleted any more wins over an expired window.'
		);
		$this->assertSame(
			[CascadeRestoreService::CLASS_ALREADY, 'deleted again later, by another act'],
			$this->classify($row, ['dep' => self::object('dep', '2026-11-22T10:00:00+00:00')]),
			'Deleted by another act wins over an expired window.'
		);
		$this->assertSame(
			[CascadeRestoreService::CLASS_GONE, 'its recovery window has passed'],
			$this->classify($row, ['dep' => self::object('dep', self::DELETED_AT)])
		);
	}//end testTheSkipChecksRunInOrderAlreadyRestoredThenDeletedAgainThenWindowPassed()

	public function testASurvivorWhoseReferenceTheEntryDoesNotRecordIsGone(): void {
		$row = self::row('keep', CascadeRestoreService::ACTION_SET_NULL, ['property' => 'lead']);

		$this->assertSame(CascadeRestoreService::CLASS_GONE, $this->classify($row, ['keep' => self::object('keep')])[0]);
	}//end testASurvivorWhoseReferenceTheEntryDoesNotRecordIsGone()

	public function testASurvivorDeletedSinceIsChanged(): void {
		$row = self::row('keep', CascadeRestoreService::ACTION_SET_NULL, ['property' => 'lead', 'previousValue' => 'root-1', 'newValue' => null]);

		$this->assertSame(
			CascadeRestoreService::CLASS_CHANGED,
			$this->classify($row, ['keep' => self::object('keep', self::DELETED_AT)])[0]
		);
	}//end testASurvivorDeletedSinceIsChanged()

	public function testDeletedWithAcceptsTheCascadeSpanAndRefusesALaterDeletion(): void {
		$root = self::object('root-1', self::DELETED_AT);

		$this->assertTrue($this->classifier->deletedWith(object: self::object('a', '2026-11-20T09:56:00+00:00'), root: $root));
		$this->assertTrue($this->classifier->deletedWith(object: self::object('a', '2026-11-20T10:00:01+00:00'), root: $root));
		$this->assertFalse($this->classifier->deletedWith(object: self::object('a', '2026-11-20T10:00:02+00:00'), root: $root));
		$this->assertFalse($this->classifier->deletedWith(object: self::object('a', '2026-11-20T09:54:59+00:00'), root: $root));
	}//end testDeletedWithAcceptsTheCascadeSpanAndRefusesALaterDeletion()

	public function testDeletedWithGivesTheBenefitOfTheDoubtWhenAMomentIsMissingOrUnreadable(): void {
		$root = self::object('root-1', self::DELETED_AT);

		$this->assertTrue($this->classifier->deletedWith(object: self::object('a'), root: $root));
		$this->assertTrue($this->classifier->deletedWith(object: self::object('b', 'not-a-date'), root: $root));
		$this->assertTrue($this->classifier->deletedWith(object: self::object('c', '2020-01-01T00:00:00+00:00'), root: self::object('root-2')));
	}//end testDeletedWithGivesTheBenefitOfTheDoubtWhenAMomentIsMissingOrUnreadable()
}//end class
