<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use DateTime;
use OCA\OpenRegister\Service\Rbac\LinkShareRecords;
use OCP\Share\IShare;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The records LinkShareRecords makes of a link or email share.
 *
 */
#[CoversClass(\OCA\OpenRegister\Service\Rbac\LinkShareRecords::class)]
final class LinkShareRecordsTest extends TestCase {

	private function created(?DateTime $expires = null): IShare {
		$share = $this->createMock(IShare::class);
		$share->method('getFullId')->willReturn('ocinternal:7');
		$share->method('getSharedWith')->willReturn('eve@example.org');
		$share->method('getToken')->willReturn('tok');
		$share->method('getPermissions')->willReturn(1);
		$share->method('getExpirationDate')->willReturn($expires);

		return $share;
	}

	public function testALinkGrantCarriesNoVerbsAndTheGivenRecipient(): void {
		$this->assertSame(
			['id' => 'ocinternal:7', 'type' => 'link', 'sharedWith' => null, 'permissions' => 1, 'verbs' => []],
			(new LinkShareRecords())->grant(created: $this->created(), sharedWith: null)
		);
	}

	public function testAnEmailInvitationNamesTheRecipientTokenAndExpiry(): void {
		$invitation = (new LinkShareRecords())->emailInvitation(created: $this->created(new DateTime('2027-01-31T00:00:00+00:00')));

		$this->assertSame(
			[
				'id' => 'ocinternal:7',
				'type' => 'email',
				'sharedWith' => 'eve@example.org',
				'token' => 'tok',
				'permissions' => 1,
				'expiration' => '2027-01-31T00:00:00+00:00',
			],
			$invitation
		);
	}

	public function testAnInvitationWithoutExpiryHasNone(): void {
		$this->assertNull((new LinkShareRecords())->emailInvitation(created: $this->created())['expiration']);
	}

	public function testALinkCarriesItsTokenAndExpiryAndOnlyWhetherAPasswordIsSet(): void {
		$share = $this->created(expires: new DateTime('2027-03-01T12:00:00+00:00'));
		$share->method('getPassword')->willReturn('$2y$hashed');

		$link = (new LinkShareRecords())->link(created: $share);

		$this->assertSame(
			[
				'id' => 'ocinternal:7',
				'type' => 'link',
				'token' => 'tok',
				'permissions' => 1,
				'expiration' => '2027-03-01T12:00:00+00:00',
				'hasPassword' => true,
			],
			$link
		);
	}

	public function testALinkWithoutPasswordOrExpirySaysSo(): void {
		$share = $this->created();
		$share->method('getPassword')->willReturn(null);

		$link = (new LinkShareRecords())->link(created: $share);

		$this->assertFalse($link['hasPassword']);
		$this->assertNull($link['expiration']);
	}
}
