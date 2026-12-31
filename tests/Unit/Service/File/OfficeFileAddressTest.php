<?php

/**
 * Unit tests for OfficeFileAddress.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Files\Service\File\OfficeFileAddress;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The address of one file's Office page names its route parameters.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Files\Service\File\OfficeFileAddress::class)]
final class OfficeFileAddressTest extends TestCase {

	/**
	 * The object's id goes in as `id`, and every other part under its own name.
	 *
	 * @return void
	 */
	public function testRouteParametersNameEachPart(): void {
		$address = new OfficeFileAddress(register: 'zaken', schema: 'zaak', objectId: 'obj-1', fileId: 77);

		$this->assertSame(
			['register' => 'zaken', 'schema' => 'zaak', 'id' => 'obj-1', 'fileId' => 77],
			$address->routeParameters()
		);
		$this->assertSame('obj-1', $address->objectId);
		$this->assertSame(77, $address->fileId);
	}//end testRouteParametersNameEachPart()
}//end class
