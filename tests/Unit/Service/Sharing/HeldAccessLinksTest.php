<?php

/**
 * HeldAccessLinks: stored access links by id and uuid, for the example-set loader outside Core.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Sharing
 *
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 *
 * @spec openspec/changes/example-set-access-links-and-grants/specs/example-sets/spec.md#requirement-a-fragment-may-declare-access-links-on-its-objects
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Sharing;

use DateTime;
use OCA\OpenRegister\Db\AccessLink;
use OCA\OpenRegister\Db\AccessLinkMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\HeldAccessLink;
use OCA\OpenRegister\Service\Sharing\AccessLinkServiceInterface;
use OCA\OpenRegister\Service\Sharing\HeldAccessLinks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The port reads a link only under the id and uuid it was minted with, and deletes only that link.
 *
 * @spec openspec/changes/example-set-access-links-and-grants/specs/example-sets/spec.md#requirement-a-fragment-may-declare-access-links-on-its-objects
 */
#[CoversClass(HeldAccessLinks::class)]
#[UsesClass(HeldAccessLink::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\AccessLink::class)]
class HeldAccessLinksTest extends TestCase {

	/**
	 * The link rows.
	 *
	 * @var AccessLinkMapperInterface&MockObject
	 */
	private AccessLinkMapperInterface&MockObject $mapper;

	/**
	 * The link service, for the address.
	 *
	 * @var AccessLinkServiceInterface&MockObject
	 */
	private AccessLinkServiceInterface&MockObject $links;

	/**
	 * Fresh doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->mapper = $this->createMock(AccessLinkMapperInterface::class);
		$this->links  = $this->createMock(AccessLinkServiceInterface::class);
		$this->links->method('linkUrl')->willReturnCallback(static fn (string $anchor): string => 'https://nc.example/link/'.$anchor);
	}//end setUp()

	/**
	 * A stored link with this uuid.
	 *
	 * @param string $uuid The link's uuid.
	 *
	 * @return AccessLink
	 */
	private function stored(string $uuid): AccessLink {
		$link = new AccessLink();
		$link->setId(12);
		$link->setUuid($uuid);
		$link->setAnchor('anchor-12');

		return $link;
	}//end stored()

	/**
	 * The port under test.
	 *
	 * @return HeldAccessLinks
	 */
	private function held(): HeldAccessLinks {
		return new HeldAccessLinks(mapper: $this->mapper, links: $this->links);
	}//end held()

	/**
	 * The set's own link comes back with its id, uuid, address and revoked flag.
	 *
	 * @return void
	 */
	public function testTheLinkUnderItsIdAndUuidIsReturnedWithItsAddress(): void {
		$this->mapper->method('findById')->with(12)->willReturn($this->stored(uuid: 'link-uuid'));

		$link = $this->held()->heldLink(id: 12, uuid: 'link-uuid');

		$this->assertNotNull($link);
		$this->assertSame(12, $link->id);
		$this->assertSame('link-uuid', $link->uuid);
		$this->assertSame('https://nc.example/link/anchor-12', $link->url);
		$this->assertFalse($link->revoked);
	}//end testTheLinkUnderItsIdAndUuidIsReturnedWithItsAddress()

	/**
	 * A revoked link is still returned, marked revoked.
	 *
	 * @return void
	 */
	public function testARevokedLinkIsMarkedRevoked(): void {
		$stored = $this->stored(uuid: 'link-uuid');
		$stored->setRevokedAt(new DateTime('-1 hour'));
		$this->mapper->method('findById')->willReturn($stored);

		$this->assertTrue($this->held()->heldLink(id: 12, uuid: 'link-uuid')?->revoked);
	}//end testARevokedLinkIsMarkedRevoked()

	/**
	 * No row, or another link that reused the id, is no link.
	 *
	 * @return void
	 */
	public function testNoRowOrAnotherUuidUnderTheIdIsNoLink(): void {
		$this->mapper->method('findById')->willReturnOnConsecutiveCalls(null, $this->stored(uuid: 'someone-elses'));

		$this->assertNull($this->held()->heldLink(id: 12, uuid: 'link-uuid'));
		$this->assertNull($this->held()->heldLink(id: 12, uuid: 'link-uuid'));
	}//end testNoRowOrAnotherUuidUnderTheIdIsNoLink()

	/**
	 * Removing deletes exactly the row under the id and uuid.
	 *
	 * @return void
	 */
	public function testRemovingDeletesTheLinkUnderItsIdAndUuid(): void {
		$stored = $this->stored(uuid: 'link-uuid');
		$this->mapper->method('findById')->with(12)->willReturn($stored);
		$this->mapper->expects($this->once())->method('delete')->with($this->identicalTo($stored));

		$this->held()->removeLink(id: 12, uuid: 'link-uuid');
	}//end testRemovingDeletesTheLinkUnderItsIdAndUuid()

	/**
	 * Removing a link that is gone, or whose id now holds another link, deletes nothing.
	 *
	 * @return void
	 */
	public function testRemovingAGoneOrReusedIdDeletesNothing(): void {
		$this->mapper->method('findById')->willReturnOnConsecutiveCalls(null, $this->stored(uuid: 'someone-elses'));
		$this->mapper->expects($this->never())->method('delete');

		$this->held()->removeLink(id: 12, uuid: 'link-uuid');
		$this->held()->removeLink(id: 12, uuid: 'link-uuid');
	}//end testRemovingAGoneOrReusedIdDeletesNothing()

	/**
	 * A failed delete reaches the caller, which reports it.
	 *
	 * @return void
	 */
	public function testAFailedDeleteIsThrown(): void {
		$this->mapper->method('findById')->willReturn($this->stored(uuid: 'link-uuid'));
		$this->mapper->method('delete')->willThrowException(new RuntimeException('database gone'));

		$this->expectException(RuntimeException::class);
		$this->held()->removeLink(id: 12, uuid: 'link-uuid');
	}//end testAFailedDeleteIsThrown()
}//end class
