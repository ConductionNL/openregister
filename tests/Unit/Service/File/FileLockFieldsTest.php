<?php

/**
 * FileLockFields: the lock fields of a formatted file and the locked-file stub.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Service\File\FileLockFields;
use OCP\Files\Lock\ILock;
use OCP\Files\Lock\ILockManager;
use OCP\Files\Node;
use OCP\Lock\LockedException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @spec openspec/specs/file-actions/spec.md
 */
class FileLockFieldsTest extends TestCase {

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		$this->logger = $this->createMock(LoggerInterface::class);
	}

	/**
	 * @param boolean $locked Whether file 7 holds a lock.
	 *
	 * @return FileLockFields The fields under test.
	 */
	private function fields(bool $locked): FileLockFields {
		$locks = [];
		if ($locked === true) {
			$lock = $this->createMock(ILock::class);
			$lock->method('getType')->willReturn(ILock::TYPE_USER);
			$lock->method('getScope')->willReturn(ILock::LOCK_EXCLUSIVE);
			$lock->method('getOwner')->willReturn('alice');
			$lock->method('getCreatedAt')->willReturn(1700000000);
			$lock->method('getTimeout')->willReturn(0);
			$locks = [$lock];
		}

		$manager = $this->createMock(ILockManager::class);
		$manager->method('isLockProviderAvailable')->willReturn(true);
		$manager->method('getLocks')->willReturn($locks);

		return new FileLockFields(lockManager: $manager, logger: $this->logger);
	}

	/**
	 * @return Node&MockObject File 7, report.pdf.
	 */
	private function node(): Node&MockObject {
		$node = $this->createMock(Node::class);
		$node->method('getId')->willReturn(7);
		$node->method('getName')->willReturn('report.pdf');

		return $node;
	}

	public function testALockedFileGetsTheFlagAndTheEnvelope(): void {
		$metadata = $this->fields(locked: true)->withLock(fileId: 7, metadata: ['id' => 7]);

		self::assertTrue($metadata['locked']);
		self::assertSame('alice', $metadata['lock']['owner']);
		self::assertSame('user', $metadata['lock']['type']);
		self::assertNull($metadata['lock']['expiresAt']);
		self::assertSame(7, $metadata['id']);
	}

	public function testAnUnlockedFileGetsTheFlagWithoutAnEnvelope(): void {
		$metadata = $this->fields(locked: false)->withLock(fileId: 7, metadata: []);

		self::assertSame(['locked' => false], $metadata);
	}

	public function testAFormattedFileIsReturnedAsTheFormatterGaveIt(): void {
		$this->logger->expects(self::never())->method('info');

		$entry = $this->fields(locked: true)->formatOrStub(
			file: $this->node(),
			isAuthenticated: true,
			format: static fn (): array => ['id' => 7, 'title' => 'formatted']
		);

		self::assertSame(['id' => 7, 'title' => 'formatted'], $entry);
	}

	public function testALockedReadGivesAnAnonymousCallerABareStub(): void {
		$this->logger->expects(self::once())->method('info')->with(
			self::stringContains('report.pdf (ID: 7) is locked'),
			self::callback(static fn (array $context): bool => str_contains($context['reason'], 'held by alice') && $context['lockOwner'] === null)
		);

		$entry = $this->fields(locked: true)->formatOrStub(
			file: $this->node(),
			isAuthenticated: false,
			format: static fn (): array => throw new LockedException('held by alice')
		);

		self::assertSame(['id' => 7, 'title' => 'report.pdf', 'error' => 'locked'], $entry);
	}

	public function testALockedReadGivesAnAuthenticatedCallerTheLockToo(): void {
		$this->logger->expects(self::once())->method('info')->with(
			self::anything(),
			self::callback(static fn (array $context): bool => $context['lockOwner'] === 'alice' && $context['lockType'] === 'user')
		);

		$entry = $this->fields(locked: true)->formatOrStub(
			file: $this->node(),
			isAuthenticated: true,
			format: static fn (): array => throw new LockedException('held by alice')
		);

		self::assertSame('locked', $entry['error']);
		self::assertTrue($entry['locked']);
		self::assertSame('alice', $entry['lock']['owner']);
	}

	public function testAStubForAFileWhoseLockIsGoneStillSaysLocked(): void {
		$entry = $this->fields(locked: false)->formatOrStub(
			file: $this->node(),
			isAuthenticated: true,
			format: static fn (): array => throw new LockedException('held')
		);

		self::assertTrue($entry['locked']);
		self::assertArrayNotHasKey('lock', $entry);
	}

	public function testAnyOtherFailurePassesThrough(): void {
		$this->expectException(RuntimeException::class);

		$this->fields(locked: false)->formatOrStub(
			file: $this->node(),
			isAuthenticated: true,
			format: static fn (): array => throw new RuntimeException('disk gone')
		);
	}
}
