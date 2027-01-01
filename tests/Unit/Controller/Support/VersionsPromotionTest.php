<?php

/**
 * Unit test for VersionsPromotion.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\DraftTarget;
use OCA\OpenRegister\Controller\Support\VersionsControllerServices;
use OCA\OpenRegister\Controller\Support\VersionsObjectLookup;
use OCA\OpenRegister\Controller\Support\VersionsPromotion;
use OCA\OpenRegister\Controller\Support\VersionsTarget;
use OCA\OpenRegister\Db\DraftVersion;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\DraftConflictException;
use OCA\OpenRegister\Exception\HookStoppedException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Object\DraftAccess;
use OCA\OpenRegister\Service\Object\DraftPromoter;
use OCA\OpenRegister\Service\Object\DraftService;
use OCA\OpenRegister\Service\Sharing\AccessLinkServiceInterface;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Promotes a draft onto its published object and answers every way that can end.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\VersionsPromotion::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\DraftTarget::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\VersionsControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\VersionsObjectLookup::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\VersionsTarget::class)]
#[UsesClass(\OCA\OpenRegister\Db\DraftVersion::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Exception\DraftConflictException::class)]
#[UsesClass(\OCA\OpenRegister\Exception\HookStoppedException::class)]
#[UsesClass(\OCA\OpenRegister\Exception\NotAuthorizedException::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ValidationException::class)]
class VersionsPromotionTest extends TestCase {
	/**
	 * @var DraftPromoter&MockObject The promoter double.
	 */
	private DraftPromoter&MockObject $promoter;

	/**
	 * @var ObjectOperationsInterface&MockObject The objects double.
	 */
	private ObjectOperationsInterface&MockObject $objects;

	protected function setUp(): void {
		$this->promoter = $this->createMock(DraftPromoter::class);
		$this->objects  = $this->createMock(ObjectOperationsInterface::class);
	}

	private function promotion(): VersionsPromotion {
		return new VersionsPromotion(
			new VersionsControllerServices($this->createMock(DraftService::class), $this->promoter, $this->createMock(AccessLinkServiceInterface::class)),
			new VersionsObjectLookup(
				$this->createMock(RegisterMapperInterface::class),
				$this->createMock(SchemaMapperInterface::class),
				$this->objects,
				$this->createMock(IUserSession::class)
			)
		);
	}

	private function found(): DraftTarget {
		return new DraftTarget(new DraftVersion(), new VersionsTarget(new ObjectEntity(), new Schema(), 'alice'));
	}

	public function testAPromotedDraftAnswersWithTheSavedObject(): void {
		$found = $this->found();
		$saved = $this->createMock(ObjectEntity::class);
		$saved->method('jsonSerialize')->willReturn(['id' => 'obj-1', 'title' => 'Promoted']);
		$this->promoter->expects($this->once())->method('promote')->with(
			$found->draft,
			$this->callback(
				static fn (DraftAccess $access): bool => $access->object === $found->target->object
					&& $access->schema === $found->target->schema
					&& $access->caller === 'alice'
			),
			true
		)->willReturn($saved);

		$answer = $this->promotion()->promote($found, true);

		$this->assertSame(200, $answer->getStatus());
		$this->assertSame(['id' => 'obj-1', 'title' => 'Promoted'], $answer->getData());
	}

	public function testACallerWhoMayNotPromoteIsForbidden(): void {
		$this->promoter->method('promote')->willThrowException(new NotAuthorizedException('Not yours'));

		$answer = $this->promotion()->promote($this->found(), false);

		$this->assertSame(403, $answer->getStatus());
		$this->assertSame(['error' => 'Not yours'], $answer->getData());
	}

	public function testAConflictNamesTheConflictingFields(): void {
		$conflicts = [['field' => 'title', 'draft' => 'a', 'published' => 'b']];
		$this->promoter->method('promote')->willThrowException(new DraftConflictException($conflicts));

		$answer = $this->promotion()->promote($this->found(), false);

		$this->assertSame(409, $answer->getStatus());
		$this->assertSame($conflicts, $answer->getData()['conflicts']);
		$this->assertStringContainsString('title', $answer->getData()['error']);
	}

	public function testAValidationFailureIsAnsweredByTheObjectsValidationAnswer(): void {
		$exception = new ValidationException('title is required');
		$this->promoter->method('promote')->willThrowException($exception);
		$expected = new JSONResponse(['message' => 'title is required'], 400);
		$this->objects->expects($this->once())->method('handleValidationException')->with($exception)->willReturn($expected);

		$this->assertSame($expected, $this->promotion()->promote($this->found(), false));
	}

	public function testAHookThatHoldsTheChangeAnswersAcceptedWithThePendingChange(): void {
		$this->promoter->method('promote')->willThrowException(
			new HookStoppedException('Waiting for approval', ['code' => 'change-pending', 'pendingChange' => 'pc-7'])
		);

		$answer = $this->promotion()->promote($this->found(), false);

		$this->assertSame(202, $answer->getStatus());
		$this->assertSame(['message' => 'Waiting for approval', 'pendingChange' => 'pc-7'], $answer->getData());
	}

	public function testAHookThatStopsTheChangeIsUnprocessableWithItsErrors(): void {
		$this->promoter->method('promote')->willThrowException(new HookStoppedException('Blocked', ['field' => 'title']));

		$answer = $this->promotion()->promote($this->found(), false);

		$this->assertSame(422, $answer->getStatus());
		$this->assertSame(['error' => 'Blocked', 'errors' => ['field' => 'title']], $answer->getData());
	}
}
