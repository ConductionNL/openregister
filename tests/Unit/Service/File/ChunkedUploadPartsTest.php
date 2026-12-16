<?php

/**
 * The values ChunkedUploadService's routes pass: the caller and a part.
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
use OCA\OpenRegister\Service\File\UploadCaller;
use OCA\OpenRegister\Service\File\UploadPart;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The caller and the part carry what they are given.
 */
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(UploadCaller::class)]
#[CoversClass(UploadPart::class)]
#[UsesClass(ObjectEntity::class)]
final class ChunkedUploadPartsTest extends TestCase {
	public function testTheCallerAndPartCarryTheirValues(): void {
		$object = new ObjectEntity();
		$caller = new UploadCaller(object: $object, userId: 'user-a');
		$part   = new UploadPart(n: 3, bytes: 'ccccc');

		self::assertSame([$object, 'user-a'], [$caller->object, $caller->userId]);
		self::assertSame([3, 'ccccc'], [$part->n, $part->bytes]);
	}
}
