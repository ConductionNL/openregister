<?php

/**
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Test fixture: ODT to PDF through the soffice binary on the web server.
 */

declare(strict_types=1);

namespace OCA\OfficeStandIn;

use OCP\Files\Conversion\ConversionMimeProvider;
use OCP\Files\Conversion\IConversionProvider;
use OCP\Files\File;
use RuntimeException;

/**
 * Converts ODT to PDF with `soffice --headless --convert-to pdf` in a temporary folder.
 */
class SofficeConversionProvider implements IConversionProvider {
	private const ODT = 'application/vnd.oasis.opendocument.text';
	private const PDF = 'application/pdf';

	public function getSupportedMimeTypes(): array {
		return [new ConversionMimeProvider(self::ODT, self::PDF, 'pdf', 'PDF (office stand-in)')];
	}

	public function convertFile(File $file, string $targetMimeType): mixed {
		if ($file->getMimeType() !== self::ODT || $targetMimeType !== self::PDF) {
			throw new RuntimeException('The office stand-in only converts ODT to PDF');
		}

		$dir = sys_get_temp_dir() . '/office-stand-in-' . bin2hex(random_bytes(8));
		mkdir($dir, 0700, true);
		try {
			file_put_contents($dir . '/in.odt', $file->getContent());
			$command = sprintf(
				'HOME=%1$s soffice --headless --norestore -env:UserInstallation=file://%1$s/profile --convert-to pdf --outdir %1$s %1$s/in.odt 2>&1',
				escapeshellarg($dir),
			);
			exec($command, $output, $exitCode);
			$pdf = $dir . '/in.pdf';
			if ($exitCode !== 0 || is_file($pdf) === false) {
				throw new RuntimeException('soffice did not convert the document: ' . implode(' ', $output));
			}

			return (string)file_get_contents($pdf);
		} finally {
			exec('rm -rf ' . escapeshellarg($dir));
		}
	}
}
