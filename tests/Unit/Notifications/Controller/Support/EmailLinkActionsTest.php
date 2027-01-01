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
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Listing, linking and unlinking an object's emails: the object must exist, a change needs the update right,
 * and each failure maps to its status.
 */
#[CoversClass(EmailLinkActions::class)]
#[UsesClass(EmailLinkRequest::class)]
#[UsesClass(EmailsControllerServices::class)]
#[UsesClass(EmailsDomain::class)]
#[UsesClass(EmailsObjectAccess::class)]
#[UsesClass(EmailsPlatform::class)]
#[UsesClass(ListQuery::class)]
#[UsesClass(ObjectRef::class)]
#[UsesClass(PermissionAsk::class)]
#[UsesClass(\OCA\OpenRegister\Db\EmailLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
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
	private EmailService&MockObject $emails;

	/**
	 * The email link service.
	 *
	 * @var EmailLinkService&MockObject
	 */
	private EmailLinkService&MockObject $links;

	/**
	 * The object service.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService&MockObject $objects;

	/**
	 * The permission handler.
	 *
	 * @var PermissionHandler&MockObject
	 */
	private PermissionHandler&MockObject $permissions;

	/**
	 * The class under test.
	 *
	 * @var EmailLinkActions
	 */
	private EmailLinkActions $actions;

	/**
	 * The route every test uses.
	 *
	 * @var ObjectRef
	 */
	private ObjectRef $ref;

	/**
	 * Build the actions over mocked services.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->request = $this->createMock(IRequest::class);
		$this->emails = $this->createMock(EmailService::class);
		$this->links = $this->createMock(EmailLinkService::class);
		$this->objects = $this->createMock(ObjectService::class);
		$this->permissions = $this->createMock(PermissionHandler::class);
		$this->ref = new ObjectRef('reg', 'sch', 'abc-123');
		$this->actions = new EmailLinkActions(
			$this->request,
			new EmailsControllerServices(
				new EmailsDomain($this->emails, $this->links),
				new EmailsObjectAccess($this->objects, $this->permissions),
				new EmailsPlatform($this->createMock(LoggerInterface::class))
			)
		);
	}

	/**
	 * The object the route finds: `abc-123` in register 7, owned by `owen`, with a schema in scope.
	 *
	 * @param string $uuid The object's uuid.
	 *
	 * @return ObjectEntity
	 */
	private function found(string $uuid = 'abc-123'): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setRegister('7');
		$object->setOwner('owen');
		$this->objects->expects($this->atLeastOnce())->method('setRegister')->with('reg');
		$this->objects->expects($this->atLeastOnce())->method('setSchema')->with('sch');
		$this->objects->expects($this->atLeastOnce())->method('setObject')->with('abc-123');
		$this->objects->method('getObject')->willReturn($object);
		$this->objects->method('getCurrentSchemaEntity')->willReturn(new Schema());

		return $object;
	}

	/**
	 * The update right is granted or not, for the found object and its owner.
	 *
	 * @param bool $may Whether the update is allowed.
	 *
	 * @return void
	 */
	private function mayUpdate(bool $may): void {
		$this->permissions->method('hasPermission')->willReturnCallback(
			static fn (PermissionAsk $ask): bool => $ask->action === 'update' && $ask->objectOwner === 'owen' && $ask->object !== null && $may
		);
	}

	/**
	 * The list passes limit and offset as integers and answers the service's page.
	 *
	 * @return void
	 */
	public function testListPassesThePage(): void {
		$this->found();
		$this->request->method('getParams')->willReturn(['limit' => '10', 'offset' => '20']);
		$this->emails->expects($this->once())->method('getEmailsForObject')
			->with('abc-123', new ListQuery(limit: 10, offset: 20))
			->willReturn(['results' => [], 'total' => 0]);

		$response = $this->actions->list($this->ref);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['results' => [], 'total' => 0], $response->getData());
	}

	/**
	 * Without limit and offset the list is unbounded from the start.
	 *
	 * @return void
	 */
	public function testListDefaultsToUnbounded(): void {
		$this->found();
		$this->request->method('getParams')->willReturn([]);
		$this->emails->expects($this->once())->method('getEmailsForObject')
			->with('abc-123', new ListQuery(limit: ListQuery::UNBOUNDED, offset: null))
			->willReturn([]);

		$this->actions->list($this->ref);
	}

	/**
	 * Ways the object can be missing: null, or a DoesNotExistException.
	 *
	 * @return void
	 */
	public function testListOfMissingObjectIsNotFound(): void {
		$this->objects->method('getObject')->willReturn(null);
		$response = $this->actions->list($this->ref);
		$this->assertSame([404, ['error' => 'Object not found']], [$response->getStatus(), $response->getData()]);
	}

	/**
	 * A lookup that throws DoesNotExistException is a 404 too, and another failure a 500 with its message.
	 *
	 * @return void
	 */
	public function testListMapsLookupFailures(): void {
		$this->objects->method('getObject')->willReturnOnConsecutiveCalls(
			$this->throwException(new DoesNotExistException('gone')),
			$this->throwException(new Exception('database down'))
		);

		$first = $this->actions->list($this->ref);
		$second = $this->actions->list($this->ref);

		$this->assertSame([404, ['error' => 'Object not found']], [$first->getStatus(), $first->getData()]);
		$this->assertSame([500, ['error' => 'database down']], [$second->getStatus(), $second->getData()]);
	}

	/**
	 * A link is checked for account ownership and created from the request: 201 with the link.
	 *
	 * @return void
	 */
	public function testLinkCreatesTheLink(): void {
		$this->found();
		$this->mayUpdate(true);
		$this->request->method('getParams')->willReturn(['mailAccountId' => '3', 'mailMessageId' => '99']);
		$this->links->expects($this->once())->method('assertAccountOwnership')->with(3);
		$link = new EmailLink();
		$this->emails->expects($this->once())->method('linkEmail')->with(
			$this->callback(
				static fn (EmailLinkRequest $r): bool => [$r->objectUuid, $r->registerId, $r->mailAccountId, $r->mailMessageId]
					=== ['abc-123', 7, 3, 99]
			)
		)->willReturn($link);

		$response = $this->actions->link($this->ref);

		$this->assertSame(201, $response->getStatus());
		$this->assertSame($link, $response->getData());
	}

	/**
	 * A link without the update right is a 403 and nothing is linked.
	 *
	 * @return void
	 */
	public function testLinkWithoutUpdateRightIsForbidden(): void {
		$this->found();
		$this->mayUpdate(false);
		$this->emails->expects($this->never())->method('linkEmail');

		$response = $this->actions->link($this->ref);

		$this->assertSame(403, $response->getStatus());
		$this->assertSame(['error' => 'You may not change this object, so you cannot change its emails.'], $response->getData());
	}

	/**
	 * Without a schema in scope the update right cannot be checked, so the link is refused.
	 *
	 * @return void
	 */
	public function testLinkWithoutSchemaIsForbidden(): void {
		$this->objects->method('getObject')->willReturn(new ObjectEntity());
		$this->objects->method('getCurrentSchemaEntity')->willReturn(null);
		$this->permissions->expects($this->never())->method('hasPermission');

		$this->assertSame(403, $this->actions->link($this->ref)->getStatus());
	}

	/**
	 * A link to a missing object is a 404.
	 *
	 * @return void
	 */
	public function testLinkToMissingObjectIsNotFound(): void {
		$this->objects->method('getObject')->willReturn(null);

		$this->assertSame(404, $this->actions->link($this->ref)->getStatus());
	}

	/**
	 * Bodies missing one of the mail ids.
	 *
	 * @return array<string, array{array<string, string>}>
	 */
	public static function incompleteBodies(): array {
		return [
			'no message id' => [['mailAccountId' => '3']],
			'no account id' => [['mailMessageId' => '99']],
		];
	}

	/**
	 * A link missing either mail id is a 400 and ownership is never asked.
	 *
	 * @param array<string, string> $body The request body.
	 *
	 * @return void
	 */
	#[DataProvider('incompleteBodies')]
	public function testLinkNeedsBothMailIds(array $body): void {
		$this->found();
		$this->mayUpdate(true);
		$this->request->method('getParams')->willReturn($body);
		$this->links->expects($this->never())->method('assertAccountOwnership');

		$response = $this->actions->link($this->ref);

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => 'mailAccountId and mailMessageId are required'], $response->getData());
	}

	/**
	 * Failure codes during a link and the status they answer.
	 *
	 * @return array<string, array{int, int}>
	 */
	public static function linkFailures(): array {
		return [
			'duplicate' => [409, 409],
			'not your account' => [403, 403],
			'no such message' => [404, 404],
			'anything else' => [500, 400],
			'no code' => [0, 400],
		];
	}

	/**
	 * A failure while linking answers its own status for 403, 404 and 409, and 400 otherwise, with its message.
	 *
	 * @param int $code The exception code.
	 * @param int $expected The status answered.
	 *
	 * @return void
	 */
	#[DataProvider('linkFailures')]
	public function testLinkFailureMapsToStatus(int $code, int $expected): void {
		$this->found();
		$this->mayUpdate(true);
		$this->request->method('getParams')->willReturn(['mailAccountId' => '3', 'mailMessageId' => '99']);
		$this->emails->method('linkEmail')->willThrowException(new Exception('refused', $code));

		$response = $this->actions->link($this->ref);

		$this->assertSame([$expected, ['error' => 'refused']], [$response->getStatus(), $response->getData()]);
	}

	/**
	 * An unlink removes the link by its integer id and answers success.
	 *
	 * @return void
	 */
	public function testUnlinkRemovesTheLink(): void {
		$this->found();
		$this->mayUpdate(true);
		$this->links->expects($this->once())->method('unlinkEmail')->with('abc-123', 42);

		$response = $this->actions->unlink($this->ref, '42');

		$this->assertSame([200, ['success' => true]], [$response->getStatus(), $response->getData()]);
	}

	/**
	 * An unlink without the update right is a 403 and nothing is removed.
	 *
	 * @return void
	 */
	public function testUnlinkWithoutUpdateRightIsForbidden(): void {
		$this->found();
		$this->mayUpdate(false);
		$this->links->expects($this->never())->method('unlinkEmail');

		$this->assertSame(403, $this->actions->unlink($this->ref, '42')->getStatus());
	}

	/**
	 * An object without a uuid holds no links: 404, nothing removed.
	 *
	 * @return void
	 */
	public function testUnlinkOnObjectWithoutUuidIsNotFound(): void {
		$this->found('');
		$this->mayUpdate(true);
		$this->links->expects($this->never())->method('unlinkEmail');

		$response = $this->actions->unlink($this->ref, '42');

		$this->assertSame([404, ['error' => 'Email link not found']], [$response->getStatus(), $response->getData()]);
	}

	/**
	 * A failure while unlinking is a 404 for code 404 and a 400 otherwise; a missing object is a 404.
	 *
	 * @return void
	 */
	public function testUnlinkFailuresMapToStatus(): void {
		$this->found();
		$this->mayUpdate(true);
		$this->links->method('unlinkEmail')->willReturnOnConsecutiveCalls(
			$this->throwException(new Exception('no such link', 404)),
			$this->throwException(new Exception('locked', 423))
		);

		$first = $this->actions->unlink($this->ref, '42');
		$second = $this->actions->unlink($this->ref, '42');

		$this->assertSame([404, ['error' => 'no such link']], [$first->getStatus(), $first->getData()]);
		$this->assertSame([400, ['error' => 'locked']], [$second->getStatus(), $second->getData()]);
	}

	/**
	 * A lookup that throws DoesNotExistException during link or unlink is a 404.
	 *
	 * @return void
	 */
	public function testChangesOnVanishedObjectAreNotFound(): void {
		$this->objects->method('getObject')->willThrowException(new DoesNotExistException('gone'));

		$this->assertSame(
			[404, 404, ['error' => 'Object not found']],
			[$this->actions->link($this->ref)->getStatus(), $this->actions->unlink($this->ref, '1')->getStatus(), $this->actions->link($this->ref)->getData()]
		);
	}
}
