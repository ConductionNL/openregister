<?php

/**
 * FileOrMetadata: the OR-side metadata row's fields on a formatted file.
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

use DateTime;
use OCA\OpenRegister\Files\Db\File as OrFile;
use OCA\OpenRegister\Files\Db\FileMapperInterface;
use OCA\OpenRegister\Service\File\FileOrMetadata;
use OCP\Files\Node;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @spec openspec/specs/file-actions/spec.md
 */
class FileOrMetadataTest extends TestCase {

	/**
	 * The OR-side metadata mapper.
	 *
	 * @var FileMapperInterface&MockObject
	 */
	private FileMapperInterface&MockObject $mapper;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		$this->mapper = $this->createMock(FileMapperInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}

	/**
	 * @param boolean $signedIn Whether a user is signed in.
	 *
	 * @return FileOrMetadata The enrichment under test.
	 */
	private function enrichment(bool $signedIn): FileOrMetadata {
		$user = null;
		if ($signedIn === true) {
			$user = $this->createMock(IUser::class);
		}

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new FileOrMetadata(fileMapper: $this->mapper, userSession: $session, logger: $this->logger);
	}

	/**
	 * @return Node&MockObject A file with id 7.
	 */
	private function node(): Node&MockObject {
		$node = $this->createMock(Node::class);
		$node->method('getId')->willReturn(7);

		return $node;
	}

	/**
	 * @return OrFile An OR-side row with every field set.
	 */
	private static function row(): OrFile {
		$row = new OrFile();
		$row->setDescription('Annual report');
		$row->setCategory('finance');
		$row->setLabels(['public', 'year:2025']);
		$row->setDownloadCount(12);
		$row->setPublished(new DateTime('2020-01-01T00:00:00+00:00'));
		$row->setLockedBy('alice');
		$row->setLockedAt(new DateTime('2026-01-02T03:04:05+00:00'));

		return $row;
	}

	public function testAnonymousCallersGetThePublicFieldsOnly(): void {
		$this->mapper->expects(self::once())->method('findByFileId')->with(7)->willReturn(self::row());

		$metadata = $this->enrichment(signedIn: false)->enrich(file: $this->node(), metadata: ['labels' => ['public', 'draft']]);

		self::assertSame('Annual report', $metadata['description']);
		self::assertSame('finance', $metadata['category']);
		self::assertSame('2020-01-01T00:00:00+00:00', $metadata['published']);
		self::assertNull($metadata['depublished']);
		self::assertTrue($metadata['isPublished']);
		self::assertSame(['public', 'draft', 'year:2025'], $metadata['labels'], 'The row labels join the tags without duplicates.');
		self::assertArrayNotHasKey('downloadCount', $metadata);
		self::assertArrayNotHasKey('orLock', $metadata);
	}

	public function testSignedInCallersAlsoGetTheDownloadCountAndTheOrLock(): void {
		$this->mapper->method('findByFileId')->willReturn(self::row());

		$metadata = $this->enrichment(signedIn: true)->enrich(file: $this->node(), metadata: ['labels' => []]);

		self::assertSame(12, $metadata['downloadCount']);
		self::assertSame(
			['lockedBy' => 'alice', 'lockedAt' => '2026-01-02T03:04:05+00:00', 'lockExpires' => null],
			$metadata['orLock']
		);
	}

	public function testAnUnlockedRowCarriesNoOrLock(): void {
		$row = self::row();
		$row->setLockedBy(null);
		$this->mapper->method('findByFileId')->willReturn($row);

		$metadata = $this->enrichment(signedIn: true)->enrich(file: $this->node(), metadata: ['labels' => []]);

		self::assertArrayNotHasKey('orLock', $metadata);
	}

	public function testNoRowLeavesTheMetadataAsItWas(): void {
		$this->mapper->method('findByFileId')->willReturn(null);

		self::assertSame(['labels' => ['a']], $this->enrichment(signedIn: true)->enrich(file: $this->node(), metadata: ['labels' => ['a']]));
	}

	public function testAFailedLookupIsLoggedAndLeavesTheMetadataAsItWas(): void {
		$this->mapper->method('findByFileId')->willThrowException(new RuntimeException('database gone'));
		$this->logger->expects(self::once())->method('warning')->with(
			self::stringContains('OR-side metadata lookup failed'),
			self::callback(static fn (array $context): bool => $context['fileId'] === 7 && $context['error'] === 'database gone')
		);

		self::assertSame(['labels' => []], $this->enrichment(signedIn: false)->enrich(file: $this->node(), metadata: ['labels' => []]));
	}
}
