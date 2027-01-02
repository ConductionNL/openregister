<?php

/**
 * Unit tests for the owner's side of access links.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\AccessLinkDomain;
use OCA\OpenRegister\Controller\Support\AccessLinkHolderRequest;
use OCA\OpenRegister\Controller\Support\AccessLinkOwnerLinks;
use OCA\OpenRegister\Controller\Support\AccessLinkPublishing;
use OCA\OpenRegister\Kernel\Contracts\AccessLinkReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\AccessLinkMintGuardInterface;
use OCA\OpenRegister\Service\Sharing\AccessLinkActsInterface;
use OCA\OpenRegister\Service\Sharing\AccessLinkServiceInterface;
use OCA\OpenRegister\Service\Sharing\AccessLinkSubjectLinks;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Without a subject the caller's own links answer; with one, the subject's links do.
 */
#[CoversClass(AccessLinkOwnerLinks::class)]
class AccessLinkOwnerLinksTest extends TestCase {

	/**
	 * The caller's own links.
	 *
	 * @var AccessLinkServiceInterface&MockObject
	 */
	private AccessLinkServiceInterface&MockObject $links;

	/**
	 * The links on a subject.
	 *
	 * @var AccessLinkSubjectLinks&MockObject
	 */
	private AccessLinkSubjectLinks&MockObject $subjectLinks;

	/**
	 * Build the owner links over a request with the given parameters.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return AccessLinkOwnerLinks The owner links.
	 */
	private function owner(array $params): AccessLinkOwnerLinks {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $name, mixed $default = null): mixed => ($params[$name] ?? $default));
		$this->links        = $this->createMock(AccessLinkServiceInterface::class);
		$this->subjectLinks = $this->createMock(AccessLinkSubjectLinks::class);
		$domain = new AccessLinkDomain(
			links: $this->links,
			reader: $this->createMock(AccessLinkReaderInterface::class),
			acts: $this->createMock(AccessLinkActsInterface::class),
			publishing: new AccessLinkPublishing(mintGuard: $this->createMock(AccessLinkMintGuardInterface::class), subjectLinks: $this->subjectLinks)
		);

		return new AccessLinkOwnerLinks(request: $request, holderRequest: new AccessLinkHolderRequest(request: $request), domain: $domain);
	}//end owner()

	/**
	 * Without a subject the caller's own links are listed; with one, the subject's.
	 *
	 * @return void
	 */
	public function testTheListFollowsTheSubject(): void {
		$own = $this->owner(params: []);
		$this->links->expects($this->once())->method('listForUser')->with('alice')->willReturn([['id' => 1]]);
		$this->assertSame([['id' => 1]], $own->listedFor(userId: 'alice'));

		$onSubject = $this->owner(params: ['subjectType' => 'object', 'subjectId' => ' u-1 ']);
		$this->subjectLinks->expects($this->once())->method('listOn')->with('object', 'u-1', 'alice')->willReturn(null);
		$this->assertNull($onSubject->listedFor(userId: 'alice'));
	}//end testTheListFollowsTheSubject()

	/**
	 * `disabled` switches a link off; without it the link is switched on.
	 *
	 * @return void
	 */
	public function testDisabledSwitchesOff(): void {
		$off = $this->owner(params: ['disabled' => '1']);
		$this->links->expects($this->once())->method('setDisabled')->with(3, 'alice', true)->willReturn(['id' => 3]);
		$this->assertSame(['id' => 3], $off->switched(id: 3, userId: 'alice'));

		$on = $this->owner(params: []);
		$this->links->expects($this->once())->method('setDisabled')->with(3, 'alice', false)->willReturn(null);
		$this->assertNull($on->switched(id: 3, userId: 'alice'));
	}//end testDisabledSwitchesOff()

	/**
	 * A revoke through the subject passes the subject the request names.
	 *
	 * @return void
	 */
	public function testARevokeGoesThroughTheSubject(): void {
		$owner = $this->owner(params: ['subjectType' => 'register', 'subjectId' => '9']);
		$this->subjectLinks->expects($this->once())->method('revokeOn')->with(4, 'register', '9')->willReturn(true);
		$this->assertTrue($owner->revokedOnSubject(id: 4));
	}//end testARevokeGoesThroughTheSubject()
}//end class
