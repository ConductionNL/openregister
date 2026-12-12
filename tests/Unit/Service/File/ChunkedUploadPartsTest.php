<?php

/**
 * The bundles ChunkedUploadService takes and the values its routes pass.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\UploadSessionMapper;
use OCA\OpenRegister\Kernel\Contracts\UploadMalwareCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\UploadSettingsReaderInterface;
use OCA\OpenRegister\Service\File\ChunkedUploadStorage;
use OCA\OpenRegister\Service\File\ChunkedUploadWriter;
use OCA\OpenRegister\Service\File\UploadCaller;
use OCA\OpenRegister\Service\File\UploadPart;
use OCA\OpenRegister\Service\FileWriterInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\AppData\IAppDataFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The bundles carry what they are given; without a malware check the writer has none.
 */
#[CoversClass(ChunkedUploadStorage::class)]
#[CoversClass(ChunkedUploadWriter::class)]
#[CoversClass(UploadCaller::class)]
#[CoversClass(UploadPart::class)]
final class ChunkedUploadPartsTest extends TestCase {
	public function testTheStorageCarriesItsServices(): void {
		$storage = new ChunkedUploadStorage(
			sessions: $sessions = $this->createMock(UploadSessionMapper::class),
			appDataFactory: $factory = $this->createMock(IAppDataFactory::class),
			settings: $settings = $this->createMock(UploadSettingsReaderInterface::class),
			clock: $clock = $this->createMock(ITimeFactory::class)
		);

		self::assertSame([$sessions, $factory, $settings, $clock], [$storage->sessions, $storage->appDataFactory, $storage->settings, $storage->clock]);
	}

	public function testTheWriterCarriesTheCheckOrNone(): void {
		$files = $this->createMock(FileWriterInterface::class);
		$check = $this->createMock(UploadMalwareCheckInterface::class);

		self::assertSame($check, (new ChunkedUploadWriter(files: $files, malwareCheck: $check))->malwareCheck);
		self::assertNull((new ChunkedUploadWriter(files: $files))->malwareCheck);
		self::assertSame($files, (new ChunkedUploadWriter(files: $files))->files);
	}

	public function testTheCallerAndPartCarryTheirValues(): void {
		$object = new ObjectEntity();
		$caller = new UploadCaller(object: $object, userId: 'user-a');
		$part   = new UploadPart(n: 3, bytes: 'ccccc');

		self::assertSame([$object, 'user-a'], [$caller->object, $caller->userId]);
		self::assertSame([3, 'ccccc'], [$part->n, $part->bytes]);
	}
}
