<?php

/**
 * FederationShareServiceTailTest
 *
 * Pins the direction filter of the share listing: a direction narrows the mapper
 * query, no direction (or an empty one) lists every share.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\FederatedShareMapper;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\Core\FederationShareCreatorCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\FederationShareGrantorInterface;
use OCA\OpenRegister\Service\Federation\ShareLifetime;
use OCA\OpenRegister\Service\FederationShareService;
use OCA\OpenRegister\Tests\Unit\Service\Federation\Support\FixedClock;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The direction filter of FederationShareService::listShares().
 */
#[CoversClass(FederationShareService::class)]
#[UsesClass(ListQuery::class)]
#[UsesClass(ShareLifetime::class)]
#[UsesClass(\OCA\OpenRegister\Service\Federation\FederationShareRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Federation\FederationShareRuntime::class)]
class FederationShareServiceTailTest extends TestCase {

	/**
	 * List shares with a direction and return the filters the mapper was queried with.
	 *
	 * @param string|null $direction The direction asked for.
	 *
	 * @return array<string, mixed>
	 */
	private function filtersFor(?string $direction): array {
		$queries = [];
		$mapper  = $this->createMock(FederatedShareMapper::class);
		$mapper->expects($this->once())->method('findAll')->willReturnCallback(
			static function (ListQuery $query) use (&$queries): array {
				$queries[] = $query;
				return [];
			}
		);

		$service = new FederationShareService(
			$mapper,
			$this->createMock(FederationShareGrantorInterface::class),
			new \OCA\OpenRegister\Service\Federation\FederationShareRules(creatorCheck: $this->createMock(FederationShareCreatorCheckInterface::class), lifetime: (new FixedClock($this))->lifetime()),
			new \OCA\OpenRegister\Service\Federation\FederationShareRuntime(secureRandom: $this->createMock(ISecureRandom::class), logger: $this->createMock(LoggerInterface::class))
		);

		self::assertSame([], $service->listShares(direction: $direction));
		self::assertCount(1, $queries);

		return $queries[0]->filters;
	}//end filtersFor()

	/**
	 * A direction narrows the query to that direction.
	 *
	 * @return void
	 */
	public function testADirectionNarrowsTheListing(): void {
		self::assertSame(['direction' => 'incoming'], $this->filtersFor(direction: 'incoming'));
	}//end testADirectionNarrowsTheListing()

	/**
	 * No direction, or an empty one, lists every share.
	 *
	 * @return void
	 */
	public function testNoDirectionListsEveryShare(): void {
		self::assertSame([], $this->filtersFor(direction: null));
		self::assertSame([], $this->filtersFor(direction: ''));
	}//end testNoDirectionListsEveryShare()
}//end class
