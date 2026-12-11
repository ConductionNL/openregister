<?php

/**
 * PublishedDigestTrailTailTest: a digest that cannot be sealed keeps the file private.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use Exception;
use OCA\OpenRegister\Db\FileDigest;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectAuditSealInterface;
use OCA\OpenRegister\Service\File\PublishedDigestTrail;
use OCP\FilesMetadata\IFilesMetadataManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * PublishedDigestTrail::sealPublication() when the audit seal fails.
 */
#[CoversClass(PublishedDigestTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\FileDigest::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
class PublishedDigestTrailTailTest extends TestCase {

	/**
	 * A seal failure refuses the publication, naming the cause and keeping it as the previous exception.
	 *
	 * @return void
	 */
	public function testASealFailureRefusesThePublication(): void {
		$cause = new RuntimeException('hash chain locked');
		$seal  = $this->createMock(ObjectAuditSealInterface::class);
		$seal->expects($this->once())->method('sealObjectLine')->willThrowException($cause);

		$record = new FileDigest();
		$record->setFileId(42);
		$record->setSha256(str_repeat('a', 64));

		try {
			(new PublishedDigestTrail($seal, $this->createMock(IFilesMetadataManager::class)))->sealPublication(object: new ObjectEntity(), record: $record);
			$this->fail('the publication was not refused');
		} catch (Exception $e) {
			$this->assertSame('The file was not published: its digest could not be sealed in the audit trail: hash chain locked', $e->getMessage());
			$this->assertSame($cause, $e->getPrevious());
		}
	}//end testASealFailureRefusesThePublication()
}//end class
