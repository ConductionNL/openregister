<?php

/**
 * FilePublicSharesTest
 *
 * Covers FilePublicShares on its own: an existing public link is reused
 * rather than a second one written, depublishing deletes the public links
 * and answers how many, and a file is published exactly when it has one.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Files\Db\FilePublicShares;
use OCA\OpenRegister\Files\Db\PublicShareRequest;
use OCA\OpenRegister\Files\Service\File\ShareUrlBuilder;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

/**
 * FilePublicShares reads and deletes public link shares in the share table.
 *
 * @covers \OCA\OpenRegister\Files\Db\FilePublicShares
 * @uses   \OCA\OpenRegister\Files\Db\PublicShareRequest
 */
class FilePublicSharesTest extends TestCase {

	/**
	 * The share-table methods each query called, in order.
	 *
	 * @var list<string>
	 */
	private array $calls = [];

	/**
	 * A file that already has a public link gets that link back; nothing is inserted.
	 *
	 * @return void
	 */
	public function testAnExistingPublicLinkIsReused(): void {
		$shares = $this->shares(fetched: [['id' => 31, 'token' => 'abc123', 'stime' => 1767225600]], deleted: 0);

		$info = $shares->publish(request: new PublicShareRequest(fileId: 8, sharedBy: 'admin', shareOwner: 'admin'));

		self::assertSame(31, $info['id']);
		self::assertSame('abc123', $info['token']);
		self::assertSame('https://host/s/abc123', $info['accessUrl']);
		self::assertSame('https://host/s/abc123/download', $info['downloadUrl']);
		self::assertSame(1767225600, strtotime($info['published']));
		self::assertNotContains('insert', $this->calls);
	}//end testAnExistingPublicLinkIsReused()

	/**
	 * Depublishing deletes the file's public links and answers how many went.
	 *
	 * @return void
	 */
	public function testDepublishDeletesThePublicLinks(): void {
		$shares = $this->shares(fetched: [], deleted: 2);

		self::assertSame(['deleted_shares' => 2, 'file_id' => 8], $shares->depublish(fileId: 8));
		self::assertContains('delete', $this->calls);
	}//end testDepublishDeletesThePublicLinks()

	/**
	 * A file is published exactly when a public link share exists for it.
	 *
	 * @return void
	 */
	public function testPublishedMeansAPublicLinkExists(): void {
		$shares = $this->shares(fetched: [['id' => 1, 'token' => 't', 'stime' => 0], false], deleted: 0);

		self::assertTrue($shares->isPublished(fileId: 8));
		self::assertFalse($shares->isPublished(fileId: 9));
	}//end testPublishedMeansAPublicLinkExists()

	/**
	 * FilePublicShares over a share table whose reads fetch `fetched` in turn and whose delete removes `deleted` rows.
	 *
	 * @param array<int, array<string, mixed>|false> $fetched What each read fetches.
	 * @param int                                    $deleted Rows a delete removes.
	 *
	 * @return FilePublicShares
	 */
	private function shares(array $fetched, int $deleted): FilePublicShares {
		$qb = $this->createMock(IQueryBuilder::class);
		foreach (['select', 'from', 'where', 'andWhere', 'setMaxResults', 'delete', 'insert', 'values'] as $fluent) {
			$qb->method($fluent)->willReturnCallback(
				function () use ($fluent, $qb): IQueryBuilder {
					$this->calls[] = $fluent;
					return $qb;
				}
			);
		}

		$qb->method('expr')->willReturn($this->createMock(IExpressionBuilder::class));
		$qb->method('createNamedParameter')->willReturnArgument(0);
		$qb->method('executeStatement')->willReturn($deleted);
		$qb->method('executeQuery')->willReturnCallback(
			function () use (&$fetched): IResult {
				$result = $this->createMock(IResult::class);
				$result->method('fetch')->willReturn(array_shift($fetched) ?? false);

				return $result;
			}
		);

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);

		$urls = $this->createMock(ShareUrlBuilder::class);
		$urls->method('shareLink')->willReturnCallback(static fn (string $token): string => 'https://host/s/'.$token);

		return new FilePublicShares(db: $db, shareUrls: $urls);
	}//end shares()
}//end class
