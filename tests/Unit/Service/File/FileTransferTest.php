<?php

/**
 * FileTransfer: a transfer whose target object has no UUID is refused.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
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

namespace OCA\OpenRegister\Tests\Unit\Service\File;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\File\FileTransfer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 */
#[CoversClass(\OCA\OpenRegister\Service\File\FileTransfer::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
final class FileTransferTest extends TestCase {

	/**
	 * @return array<string, array{0: ?string}>
	 */
	public static function missingUuids(): array {
		return [
			'no uuid'    => [null],
			'empty uuid' => [''],
		];
	}//end missingUuids()

	#[DataProvider('missingUuids')]
	public function testATargetWithoutAUuidIsRefused(?string $uuid): void {
		$target = new ObjectEntity();
		$target->setUuid($uuid);
		$transfer = new FileTransfer(source: new ObjectEntity(), fileId: 7, target: $target);

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Target object has no UUID; cannot resolve target folder for file copy');

		$transfer->assertTargetHasUuid();
	}//end testATargetWithoutAUuidIsRefused()

	public function testATargetWithAUuidPasses(): void {
		$target = new ObjectEntity();
		$target->setUuid('3f1c0a52-8d5b-4a0e-9c55-1d2e5a7b9c10');
		$transfer = new FileTransfer(source: new ObjectEntity(), fileId: 7, target: $target);

		$transfer->assertTargetHasUuid();

		$this->assertSame('3f1c0a52-8d5b-4a0e-9c55-1d2e5a7b9c10', $transfer->target->getUuid());
	}//end testATargetWithAUuidPasses()
}//end class
