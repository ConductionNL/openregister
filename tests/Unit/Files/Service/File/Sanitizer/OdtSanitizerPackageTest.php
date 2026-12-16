<?php

/**
 * Package-opening tests for the ODT sanitiser.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File\Sanitizer
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File\Sanitizer;

use OCA\OpenRegister\Exception\SanitizationException;
use OCA\OpenRegister\Files\Service\File\Sanitizer\OdtSanitizer;
use PHPUnit\Framework\TestCase;

/**
 * A file that is no ZIP at all is refused as a corrupt package.
 */
class OdtSanitizerPackageTest extends TestCase {

	/**
	 * Temp file to clean up.
	 *
	 * @var string|null
	 */
	private ?string $path = null;

	/**
	 * Remove the temp file.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		if ($this->path !== null && file_exists($this->path) === true) {
			unlink($this->path);
		}

		parent::tearDown();
	}//end tearDown()

	/**
	 * Garbage bytes raise REASON_CORRUPT_ZIP with the zip error code.
	 *
	 * @return void
	 */
	public function testANonZipFileIsACorruptPackage(): void {
		$this->path = tempnam(sys_get_temp_dir(), 'odtbad_');
		file_put_contents($this->path, 'not a zip archive at all');

		try {
			(new OdtSanitizer('S'))->sanitize($this->path, $this->path);
			$this->fail('Expected a SanitizationException');
		} catch (SanitizationException $e) {
			$this->assertSame(SanitizationException::REASON_CORRUPT_ZIP, $e->getReason());
			$this->assertStringStartsWith('Could not open ODT ZIP (code ', $e->getMessage());
		}
	}//end testANonZipFileIsACorruptPackage()
}//end class
