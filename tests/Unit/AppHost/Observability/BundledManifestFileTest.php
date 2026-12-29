<?php

/**
 * Tests for BundledManifestFile::decodeFor: a valid object, a missing file,
 * invalid JSON and JSON that is not an object or array.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\AppHost\Observability
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost\Observability;

use OCA\OpenRegister\AppHost\Observability\BundledManifestFile;
use OCA\OpenRegister\AppHost\Observability\ManifestLookup;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Reads manifests from a temporary app directory.
 */
class BundledManifestFileTest extends TestCase {

	private string $appPath = '';

	protected function setUp(): void {
		$this->appPath = sys_get_temp_dir().'/bmf-a2-'.getmypid();
		mkdir($this->appPath.'/src', 0777, true);
	}

	protected function tearDown(): void {
		FunctionShadow::reset();
		@unlink($this->appPath.'/src/manifest.json');
		@rmdir($this->appPath.'/src');
		@rmdir($this->appPath);
	}

	private function lookup(string $appId, string $tag = 'Tag'): ManifestLookup {
		return new ManifestLookup(appId: $appId, appPath: $this->appPath, tag: $tag);
	}

	private function write(string $contents): void {
		file_put_contents($this->appPath.'/src/manifest.json', $contents);
	}

	public function testAValidObjectIsDecodedWithoutWarning(): void {
		$this->write('{"observability":{"metrics":[{"name":"m"}]}}');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$this->assertSame(
			['observability' => ['metrics' => [['name' => 'm']]]],
			BundledManifestFile::decodeFor(lookup: $this->lookup(appId: 'myapp'), logger: $logger)
		);
	}

	public function testAJsonArrayIsAcceptedAsDecoded(): void {
		$this->write('[]');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$this->assertSame([], BundledManifestFile::decodeFor(lookup: $this->lookup(appId: 'myapp'), logger: $logger));
	}

	public function testAMissingManifestIsNullWithoutWarning(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$this->assertNull(BundledManifestFile::decodeFor(lookup: $this->lookup(appId: 'myapp'), logger: $logger));
	}

	public function testAManifestThatCannotBeReadIsNullWithoutWarning(): void {
		$this->write('{"a":1}');
		FunctionShadow::override(
			'file_get_contents',
			fn (array $args, callable $real): mixed => $args[0] === $this->appPath.'/src/manifest.json' ? false : $real(...$args)
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$this->assertNull(BundledManifestFile::decodeFor(lookup: $this->lookup(appId: 'myapp'), logger: $logger));
	}

	public function testInvalidJsonIsNullAndWarnsWithTagAndAppId(): void {
		$this->write('{"broken":');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[AppHost\\Scheduling] manifest.json for "myapp" is invalid JSON',
			$this->callback(static fn (array $context): bool => isset($context['file'], $context['line']) === true)
		);

		$this->assertNull(BundledManifestFile::decodeFor(lookup: $this->lookup(appId: 'myapp', tag: 'AppHost\\Scheduling'), logger: $logger));
	}

	public function testAScalarJsonDocumentIsNullAndWarns(): void {
		$this->write('42');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[Tag] manifest.json for "other" is invalid JSON',
			$this->anything()
		);

		$this->assertNull(BundledManifestFile::decodeFor(lookup: $this->lookup(appId: 'other'), logger: $logger));
	}

	public function testDecodeForReadsTheLookup(): void {
		$this->write('{"broken":');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[Tag] manifest.json for "myapp" is invalid JSON',
			$this->anything()
		);

		$this->assertNull(BundledManifestFile::decodeFor(lookup: $this->lookup(appId: 'myapp'), logger: $logger));

		$this->write('{"a":1}');
		$manifest = BundledManifestFile::decodeFor(lookup: $this->lookup(appId: 'myapp'), logger: $this->createMock(LoggerInterface::class));
		$this->assertSame(['a' => 1], $manifest);
	}
}//end class
