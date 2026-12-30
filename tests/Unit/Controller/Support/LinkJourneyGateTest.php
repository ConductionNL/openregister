<?php

/**
 * LinkJourneyGate: who may act through an access link, and what is recorded.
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

use OCA\OpenRegister\Controller\Support\AccessLinkPlatform;
use OCA\OpenRegister\Controller\Support\LinkJourneyGate;
use OCA\OpenRegister\Db\AccessLink;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\AccessLinkReaderInterface;
use OCA\OpenRegister\Service\Sharing\AccessLinkServiceInterface;
use OCA\OpenRegister\Service\Sharing\AccessLinkUse;
use OCA\OpenRegister\Service\Sharing\LinkAct;
use OCP\IRequest;
use OCP\IUserSession;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * An unknown link or object is 404 and counted; a wrong password is 401 and counted; a link without edit is 403.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\LinkJourneyGate::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\AccessLinkPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectShareLinkThrottle::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\StoredEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sharing\AccessLinkUse::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sharing\LinkAct::class)]
#[UsesClass(\OCA\OpenRegister\Db\AccessLink::class)]
class LinkJourneyGateTest extends TestCase {
	/**
	 * The access link service double.
	 *
	 * @var AccessLinkServiceInterface&MockObject
	 */
	private AccessLinkServiceInterface&MockObject $links;

	/**
	 * The link reader double.
	 *
	 * @var AccessLinkReaderInterface&MockObject
	 */
	private AccessLinkReaderInterface&MockObject $reader;

	/**
	 * The throttler double.
	 *
	 * @var IThrottler&MockObject
	 */
	private IThrottler&MockObject $throttler;

	/**
	 * The logger double.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		$this->links     = $this->createMock(AccessLinkServiceInterface::class);
		$this->reader    = $this->createMock(AccessLinkReaderInterface::class);
		$this->throttler = $this->createMock(IThrottler::class);
		$this->logger    = $this->createMock(LoggerInterface::class);
	}

	private function gate(): LinkJourneyGate {
		return new LinkJourneyGate(
			$this->links,
			$this->reader,
			new AccessLinkPlatform($this->createMock(IUserSession::class), $this->throttler, $this->logger)
		);
	}

	private function request(string $header = '', string $param = ''): IRequest {
		$request = $this->createMock(IRequest::class);
		$request->method('getRemoteAddress')->willReturn('10.1.2.3');
		$request->method('getHeader')->willReturnMap([['X-OpenRegister-Link-Password', $header]]);
		$request->method('getParam')->willReturnMap([['password', '', $param]]);
		return $request;
	}

	/**
	 * A real link: an edit link declares `read,edit` and carries the journey that edit needs.
	 *
	 * @param bool $edit Whether the link may edit.
	 *
	 * @return AccessLink The link.
	 */
	private function link(bool $edit): AccessLink {
		$link = new AccessLink();
		$link->setCapabilities('read');
		if ($edit === true) {
			$link->setCapabilities('read,edit');
			$link->setJourney('journey-1');
		}

		return $link;
	}

	private function countsOneRejection(): void {
		$this->throttler->expects($this->once())->method('registerAttempt')
			->with(AccessLinkServiceInterface::THROTTLE_ACTION, '10.1.2.3');
	}

	public function testAnUnknownLinkIsNotFoundAndCounted(): void {
		$this->countsOneRejection();
		$this->links->method('resolve')->with('anchor-1')->willReturn(null);
		$response = $this->gate()->admit('anchor-1', $this->request());
		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['message' => 'Not Found'], $response->getData());
	}

	public function testAWrongPasswordIsUnauthorisedAndCounted(): void {
		$this->countsOneRejection();
		$link = $this->link(true);
		$this->links->method('resolve')->willReturn($link);
		$this->links->expects($this->once())->method('passwordAccepted')->with($link, 'geheim')->willReturn(false);

		$response = $this->gate()->admit('a', $this->request(param: '  geheim '));
		$this->assertSame(401, $response->getStatus());
		$this->assertSame(['message' => 'This link is closed with a password.', 'passwordRequired' => true], $response->getData());
	}

	public function testThePasswordHeaderWinsAndABlankPasswordIsNone(): void {
		$this->links->method('resolve')->willReturn($this->link(false));
		$asked = [];
		$this->links->method('passwordAccepted')->willReturnCallback(
			function (AccessLink $link, ?string $password) use (&$asked): bool {
				$asked[] = $password;
				return true;
			}
		);
		$this->gate()->admit('a', $this->request(header: 'kop', param: 'veld'));
		$this->gate()->admit('a', $this->request(header: '   ', param: ''));
		$this->assertSame(['kop', null], $asked);
	}

	public function testALinkWithoutEditIsForbiddenAndNotCounted(): void {
		$this->throttler->expects($this->never())->method('registerAttempt');
		$this->links->method('resolve')->willReturn($this->link(false));
		$this->links->method('passwordAccepted')->willReturn(true);

		$response = $this->gate()->admit('a', $this->request());
		$this->assertSame(403, $response->getStatus());
		$this->assertSame(['message' => 'This link does not allow that.', 'capabilities' => ['read']], $response->getData());
	}

	public function testAnEditLinkWithoutAJourneyIsForbiddenAsReadOnly(): void {
		$this->throttler->expects($this->never())->method('registerAttempt');
		$link = new AccessLink();
		$link->setCapabilities('read,edit');
		$this->links->method('resolve')->willReturn($link);
		$this->links->method('passwordAccepted')->willReturn(true);

		$response = $this->gate()->admit('a', $this->request());
		$this->assertSame(403, $response->getStatus());
		$this->assertSame(['message' => 'This link does not allow that.', 'capabilities' => ['read']], $response->getData());
	}

	public function testALinkWhoseObjectIsGoneIsNotFoundAndCounted(): void {
		$this->countsOneRejection();
		$this->links->method('resolve')->willReturn($this->link(true));
		$this->links->method('passwordAccepted')->willReturn(true);
		$this->reader->method('subjectObject')->willReturn(null);
		$this->assertSame(404, $this->gate()->admit('a', $this->request())->getStatus());
	}

	public function testAnEditLinkOnAStoredObjectIsAdmitted(): void {
		$link   = $this->link(true);
		$object = new ObjectEntity();
		$this->links->method('resolve')->willReturn($link);
		$this->links->method('passwordAccepted')->willReturn(true);
		$this->reader->method('subjectObject')->with($link)->willReturn($object);

		$act = $this->gate()->admit('a', $this->request());
		$this->assertInstanceOf(LinkAct::class, $act);
		$this->assertSame($link, $act->link);
		$this->assertSame($object, $act->object);
	}

	public function testAFailingThrottlerIsLoggedNotThrown(): void {
		$this->throttler->method('registerAttempt')->willThrowException(new RuntimeException('cache down'));
		$this->logger->expects($this->once())->method('warning')->with('LinkJourneyGate: registerAttempt failed: cache down');
		$this->assertSame(404, $this->gate()->rejected($this->request())->getStatus());
	}

	public function testAUseIsRecordedWithTheAddressTakenOutOfTheContext(): void {
		$link   = $this->link(true);
		$object = new ObjectEntity();
		$this->links->expects($this->once())->method('recordUse')->with(
			$link,
			$this->callback(
				static fn (AccessLinkUse $use): bool => $use->act === 'edit' && $use->object === $object
					&& $use->ipAddress === '10.9.9.9' && $use->context === ['field' => 'title']
			)
		);
		$this->gate()->record(new LinkAct($link, $object), 'edit', ['ipAddress' => '10.9.9.9', 'field' => 'title']);
	}

	public function testAUseWithoutAnAddressRecordsNone(): void {
		$this->links->expects($this->once())->method('recordUse')->with(
			$this->anything(),
			$this->callback(static fn (AccessLinkUse $use): bool => $use->ipAddress === null && $use->context === [])
		);
		$this->gate()->record(new LinkAct($this->link(true), new ObjectEntity()), 'view', []);
	}
}
