<?php

/**
 * The text signature store reports a failed write instead of throwing.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Quality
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

namespace OCA\OpenRegister\Tests\Unit\Service\Quality;

use OCA\OpenRegister\Db\TextSignature as TextSignatureRow;
use OCA\OpenRegister\Db\TextSignatureMapper;
use OCA\OpenRegister\Service\Quality\TextSignature;
use OCA\OpenRegister\Service\Quality\TextSignatureStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A signature that cannot be written or removed is logged with the file id and
 * reported as false; a stored one reaches the mapper as that file's row.
 *
 * @spec openspec/specs/duplicate-detection/spec.md
 */
#[CoversClass(TextSignatureStore::class)]
#[UsesClass(TextSignature::class)]
#[UsesClass(TextSignatureRow::class)]
class TextSignatureStoreTest extends TestCase {

	public function testAStoredSignatureReachesTheMapperAsTheRowOfThatFile(): void {
		$mapper = $this->createMock(TextSignatureMapper::class);
		$mapper->expects($this->once())
			->method('replaceForFile')
			->with($this->callback(static fn (TextSignatureRow $row): bool => $row->getFileId() === 42))
			->willReturnArgument(0);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$this->assertTrue((new TextSignatureStore($mapper, $logger))->store(fileId: 42, text: 'kort'));
	}

	public function testAFailedWriteIsLoggedWithTheFileIdAndReportedAsFalse(): void {
		$mapper = $this->createMock(TextSignatureMapper::class);
		$mapper->method('replaceForFile')->willThrowException(new RuntimeException('database gone'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('warning')
			->with(
				$this->stringContains('could not be stored'),
				$this->callback(static fn (array $context): bool => $context['fileId'] === 7 && $context['error'] === 'database gone')
			);

		$this->assertFalse((new TextSignatureStore($mapper, $logger))->store(fileId: 7, text: 'kort'));
	}

	public function testForgetDeletesByFileIdAndReportsTrue(): void {
		$mapper = $this->createMock(TextSignatureMapper::class);
		$mapper->expects($this->once())->method('deleteByFileId')->with(11)->willReturn(1);

		$this->assertTrue((new TextSignatureStore($mapper, $this->createMock(LoggerInterface::class)))->forget(fileId: 11));
	}

	public function testAFailedDeleteIsLoggedWithTheFileIdAndReportedAsFalse(): void {
		$mapper = $this->createMock(TextSignatureMapper::class);
		$mapper->method('deleteByFileId')->willThrowException(new RuntimeException('locked'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('warning')
			->with(
				$this->stringContains('could not be removed'),
				$this->callback(static fn (array $context): bool => $context['fileId'] === 11 && $context['error'] === 'locked')
			);

		$this->assertFalse((new TextSignatureStore($mapper, $logger))->forget(fileId: 11));
	}
}
