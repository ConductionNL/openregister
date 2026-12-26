<?php

/**
 * Unit tests for EmailLinkActions.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Controller\Support;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Exception;
use OCA\OpenRegister\Db\EmailLink;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Notifications\Controller\Support\EmailLinkActions;
use OCA\OpenRegister\Notifications\Controller\Support\EmailsControllerServices;
use OCA\OpenRegister\Notifications\Controller\Support\EmailsDomain;
use OCA\OpenRegister\Notifications\Controller\Support\EmailsObjectAccess;
use OCA\OpenRegister\Notifications\Controller\Support\EmailsPlatform;
use OCA\OpenRegister\Notifications\Service\EmailLinkRequest;
use OCA\OpenRegister\Notifications\Service\EmailService;
use OCA\OpenRegister\Service\EmailLinkService;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Listing, linking and unlinking an object's emails: the object must exist, a change needs the update right,
 * and a service failure maps onto the status its code names.
 */
#[CoversClass(EmailLinkActions::class)]
final class EmailLinkActionsTest extends TestCase {

	/**
	 * The request.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest&MockObject $request;

	/**
	 * The email service.
	 *
	 * @var EmailService&MockObject
	 */
	private EmailService&MockObject $emailService;

	/**
	 * The email link service.
	 *
	 * @var EmailLinkService&MockObject
	 */
	private EmailLinkService&MockObject $emailLinkService;

	/**
	 * The object service.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService&MockObject $objectService;

	/**
	 * Whether the update right is granted.
	 *
	 * @var boolean
	 */
	private bool $mayUpdate = true;

	/**
	 * The class under test.
	 *
	 * @var EmailLinkActions
	 */
	private EmailLinkActions $actions;

	/**
	 * Build the actions over mocks; the permission handler answers $mayUpdate.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->request          = $this->createMock(IRequest::class);
		$this->emailService     = $this->createMock(EmailService::class);
		$this->emailLinkService = $this->createMock(EmailLinkService::class);
		$this->objectService    = $this->createMock(ObjectService::class);
		$this->objectService->method('getCurrentSchemaEntity')->willReturn(new Schema());
		$permissions = $this->createMock(PermissionHandler::class);
		$permissions->method('hasPermission')->willReturnCallback(fn (): bool => $this->mayUpdate);
		$this->actions = new EmailLinkActions(
			request: $this->request,
			services: new EmailsControllerServices(
				domain: new EmailsDomain(emailService: $this->emailService, emailLinkService: $this->emailLinkService),
				objectAccess: new EmailsObjectAccess(objectService: $this->objectService, permissions: $permissions),
				platform: new EmailsPlatform(logger: $this->createMock(LoggerInterface::class))
			)
		);
	}//end setUp()

	/**
	 * The reference to object obj-1 in register 4, schema 7.
	 *
	 * @return ObjectRef
	 */
	private static function ref(): ObjectRef {
		return new ObjectRef(register: 4, schema: 7, id: 'obj-1');
	}//end ref()

