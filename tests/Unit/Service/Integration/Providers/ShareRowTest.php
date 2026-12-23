<?php

/**
 * ShareRow turns a Nextcloud share, or a share service row, into the one row the shares tab shows.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration\Providers
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/integration-shares/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration\Providers;

use DateTime;
use Exception;
use OCA\OpenRegister\Service\Integration\Providers\ShareRow;
use OCP\Files\Node;
use OCP\Share\IShare;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(ShareRow::class)]
class ShareRowTest extends TestCase {

	private function share(array $overrides = []): IShare&MockObject {
		$node = $this->createMock(Node::class);
		$node->method('getId')->willReturn($overrides['nodeId'] ?? 42);
		$node->method('getName')->willReturn('report.pdf');

		$share = $this->createMock(IShare::class);
		$share->method('getId')->willReturn('ocinternal:7');
		$share->method('getShareType')->willReturn(3);
		$share->method('getSharedWith')->willReturn($overrides['with'] ?? null);
		$share->method('getSharedWithDisplayName')->willReturn($overrides['displayName'] ?? null);
		$share->method('getPermissions')->willReturn(17);
		$share->method('getPassword')->willReturn($overrides['password'] ?? null);
		$share->method('getExpirationDate')->willReturn($overrides['expiration'] ?? null);
		$share->method('getShareTime')->willReturn($overrides['time'] ?? null);
		$share->method('getSharedBy')->willReturn('anna');
		$share->method('getToken')->willReturn('tok123');
		$share->method('getNode')->willReturn($node);

		return $share;
	}

	public function testAPublicLinkShareBecomesOneRowAndOnlyItsSharerMayRevoke(): void {
		$share = $this->share(['expiration' => new DateTime('2027-01-02T03:04:05+00:00'), 'time' => new DateTime('@1700000000'), 'password' => 'hash']);

		$mine = (new ShareRow())->normalise($share, 'anna');
		$theirs = (new ShareRow())->normalise($share, 'bram');

		$this->assertSame(
			[
				'id' => 'ocinternal:7', 'shareType' => 3, 'shareWith' => '', 'shareWithDisplayname' => '', 'permissions' => 17,
				'passwordProtected' => true, 'expiration' => '2027-01-02T03:04:05+00:00', 'stime' => 1700000000,
				'nodeName' => 'report.pdf', 'canRevoke' => true, 'url' => '/index.php/apps/files/?fileid=42',
				'data' => ['id' => 'ocinternal:7', 'token' => 'tok123', 'owner' => 'anna', 'nodeId' => 42],
			],
			$mine
		);
		$this->assertFalse($theirs['canRevoke']);
	}

	public function testTheDisplayNameFallsBackToTheRecipientAndAnEmptyPasswordIsNoPassword(): void {
		$row = (new ShareRow())->normalise($this->share(['with' => 'carol', 'password' => '']), 'anna');

		$this->assertSame('carol', $row['shareWith']);
		$this->assertSame('carol', $row['shareWithDisplayname']);
		$this->assertFalse($row['passwordProtected']);
		$this->assertNull($row['expiration']);
		$this->assertSame(0, $row['stime']);
	}

	public function testAShareWhoseNodeIsGoneIsLeftOutRatherThanBreakingTheList(): void {
		$share = $this->createMock(IShare::class);
		$share->method('getNode')->willThrowException(new Exception('node not found'));

		$this->assertNull((new ShareRow())->normalise($share, 'anna'));
	}

	public function testTheFilesLinkOpensTheFileOrFallsBackToTheFilesApp(): void {
		$this->assertSame('/index.php/apps/files/?fileid=9', ShareRow::filesUrl(9));
		$this->assertSame('/index.php/apps/files', ShareRow::filesUrl(0));
	}

	public function testAShareServiceRowIsMappedWithSafeDefaults(): void {
		$row = (new ShareRow())->fromServiceRow(
			['shareId' => 's-1', 'shareType' => '0', 'shareWith' => 'dave', 'shareWithDisplayName' => 'Dave', 'permissions' => '31', 'passwordProtected' => 1, 'expiration' => '2027-01-01', 'createdAt' => 1700000000, 'fileId' => '12', 'fileName' => 'a.txt', 'canRevoke' => true]
		);

		$this->assertSame(
			[
				'id' => 's-1', 'shareType' => 0, 'shareWith' => 'dave', 'shareWithDisplayname' => 'Dave', 'permissions' => 31, 'passwordProtected' => true,
				'expiration' => '2027-01-01', 'stime' => 1700000000, 'nodeName' => 'a.txt', 'canRevoke' => true, 'url' => '/index.php/apps/files/?fileid=12',
				'data' => ['id' => 's-1', 'nodeId' => 12],
			],
			$row
		);

		$empty = (new ShareRow())->fromServiceRow([]);
		$this->assertSame('', $empty['id']);
		$this->assertFalse($empty['canRevoke']);
		$this->assertSame('/index.php/apps/files', $empty['url']);
		$this->assertNull($empty['expiration']);
	}
}
