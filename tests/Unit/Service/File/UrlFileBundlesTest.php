<?php

/**
 * UrlFileBundlesTest — UrlFileIntake and UrlFileProvenance keep what they were given.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Kernel\Contracts\UploadCeilingInterface;
use OCA\OpenRegister\Service\File\ExecutableContentDetector;
use OCA\OpenRegister\Service\File\FileValidationHandler;
use OCA\OpenRegister\Service\File\UrlFileFetcher;
use OCA\OpenRegister\Service\File\UrlFileIntake;
use OCA\OpenRegister\Service\File\UrlFileProvenance;
use OCA\OpenRegister\Service\File\UrlStreamOpener;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\FilesMetadata\IFilesMetadataManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Each bundle exposes every collaborator under its own name, unswapped.
 */
#[CoversClass(UrlFileIntake::class)]
#[CoversClass(UrlFileProvenance::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\ExecutableContentDetector::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\FileValidationHandler::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\UrlFileFetcher::class)]
final class UrlFileBundlesTest extends TestCase {
	public function testIntakeKeepsTheFetchTheChecksAndTheCeiling(): void {
		$fetcher   = new UrlFileFetcher($this->createMock(UrlStreamOpener::class));
		$validator = new FileValidationHandler($this->createMock(LoggerInterface::class), new ExecutableContentDetector());
		$ceiling   = $this->createMock(UploadCeilingInterface::class);

		$intake = new UrlFileIntake(fetcher: $fetcher, validator: $validator, uploadCeiling: $ceiling);

		self::assertSame($fetcher, $intake->fetcher);
		self::assertSame($validator, $intake->validator);
		self::assertSame($ceiling, $intake->uploadCeiling);
	}

	public function testProvenanceKeepsTheMetadataStoreAndTheClock(): void {
		$metadata = $this->createMock(IFilesMetadataManager::class);
		$clock    = $this->createMock(ITimeFactory::class);

		$provenance = new UrlFileProvenance(metadataManager: $metadata, timeFactory: $clock);

		self::assertSame($metadata, $provenance->metadataManager);
		self::assertSame($clock, $provenance->timeFactory);
	}
}
