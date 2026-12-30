<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Service\File\ExecutableContentDetector;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The always-scanned extensions ExecutableContentDetector reads from
 * always-scanned-extensions.json: the list is the one the constant held, and
 * every name in it makes a file get the full embedded-PHP scan.
 */
#[CoversClass(\OCA\OpenRegister\Service\File\ExecutableContentDetector::class)]
class AlwaysScannedExtensionsFileTest extends TestCase {

	private const EXPECTED = [
		'txt', 'text', 'log', 'md', 'markdown', 'csv', 'tsv', 'htm', 'html', 'xhtml', 'shtml', 'xml', 'xsl',
		'xslt', 'svg', 'svgz', 'json', 'yaml', 'yml', 'ini', 'conf', 'cfg', 'env', 'htaccess', 'htpasswd',
		'tpl', 'twig', 'mustache', 'hbs', 'ejs', 'erb', 'jsp', 'asp', 'aspx', 'cshtml', 'css', 'scss', 'less',
		'sql', 'sh', 'bash', 'php', 'phtml', 'php3', 'php4', 'php5', 'phps', 'phar', 'inc', 'module', 'install',
	];

	public function testTheFileHoldsTheFiftyOneExtensionsInOrder(): void {
		$read = new \ReflectionMethod(ExecutableContentDetector::class, 'alwaysScannedExtensions');

		$this->assertSame(self::EXPECTED, $read->invoke(null));
	}

	public function testEveryListedExtensionIsAlwaysScannedInAnyCase(): void {
		$detector = new ExecutableContentDetector();
		foreach (self::EXPECTED as $extension) {
			$this->assertTrue($detector->hasAlwaysScannedExtension('upload.' . $extension), $extension);
			$this->assertTrue($detector->hasAlwaysScannedExtension('UPLOAD.' . strtoupper($extension)), $extension);
		}

		$this->assertFalse($detector->hasAlwaysScannedExtension('photo.png'));
	}
}
