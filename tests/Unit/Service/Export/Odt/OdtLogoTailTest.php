<?php

/**
 * OdtLogoTailTest: a PNG that declares no pixels carries no logo.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Export\Odt
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/export-pdf-format/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Export\Odt;

use OCA\OpenRegister\Service\Export\Odt\OdtLogo;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * OdtLogo::fromBytes() for a raster image of zero pixels.
 */
#[CoversClass(OdtLogo::class)]
class OdtLogoTailTest extends TestCase {

	/**
	 * A PNG whose header declares a zero width and height has no size, so it is no logo.
	 *
	 * @return void
	 */
	public function testAPngOfZeroPixelsIsNoLogo(): void {
		$this->assertNull(OdtLogo::fromBytes(bytes: "\x89PNG\r\n\x1a\n\x00\x00\x00\x0dIHDR\x00\x00\x00\x00\x00\x00\x00\x00\x08\x02\x00\x00\x00"));
	}//end testAPngOfZeroPixelsIsNoLogo()
}//end class
