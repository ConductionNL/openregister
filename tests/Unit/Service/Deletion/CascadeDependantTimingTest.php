<?php

/**
 * Unit tests for CascadeDependantTiming: when a dependant was deleted, and whether its window has closed.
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
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Deletion\CascadeDependantTiming;
use OCA\OpenRegister\Service\Deletion\DeletedObjectAuthorizerInterface;
use OCA\OpenRegister\Service\Deletion\DeletionRetention;
use OCA\OpenRegister\Service\Deletion\DeletionWindow;
use OCA\OpenRegister\Service\Deletion\DeletionWindowQuery;
use OCA\OpenRegister\Service\Deletion\DeletionWindowService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Deletion\CascadeDependantTiming::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\DeletionWindow::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\DeletionWindowQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\DeletionRetention::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
final class CascadeDependantTimingTest extends TestCase {
	private const ROOT_DELETED = '2026-11-20T10:00:00+00:00';

	private DeletedObjectAuthorizerInterface&MockObject $authorizer;
	private DeletionWindowService&MockObject $windows;
	private CascadeDependantTiming $timing;

	protected function setUp(): void {
		parent::setUp();
		$this->authorizer = $this->createMock(DeletedObjectAuthorizerInterface::class);
		$this->authorizer->method('resolveSchema')->willReturn(null);
		$this->windows = $this->createMock(DeletionWindowService::class);
		$this->timing  = new CascadeDependantTiming(authorizer: $this->authorizer, windows: $this->windows);
	}//end setUp()

	private static function entity(string $uuid, ?string $deletedAt=null): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		if ($deletedAt !== null) {
			$object->setDeleted(['deletedAt' => $deletedAt]);
		}

		return $object;
	}//end entity()

	private static function window(string $destroyableFrom): DeletionWindow {
		return new DeletionWindow(
			destroyableFrom: new DateTimeImmutable($destroyableFrom),
			daysRemaining: 1,
			retention: new DeletionRetention(days: 30, source: DeletionWindow::SOURCE_DEFAULT),
			deletedAt: new DateTimeImmutable(self::ROOT_DELETED)
		);
	}//end window()

	public function testDeletedWithAcceptsTheCascadeSpanAndOneSecondOfClockSlack(): void {
		$root = self::entity('root', self::ROOT_DELETED);

		self::assertTrue($this->timing->deletedWith(object: self::entity('a', '2026-11-20T09:55:00+00:00'), root: $root));
		self::assertTrue($this->timing->deletedWith(object: self::entity('a', '2026-11-20T10:00:01+00:00'), root: $root));
		self::assertFalse($this->timing->deletedWith(object: self::entity('a', '2026-11-20T10:00:02+00:00'), root: $root));
		self::assertFalse($this->timing->deletedWith(object: self::entity('a', '2026-11-20T09:54:59+00:00'), root: $root));
	}//end testDeletedWithAcceptsTheCascadeSpanAndOneSecondOfClockSlack()

	public function testDeletedWithCountsADependantWhenEitherMomentIsMissingOrUnreadable(): void {
		$root = self::entity('root', self::ROOT_DELETED);

		self::assertTrue($this->timing->deletedWith(object: self::entity('a', 'not a date'), root: $root));
		self::assertTrue($this->timing->deletedWith(object: self::entity('a', ''), root: $root));
		self::assertTrue($this->timing->deletedWith(object: self::entity('a'), root: $root));
		self::assertTrue($this->timing->deletedWith(object: self::entity('a', '2026-01-01T00:00:00+00:00'), root: self::entity('root')));
	}//end testDeletedWithCountsADependantWhenEitherMomentIsMissingOrUnreadable()

	public function testWindowPassedOnceTheDestroyableMomentIsReached(): void {
		$this->windows->method('windowOf')->willReturn(self::window('2026-12-20T10:00:00+00:00'));
		$object = self::entity('a', self::ROOT_DELETED);

		self::assertFalse($this->timing->windowPassed(object: $object, now: new DateTimeImmutable('2026-12-20T09:59:59+00:00')));
		self::assertTrue($this->timing->windowPassed(object: $object, now: new DateTimeImmutable('2026-12-20T10:00:00+00:00')));
		self::assertTrue($this->timing->windowPassed(object: $object, now: new DateTimeImmutable('2027-01-01T00:00:00+00:00')));
	}//end testWindowPassedOnceTheDestroyableMomentIsReached()

	public function testWindowPassedAsksForTheDependantsOwnWindowAtTheMomentOfJudgement(): void {
		$object = self::entity('a', self::ROOT_DELETED);
		$now    = new DateTimeImmutable('2026-12-01T00:00:00+00:00');
		$this->windows->expects($this->once())->method('windowOf')->with(
			$this->callback(static fn (DeletionWindowQuery $query): bool => $query->object === $object && $query->now === $now)
		)->willReturn(null);

		self::assertFalse($this->timing->windowPassed(object: $object, now: $now));
	}//end testWindowPassedAsksForTheDependantsOwnWindowAtTheMomentOfJudgement()
}//end class