	/**
	 * Let the object service find an object with the given uuid in register 4.
	 *
	 * @param string|null $uuid The object's uuid.
	 *
	 * @return ObjectEntity
	 */
	private function objectExists(?string $uuid='obj-1'): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setRegister('4');
		$this->objectService->expects($this->atLeastOnce())->method('setRegister')->with(4);
		$this->objectService->method('setSchema')->with(7);
		$this->objectService->method('setObject')->with('obj-1');
		$this->objectService->method('getObject')->willReturn($object);
		return $object;
	}//end objectExists()

	/**
	 * Listing without paging asks for every link.
	 *
	 * @return void
	 */
	public function testListAsksForEveryLinkWithoutPaging(): void {
		$this->objectExists();
		$this->request->method('getParams')->willReturn([]);
		$this->emailService->expects($this->once())->method('getEmailsForObject')
			->with('obj-1', new ListQuery(limit: ListQuery::UNBOUNDED, offset: null))
			->willReturn(['results' => [], 'total' => 0]);

		$response = $this->actions->list(ref: self::ref());

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['results' => [], 'total' => 0], $response->getData());
	}//end testListAsksForEveryLinkWithoutPaging()

	/**
	 * Limit and offset are read as integers.
	 *
	 * @return void
	 */
	public function testListPassesLimitAndOffset(): void {
		$this->objectExists();
		$this->request->method('getParams')->willReturn(['limit' => '7', 'offset' => '3']);
		$this->emailService->expects($this->once())->method('getEmailsForObject')
			->with('obj-1', new ListQuery(limit: 7, offset: 3))
			->willReturn(['results' => [['linkId' => 1]], 'total' => 11]);

		$this->assertSame(['results' => [['linkId' => 1]], 'total' => 11], $this->actions->list(ref: self::ref())->getData());
	}//end testListPassesLimitAndOffset()

	/**
	 * An object that is not there, or that the mapper cannot find, is a 404; any other failure a 500.
	 *
	 * @return void
	 */
	public function testListAnswersMissingObjectsAndFailures(): void {
		$this->objectService->method('getObject')->willReturnOnConsecutiveCalls(
			null,
			$this->throwException(new DoesNotExistException('gone')),
			$this->throwException(new Exception('db down'))
		);

		$this->assertSame(['error' => 'Object not found'], $this->actions->list(ref: self::ref())->getData());
		$this->assertSame(404, $this->actions->list(ref: self::ref())->getStatus());
		$failed = $this->actions->list(ref: self::ref());
		$this->assertSame(500, $failed->getStatus());
		$this->assertSame(['error' => 'db down'], $failed->getData());
	}//end testListAnswersMissingObjectsAndFailures()

	/**
	 * A link is checked against the account's owner and made with the object's uuid and register.
	 *
	 * @return void
	 */
	public function testLinkChecksTheAccountAndLinks(): void {
		$this->objectExists();
		$this->request->method('getParams')->willReturn(['mailAccountId' => '3', 'mailMessageId' => '42']);
		$this->emailLinkService->expects($this->once())->method('assertAccountOwnership')->with(3);
		$link = new EmailLink();
		$this->emailService->expects($this->once())->method('linkEmail')->willReturnCallback(
			function (EmailLinkRequest $request) use ($link): EmailLink {
				$this->assertSame('obj-1', $request->objectUuid);
				$this->assertSame(4, $request->registerId);
				$this->assertSame(3, $request->mailAccountId);
				$this->assertSame(42, $request->mailMessageId);
				return $link;
			}
		);

		$response = $this->actions->link(ref: self::ref());

		$this->assertSame(201, $response->getStatus());
		$this->assertSame($link, $response->getData());
	}//end testLinkChecksTheAccountAndLinks()

	/**
	 * Without an account or a message id nothing is linked.
	 *
	 * @return void
	 */
	public function testLinkNeedsAccountAndMessage(): void {
		$this->objectExists();
		$this->request->method('getParams')->willReturn(['mailAccountId' => '3']);
		$this->emailService->expects($this->never())->method('linkEmail');

		$response = $this->actions->link(ref: self::ref());

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => 'mailAccountId and mailMessageId are required'], $response->getData());
	}//end testLinkNeedsAccountAndMessage()

	/**
	 * Without the update right nothing is linked or unlinked.
	 *
	 * @return void
	 */
	public function testChangesNeedTheUpdateRight(): void {
		$this->objectExists();
		$this->mayUpdate = false;
		$this->request->method('getParams')->willReturn(['mailAccountId' => '3', 'mailMessageId' => '42']);
		$this->emailService->expects($this->never())->method('linkEmail');
		$this->emailLinkService->expects($this->never())->method('unlinkEmail');

		$refused = ['error' => 'You may not change this object, so you cannot change its emails.'];
		$this->assertSame($refused, $this->actions->link(ref: self::ref())->getData());
		$this->assertSame(403, $this->actions->unlink(ref: self::ref(), emailId: '9')->getStatus());
	}//end testChangesNeedTheUpdateRight()

	/**
	 * Without a schema to ask about, the update right is refused.
	 *
	 * @return void
	 */
	public function testNoSchemaMeansNoUpdateRight(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('getObject')->willReturn(new ObjectEntity());
		$objectService->method('getCurrentSchemaEntity')->willReturn(null);
		$actions = new EmailLinkActions(
			request: $this->request,
			services: new EmailsControllerServices(
				domain: new EmailsDomain(emailService: $this->emailService, emailLinkService: $this->emailLinkService),
				objectAccess: new EmailsObjectAccess(objectService: $objectService, permissions: $this->createMock(PermissionHandler::class)),
				platform: new EmailsPlatform(logger: $this->createMock(LoggerInterface::class))
			)
		);

		$this->assertSame(403, $actions->unlink(ref: self::ref(), emailId: '9')->getStatus());
	}//end testNoSchemaMeansNoUpdateRight()

	/**
	 * Exception codes from the link services and the status they become.
	 *
	 * @return array<string, array{int, int}>
	 */
	public static function linkFailures(): array {
		return [
			'duplicate'      => [409, 409],
			'not your account' => [403, 403],
			'no message'     => [404, 404],
			'anything else'  => [500, 400],
			'no code'        => [0, 400],
		];
	}//end linkFailures()

	/**
	 * A failing link answers the status its exception code names, with its message.
	 *
	 * @param int $code   The exception code.
	 * @param int $status The status expected.
	 *
	 * @return void
	 */
	#[DataProvider('linkFailures')]
	public function testALinkFailureMapsItsCode(int $code, int $status): void {
		$this->objectExists();
		$this->request->method('getParams')->willReturn(['mailAccountId' => '3', 'mailMessageId' => '42']);
		$this->emailLinkService->method('assertAccountOwnership')->willThrowException(new Exception('refused', $code));

		$response = $this->actions->link(ref: self::ref());

		$this->assertSame($status, $response->getStatus());
		$this->assertSame(['error' => 'refused'], $response->getData());
	}//end testALinkFailureMapsItsCode()

	/**
	 * Linking on an object the mapper cannot find is a 404.
	 *
	 * @return void
	 */
	public function testLinkOnAMissingObjectIsA404(): void {
		$this->objectService->method('getObject')->willThrowException(new DoesNotExistException('gone'));

		$this->assertSame(404, $this->actions->link(ref: self::ref())->getStatus());
	}//end testLinkOnAMissingObjectIsA404()

	/**
	 * Unlinking removes the link by its numeric id on the object's uuid.
	 *
	 * @return void
	 */
	public function testUnlinkRemovesTheLink(): void {
		$this->objectExists();
		$this->emailLinkService->expects($this->once())->method('unlinkEmail')->with('obj-1', 9);

		$response = $this->actions->unlink(ref: self::ref(), emailId: '9');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['success' => true], $response->getData());
	}//end testUnlinkRemovesTheLink()

	/**
	 * An object without a uuid has no links to remove.
	 *
	 * @return void
	 */
	public function testUnlinkOnAnObjectWithoutUuidIsA404(): void {
		$this->objectExists(uuid: '');
		$this->emailLinkService->expects($this->never())->method('unlinkEmail');

		$response = $this->actions->unlink(ref: self::ref(), emailId: '9');

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'Email link not found'], $response->getData());
	}//end testUnlinkOnAnObjectWithoutUuidIsA404()

	/**
	 * A failing unlink is a 404 for a missing link or object, else a 400.
	 *
	 * @return void
	 */
	public function testUnlinkFailures(): void {
		$this->objectExists();
		$this->emailLinkService->method('unlinkEmail')->willReturnOnConsecutiveCalls(
			$this->throwException(new Exception('no such link', 404)),
			$this->throwException(new Exception('locked', 423)),
			$this->throwException(new DoesNotExistException('gone'))
		);

		$missing = $this->actions->unlink(ref: self::ref(), emailId: '9');
		$this->assertSame(404, $missing->getStatus());
		$this->assertSame(['error' => 'no such link'], $missing->getData());
		$locked = $this->actions->unlink(ref: self::ref(), emailId: '9');
		$this->assertSame(400, $locked->getStatus());
		$this->assertSame(['error' => 'locked'], $locked->getData());
		$this->assertSame(['error' => 'Object not found'], $this->actions->unlink(ref: self::ref(), emailId: '9')->getData());
	}//end testUnlinkFailures()
}//end class
