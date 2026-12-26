<?php

/**
 * Tests for VersionsPromotion, which promotes a draft and turns each refusal into its HTTP answer.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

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
use OCA\OpenRegister\Kernel\Contracts\Core\HeldChangeCodes;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Object\DraftPromoter;
use OCA\OpenRegister\Service\Object\DraftService;
use OCA\OpenRegister\Service\Sharing\AccessLinkServiceInterface;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * A promoted draft answers 200 with the object; each refusal maps to its own status.
 */
final class VersionsPromotionTest extends TestCase {

	/**
	 * The promoter.
	 *
	 * @var DraftPromoter&MockObject
	 */
	private DraftPromoter&MockObject $promoter;

	/**
	 * The object operations, for validation answers.
	 *
	 * @var ObjectOperationsInterface&MockObject
	 */
	private ObjectOperationsInterface&MockObject $objects;

	/**
	 * The draft being promoted.
	 *
	 * @var DraftTarget
	 */
	private DraftTarget $found;

	/**
	 * The promotion under test.
	 *
	 * @var VersionsPromotion
	 */
	private VersionsPromotion $promotion;

	/**
	 * A promotion over a mocked promoter and object operations.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->promoter = $this->createMock(originalClassName: DraftPromoter::class);
		$this->objects  = $this->createMock(originalClassName: ObjectOperationsInterface::class);

		$services = new VersionsControllerServices(
			drafts: $this->createMock(originalClassName: DraftService::class),
			promoter: $this->promoter,
			links: $this->createMock(originalClassName: AccessLinkServiceInterface::class)
		);
		$lookup   = new VersionsObjectLookup(
			registers: $this->createMock(originalClassName: RegisterMapperInterface::class),
			schemas: $this->createMock(originalClassName: SchemaMapperInterface::class),
			objects: $this->objects,
			userSession: $this->createMock(originalClassName: IUserSession::class)
		);

		$this->found     = new DraftTarget(
			draft: new DraftVersion(),
			target: new VersionsTarget(object: new ObjectEntity(), schema: new Schema(), caller: 'alice')
		);
		$this->promotion = new VersionsPromotion(services: $services, lookup: $lookup);
	}//end setUp()

	/**
	 * Promotes with the promoter throwing the given exception and returns the answer.
	 *
	 * @param Throwable $exception The refusal.
	 *
	 * @return JSONResponse The answer.
	 */
	private function refusedWith(Throwable $exception): JSONResponse {
		$this->promoter->method('promote')->willThrowException(exception: $exception);

		return $this->promotion->promote(found: $this->found, force: false);
	}//end refusedWith()

	/**
	 * A promoted draft answers 200 with the saved object, and the caller and force flag reach the promoter.
	 *
	 * @return void
	 */
	public function testPromotedDraftAnswersWithTheObject(): void {
		$saved = $this->createMock(originalClassName: ObjectEntity::class);
		$saved->method('jsonSerialize')->willReturn(value: ['id' => 'obj-1']);
		$this->promoter->expects($this->once())->method('promote')->willReturnCallback(
			function (DraftVersion $draft, $access, bool $force) use ($saved): ObjectEntity {
				self::assertSame(expected: 'alice', actual: $access->caller);
				self::assertTrue(condition: $force);
				return $saved;
			}
		);

		$response = $this->promotion->promote(found: $this->found, force: true);

		self::assertSame(expected: 200, actual: $response->getStatus());
		self::assertSame(expected: ['id' => 'obj-1'], actual: $response->getData());
	}//end testPromotedDraftAnswersWithTheObject()

	/**
	 * A caller who may not promote gets 403.
	 *
	 * @return void
	 */
	public function testNotAuthorizedIsForbidden(): void {
		$response = $this->refusedWith(exception: new NotAuthorizedException(message: 'no'));

		self::assertSame(expected: 403, actual: $response->getStatus());
		self::assertSame(expected: ['error' => 'no'], actual: $response->getData());
	}//end testNotAuthorizedIsForbidden()

	/**
	 * A draft that conflicts with the published object gets 409 with the conflicting fields.
	 *
	 * @return void
	 */
	public function testConflictListsTheFields(): void {
		$conflicts = [['field' => 'title']];
		$response  = $this->refusedWith(exception: new DraftConflictException(conflicts: $conflicts));

		self::assertSame(expected: 409, actual: $response->getStatus());
		self::assertSame(expected: $conflicts, actual: $response->getData()['conflicts']);
	}//end testConflictListsTheFields()

	/**
	 * A validation failure is answered by the object operations' own validation response.
	 *
	 * @return void
	 */
	public function testValidationFailureUsesTheObjectAnswer(): void {
		$answer = new JSONResponse(['message' => 'invalid'], 400);
		$this->objects->expects($this->once())->method('handleValidationException')->willReturn(value: $answer);

		self::assertSame(expected: $answer, actual: $this->refusedWith(exception: new ValidationException(message: 'invalid')));
	}//end testValidationFailureUsesTheObjectAnswer()

	/**
	 * A hook that holds the change for approval answers 202 with the pending change id.
	 *
	 * @return void
	 */
	public function testHeldChangeIsAccepted(): void {
		$response = $this->refusedWith(
			exception: new HookStoppedException(message: 'held', errors: ['code' => HeldChangeCodes::PENDING, 'pendingChange' => 'pc-1'])
		);

		self::assertSame(expected: 202, actual: $response->getStatus());
		self::assertSame(expected: ['message' => 'held', 'pendingChange' => 'pc-1'], actual: $response->getData());
	}//end testHeldChangeIsAccepted()

	/**
	 * A hook that stops the change answers 422 with its errors.
	 *
	 * @return void
	 */
	public function testStoppedChangeIsUnprocessable(): void {
		$response = $this->refusedWith(exception: new HookStoppedException(message: 'stopped', errors: ['title' => 'required']));

		self::assertSame(expected: 422, actual: $response->getStatus());
		self::assertSame(expected: ['error' => 'stopped', 'errors' => ['title' => 'required']], actual: $response->getData());
	}//end testStoppedChangeIsUnprocessable()
}//end class
