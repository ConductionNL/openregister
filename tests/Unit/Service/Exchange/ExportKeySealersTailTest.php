<?php

/**
 * Unit tests for an export-key search that answers something other than credential objects.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Exchange
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Exchange;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Exchange\BrokeredKeys;
use OCA\OpenRegister\Service\Exchange\EncryptedSetWriter;
use OCA\OpenRegister\Service\Exchange\ExportKeySealers;
use OCA\OpenRegister\Service\Exchange\ExportKeyService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * ExportKeySealers::sealerFor() over rows that are not credential objects.
 */
#[CoversClass(ExportKeySealers::class)]
class ExportKeySealersTailTest extends TestCase {

	/**
	 * A search row that is not an object entity is no export key, so no sealer is found.
	 *
	 * @return void
	 */
	public function testRowsThatAreNotObjectsGiveNoSealer(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('setRegister')->willReturnSelf();
		$objects->method('setSchema')->willReturnSelf();
		$objects->method('findAll')->willReturn([['provider' => BrokeredKeys::EXPORT_PROVIDER, 'organisation' => 'org-zuiddrecht', 'uuid' => 'k-1']]);
		$keys = $this->createMock(ExportKeyService::class);
		$keys->expects($this->never())->method('use');

		$sealers = new ExportKeySealers($keys, $objects, $this->createMock(EncryptedSetWriter::class), $this->createMock(LoggerInterface::class));

		$this->assertNull($sealers->sealerFor(organisation: 'org-zuiddrecht'));
	}//end testRowsThatAreNotObjectsGiveNoSealer()
}//end class
