<?php

/**
 * ShareGrantPages: a caller's shares of one type are read page by page, and only the ones naming an object become candidates.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Rbac\ShareGrantAttributes;
use OCA\OpenRegister\Service\Rbac\ShareGrantPages;
use OCA\OpenRegister\Service\Rbac\ShareGrantRun;
use OCP\Files\Node;
use OCP\Share\IManager;
use OCP\Share\IShare;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
 */
class ShareGrantPagesTest extends TestCase {

	/**
	 * The share manager.
	 *
	 * @var IManager&MockObject
	 */
	private IManager&MockObject $manager;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The [limit, offset] of every page asked for, in order.
	 *
	 * @var array<int, array{0: int, 1: int}>
	 */
	private array $asked = [];

	protected function setUp(): void {
		$this->manager = $this->createMock(IManager::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}

	private function pages(): ShareGrantPages {
		return new ShareGrantPages(logger: $this->logger, attributes: new ShareGrantAttributes());
	}

	private function grantRun(bool $issued = false): ShareGrantRun {
		$run = new ShareGrantRun(manager: $this->manager, userId: 'alice');
		$run->shareType = IShare::TYPE_GROUP;
		$run->issued = $issued;
		return $run;
	}

	/**
	 * A group share of a folder with the given name.
	 *
	 * @param string $name The folder name.
	 *
	 * @return IShare
	 */
	private function share(string $name): IShare {
		$node = $this->createMock(Node::class);
		$node->method('getName')->willReturn($name);
		$share = $this->createMock(IShare::class);
		$share->method('getShareType')->willReturn(IShare::TYPE_GROUP);
		$share->method('getNodeType')->willReturn('folder');
		$share->method('getNodeCacheEntry')->willReturn(null);
		$share->method('getNode')->willReturn($node);
		return $share;
	}

	private function uuid(int $i): string {
		return sprintf('%08x-0000-4000-8000-%012x', $i, $i);
	}

	/**
	 * Answer getSharedWith() from a list of page sizes, every share naming an object.
	 *
	 * @param int[] $sizes The size of each page, in order.
	 *
	 * @return void
	 */
	private function sharedWithPages(array $sizes): void {
		$this->manager->method('getSharedWith')->willReturnCallback(
			function (string $userId, int $type, $node, int $limit, int $offset) use ($sizes): array {
				$this->assertSame('alice', $userId);
				$this->assertSame(IShare::TYPE_GROUP, $type);
				$this->asked[] = [$limit, $offset];
				$size = $sizes[count($this->asked) - 1] ?? 0;
				$shares = [];
				for ($i = 0; $i < $size; $i++) {
					$shares[] = $this->share($this->uuid($offset + $i));
				}
				return $shares;
			}
		);
	}

	public function testAShortPageEndsTheRead(): void {
		$this->sharedWithPages([3]);
		$run = $this->grantRun();

		$this->pages()->collect($run);

		$this->assertSame([[100, 0]], $this->asked);
		$this->assertSame([$this->uuid(0), $this->uuid(1), $this->uuid(2)], array_column($run->candidates, 0));
		$this->assertInstanceOf(IShare::class, $run->candidates[0][1]);
	}

	public function testAFullPageReadsTheNextOne(): void {
		$this->sharedWithPages([100, 2]);
		$run = $this->grantRun();

		$this->pages()->collect($run);

		$this->assertSame([[100, 0], [100, 100]], $this->asked);
		$this->assertCount(102, $run->candidates);
		$this->assertSame($this->uuid(101), $run->candidates[101][0]);
	}

	public function testOnlySharesNamingAnObjectBecomeCandidates(): void {
		$this->manager->method('getSharedWith')->willReturn([$this->share('Projects'), $this->share($this->uuid(7)), $this->share('')]);
		$run = $this->grantRun();

		$this->pages()->collect($run);

		$this->assertSame([$this->uuid(7)], array_column($run->candidates, 0));
	}

	public function testIssuedGrantsAreReadFromTheSharesTheCallerMade(): void {
		$this->manager->expects($this->never())->method('getSharedWith');
		$this->manager->method('getSharesBy')->willReturnCallback(
			function (string $userId, int $type, $node, bool $reshares, int $limit, int $offset): array {
				$this->assertSame(['alice', IShare::TYPE_GROUP, null, false], [$userId, $type, $node, $reshares]);
				$this->asked[] = [$limit, $offset];
				$size = 1;
				if ($offset === 0) {
					$size = 100;
				}

				$shares = [];
				for ($i = 0; $i < $size; $i++) {
					$shares[] = $this->share($this->uuid($offset + $i));
				}
				return $shares;
			}
		);
		$run = $this->grantRun(issued: true);

		$this->pages()->collect($run);

		$this->assertSame([[100, 0], [100, 100]], $this->asked);
		$this->assertCount(101, $run->candidates);
		$this->assertSame($this->uuid(100), $run->candidates[100][0]);
	}

	public function testTheReadStopsAtTheBoundAndSaysSo(): void {
		$this->sharedWithPages(array_fill(0, 25, 100));
		$warnings = [];
		$this->logger->method('warning')->willReturnCallback(
			function (string $message, array $context = []) use (&$warnings): void {
				$warnings[] = [$message, $context];
			}
		);
		$run = $this->grantRun();

		$this->pages()->collect($run);

		$this->assertCount(20, $this->asked);
		$this->assertSame([100, 1900], $this->asked[19]);
		$this->assertCount(2000, $run->candidates);
		$this->assertCount(1, $warnings);
		$this->assertStringContainsString('paging bound', $warnings[0][0]);
		$this->assertSame(2000, $warnings[0][1]['bound']);
		$this->assertSame(IShare::TYPE_GROUP, $warnings[0][1]['shareType']);
	}

	public function testAnEmptyFirstPageReadsNothingAndWarnsNothing(): void {
		$this->sharedWithPages([0]);
		$this->logger->expects($this->never())->method('warning');
		$run = $this->grantRun();

		$this->pages()->collect($run);

		$this->assertSame([[100, 0]], $this->asked);
		$this->assertSame([], $run->candidates);
	}

	public function testAnUnreadableTypeIsSkippedWithAWarning(): void {
		$this->manager->method('getSharedWith')->willThrowException(new RuntimeException('backend down'));
		$this->logger->expects($this->once())->method('warning')->with(
			$this->stringContains('Could not read shares'),
			$this->callback(static fn (array $context): bool => $context['exception'] === 'backend down')
		);
		$run = $this->grantRun();

		$this->pages()->collect($run);

		$this->assertSame([], $run->candidates);
	}
}
