<?php

/**
 * FilePublicSharesTokenTest
 *
 * Characterises FilePublicShares' share-token generation: a 15-character token of
 * letters and digits, drawn again while a share already carries it.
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
use OCA\OpenRegister\Files\Service\File\ShareUrlBuilder;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class FilePublicSharesTokenTest extends TestCase {

	/**
	 * A token no share uses is taken at once: 15 letters and digits, one lookup.
	 *
	 * @return void
	 */
	public function testAnUnusedTokenIsTakenAtOnce(): void {
		$lookups = 0;
		$token = $this->generate(existing: [false], lookups: $lookups);

		self::assertMatchesRegularExpression(pattern: '/^[a-zA-Z0-9]{15}$/', string: $token);
		self::assertSame(expected: 1, actual: $lookups);
	}//end testAnUnusedTokenIsTakenAtOnce()

	/**
	 * A token a share already carries is drawn again until one is free.
	 *
	 * @return void
	 */
	public function testATakenTokenIsDrawnAgain(): void {
		$lookups = 0;
		$token = $this->generate(existing: [['id' => 1], ['id' => 2], false], lookups: $lookups);

		self::assertMatchesRegularExpression(pattern: '/^[a-zA-Z0-9]{15}$/', string: $token);
		self::assertSame(expected: 3, actual: $lookups);
	}//end testATakenTokenIsDrawnAgain()

	/**
	 * Run the private generator against a share table answering `existing` in turn.
	 *
	 * @param array<int, array|false> $existing What each lookup fetches.
	 * @param int                     $lookups  Counts the lookups.
	 *
	 * @return string The token.
	 */
	private function generate(array $existing, int &$lookups): string {
		$expr = $this->createMock(originalClassName: IExpressionBuilder::class);
		$expr->method('eq')->willReturn('token = ?');

		$qb = $this->createMock(originalClassName: IQueryBuilder::class);
		$qb->method('select')->willReturnSelf();
		$qb->method('from')->willReturnSelf();
		$qb->method('where')->willReturnSelf();
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnArgument(0);
		$qb->method('executeQuery')->willReturnCallback(
			function () use (&$existing, &$lookups): IResult {
				$lookups++;
				$result = $this->createMock(originalClassName: IResult::class);
				$result->method('fetch')->willReturn(array_shift($existing));

				return $result;
			}
		);

		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);

		$shares = new FilePublicShares(db: $db, shareUrls: $this->createMock(originalClassName: ShareUrlBuilder::class));
		$method = new ReflectionMethod(objectOrMethod: $shares, method: 'generateShareToken');

		return $method->invoke($shares);
	}//end generate()
}//end class
