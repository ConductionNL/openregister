<?php

/**
 * Unit tests for CascadeRestoreClassifier: each audit row judged against the object as it is now.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Deletion
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Deletion;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable Squiz.Commenting.VariableComment.Missing -- fixtures named by their type.

use DateTimeImmutable;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\ObjectEntity;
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

#[CoversClass(\OCA\OpenRegister\Service\Deletion\CascadeRestoreClassifier::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Deletion\CascadeDependantTiming::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\CascadeRestoreContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\DeletionRetention::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\DeletionWindow::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Deletion\CascadeItemFactory::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Deletion\CascadeRelink::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Deletion\CascadeRestoreItem::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Deletion\CascadeRestoreSubject::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Deletion\CascadeSurvivorVerdicts::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Deletion\CascadeVerdict::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Deletion\DeletionWindowQuery::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\CascadeRestoreContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\DeletionRetention::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\DeletionWindow::class)]
final class CascadeRestoreClassifierTest extends TestCase {
	private const ROOT_DELETED = '2026-11-20T10:00:00+00:00';

	private DeletedObjectAuthorizerInterface&MockObject $authorizer;
	private DeletionWindowService&MockObject $windows;
	private CascadeRestoreClassifier $classifier;
	private bool $mayUpdate = true;

	protected function setUp(): void {
		parent::setUp();
		$this->authorizer = $this->createMock(DeletedObjectAuthorizerInterface::class);
		$this->authorizer->method('userMayActOnDeletedObject')->willReturnCallback(
			fn (ObjectEntity $object, string $action): bool => $action === 'read' || $this->mayUpdate
		);
		$this->authorizer->method('resolveSchema')->willReturn(null);
		$this->windows = $this->createMock(DeletionWindowService::class);
		$this->windows->method('windowOf')->willReturnCallback(
			static fn ($query): DeletionWindow => new DeletionWindow(
				destroyableFrom: new DateTimeImmutable('2026-12-20T10:00:00+00:00'),
				daysRemaining: 1,
				retention: new DeletionRetention(days: 30, source: DeletionWindow::SOURCE_DEFAULT),
				deletedAt: new DateTimeImmutable(self::ROOT_DELETED)
			)
		);
		$this->classifier = new CascadeRestoreClassifier(authorizer: $this->authorizer, windows: $this->windows);
	}//end setUp()

	private static function entity(string $uuid, ?string $deletedAt=null, array $data=[]): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setSchema('2');
		$object->setRegister('7');
		$object->setObject($data);
		if ($deletedAt !== null) {
			$object->setDeleted(['deletedAt' => $deletedAt]);
		}

		return $object;
	}//end entity()

	private static function row(string $uuid, string $action, array $changed=[]): AuditTrail {
		$row = new AuditTrail();
		$row->setObjectUuid($uuid);
		$row->setAction($action);
		$row->setChanged($changed);
		$row->setSchema(2);

		return $row;
	}//end row()

	private static function context(array $found, string $now='2026-11-21T10:00:00+00:00'): CascadeRestoreContext {
		return new CascadeRestoreContext(
			root: self::entity('root', self::ROOT_DELETED),
			now: new DateTimeImmutable($now),
			found: $found
		);
	}//end context()

	public function testARowWhoseObjectIsNotFoundIsGoneAndNamedBySchemaId(): void {
		$item = $this->classifier->classify(row: self::row('x', CascadeRestoreService::ACTION_CASCADE_DELETE), context: self::context([]));

		self::assertSame(CascadeRestoreService::CLASS_GONE, $item->class);
		self::assertSame('destroyed', $item->reason);
		self::assertSame('2', $item->subject->schema);
	}//end testARowWhoseObjectIsNotFoundIsGoneAndNamedBySchemaId()

	public function testADependantDeletedInTheSameActAndInItsWindowIsRestored(): void {
		$dep  = self::entity('dep', '2026-11-20T09:59:30+00:00');
		$item = $this->classifier->classify(row: self::row('dep', CascadeRestoreService::ACTION_CASCADE_DELETE), context: self::context(['dep' => $dep]));

		self::assertSame(CascadeRestoreService::CLASS_RESTORE, $item->class);
	}//end testADependantDeletedInTheSameActAndInItsWindowIsRestored()

	public function testADependantTheCallerMayNotUpdateIsForbidden(): void {
		$this->mayUpdate = false;
		$dep  = self::entity('dep', '2026-11-20T09:59:30+00:00');
		$item = $this->classifier->classify(row: self::row('dep', CascadeRestoreService::ACTION_CASCADE_DELETE), context: self::context(['dep' => $dep]));

		self::assertSame(CascadeRestoreService::CLASS_FORBIDDEN, $item->class);
	}//end testADependantTheCallerMayNotUpdateIsForbidden()

	public function testADependantNoLongerDeletedIsAlready(): void {
		$item = $this->classifier->classify(
			row: self::row('dep', CascadeRestoreService::ACTION_CASCADE_DELETE),
			context: self::context(['dep' => self::entity('dep')])
		);

		self::assertSame(CascadeRestoreService::CLASS_ALREADY, $item->class);
		self::assertSame('restored or recreated since', $item->reason);
	}//end testADependantNoLongerDeletedIsAlready()

	public function testADependantDeletedLaterByAnotherActIsAlready(): void {
		$dep  = self::entity('dep', '2026-11-20T12:00:00+00:00');
		$item = $this->classifier->classify(row: self::row('dep', CascadeRestoreService::ACTION_CASCADE_DELETE), context: self::context(['dep' => $dep]));

		self::assertSame(CascadeRestoreService::CLASS_ALREADY, $item->class);
		self::assertSame('deleted again later, by another act', $item->reason);
	}//end testADependantDeletedLaterByAnotherActIsAlready()

	public function testADependantPastItsWindowIsGone(): void {
		$dep  = self::entity('dep', '2026-11-20T09:59:30+00:00');
		$item = $this->classifier->classify(
			row: self::row('dep', CascadeRestoreService::ACTION_CASCADE_DELETE),
			context: self::context(['dep' => $dep], '2027-02-01T00:00:00+00:00')
		);

		self::assertSame(CascadeRestoreService::CLASS_GONE, $item->class);
		self::assertSame('its recovery window has passed', $item->reason);
	}//end testADependantPastItsWindowIsGone()

	public function testASurvivorWhoseReferenceIsStillNullIsRelinkedToTheRoot(): void {
		$survivor = self::entity('sur', null, ['lead' => null]);
		$item     = $this->classifier->classify(
			row: self::row('sur', CascadeRestoreService::ACTION_SET_NULL, ['property' => 'lead', 'previousValue' => 'root']),
			context: self::context(['sur' => $survivor])
		);

		self::assertSame(CascadeRestoreService::CLASS_RELINK, $item->class);
		self::assertSame('lead', $item->relink->property);
	}//end testASurvivorWhoseReferenceIsStillNullIsRelinkedToTheRoot()

	public function testASurvivorWhoseReferenceChangedIsNotMadeWritable(): void {
		$this->mayUpdate = false;
		$survivor = self::entity('sur', null, ['lead' => 'someone-else']);
		$item     = $this->classifier->classify(
			row: self::row('sur', CascadeRestoreService::ACTION_SET_NULL, ['property' => 'lead', 'previousValue' => 'root']),
			context: self::context(['sur' => $survivor])
		);

		self::assertSame(CascadeRestoreService::CLASS_CHANGED, $item->class);
	}//end testASurvivorWhoseReferenceChangedIsNotMadeWritable()
}//end class
