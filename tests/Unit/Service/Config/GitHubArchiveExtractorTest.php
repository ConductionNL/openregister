<?php

/**
 * Unit tests for GitHubArchiveExtractor over Nextcloud's temporary files and a tarball that expands past the bound.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Config;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Config\GitHubArchiveExtractor;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use OCP\ITempManager;
use PharData;
use PHPUnit\Framework\TestCase;

final class GitHubArchiveExtractorTest extends TestCase {

	/**
	 * The scratch folder of this test.
	 *
	 * @var string
	 */
	private string $scratch;

	protected function setUp(): void {
		parent::setUp();
		$this->scratch = sys_get_temp_dir() . '/or-gae-test-' . bin2hex(random_bytes(6));
		mkdir($this->scratch, 0700);
	}

	protected function tearDown(): void {
		FunctionShadow::reset();
		$entries = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator($this->scratch, \FilesystemIterator::SKIP_DOTS),
			\RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ($entries as $info) {
			($info->isDir() === true) ? rmdir($info->getPathname()) : unlink($info->getPathname());
		}

		rmdir($this->scratch);
		parent::tearDown();
	}

	/**
	 * A GitHub-shaped tarball: one root folder holding the files.
	 *
	 * @param array<string, string> $files The files, by path below the root.
	 *
	 * @return string The gzipped tarball's bytes.
	 */
	private function tarball(array $files): string {
		$tar  = $this->scratch . '/build-' . bin2hex(random_bytes(4)) . '.tar';
		$phar = new PharData($tar);
		foreach ($files as $path => $contents) {
			$phar->addFromString('acme-repo-abc123/' . $path, $contents);
		}

		$phar->compress(\Phar::GZ);
		unset($phar);
		$bytes = (string) file_get_contents($tar . '.gz');
		unlink($tar);
		unlink($tar . '.gz');
		return $bytes;
	}

	/**
	 * A temporary-file manager that hands out paths in the scratch folder.
	 *
	 * @param string|false $file   The temporary file it answers.
	 * @param string|false $folder The temporary folder it answers.
	 *
	 * @return ITempManager The manager.
	 */
	private function tempManager(string|false $file, string|false $folder): ITempManager {
		$manager = $this->createMock(ITempManager::class);
		$manager->method('getTemporaryFile')->willReturn($file);
		$manager->method('getTemporaryFolder')->willReturn($folder);
		return $manager;
	}

	public function testThroughNextcloudsTemporaryFilesTheWantedFilesAreReadAndBothPathsAreRemoved(): void {
		$file   = $this->scratch . '/archive.tar.gz';
		$folder = $this->scratch . '/extract/';
		mkdir($folder, 0700);
		$extractor = new GitHubArchiveExtractor($this->tempManager($file, $folder));

		$files = $extractor->extract(
			$this->tarball(['lib/Settings/app_register.json' => '{"a":1}', 'README.md' => 'readme']),
			static fn (string $path): bool => str_ends_with($path, '.json'),
			1048576
		);

		$this->assertSame(['lib/Settings/app_register.json' => '{"a":1}'], $files);
		$this->assertFileDoesNotExist($file);
		$this->assertDirectoryDoesNotExist($folder);
	}

	public function testWithoutNextcloudAFailingTempnamExtractsNothingAndRemovesTheFolder(): void {
		$folders = [];
		FunctionShadow::override('tempnam', static fn (array $args, callable $real): mixed => false);
		FunctionShadow::override(
			'mkdir',
			static function (array $args, callable $real) use (&$folders): mixed {
				$folders[] = $args[0];
				return $real(...$args);
			}
		);

		$this->assertNull((new GitHubArchiveExtractor())->extract($this->tarball(['a.json' => '{}']), static fn (): bool => true, 1048576));
		$this->assertCount(1, $folders);
		$this->assertDirectoryDoesNotExist($folders[0]);
	}

	public function testWithoutNextcloudAFolderThatCannotBeMadeExtractsNothingAndRemovesNoFile(): void {
		$bases = [];
		FunctionShadow::override(
			'tempnam',
			static function (array $args, callable $real) use (&$bases): mixed {
				$base    = $real(...$args);
				$bases[] = $base;
				return $base;
			}
		);
		FunctionShadow::override('mkdir', static fn (array $args, callable $real): mixed => false);

		$this->assertNull((new GitHubArchiveExtractor())->extract($this->tarball(['a.json' => '{}']), static fn (): bool => true, 1048576));
		$this->assertCount(1, $bases);
		$this->assertStringStartsWith(sys_get_temp_dir() . '/or-archive-', $bases[0]);
		$this->assertFileDoesNotExist($bases[0]);
		$this->assertFileDoesNotExist($bases[0] . '.tar.gz');
	}

	public function testAWantedFileThatCannotBeReadRefusesTheWholeArchive(): void {
		$file   = $this->scratch . '/archive.tar.gz';
		$folder = $this->scratch . '/extract/';
		mkdir($folder, 0700);
		FunctionShadow::override(
			'file_get_contents',
			static fn (array $args, callable $real): mixed => str_ends_with((string)$args[0], '/b.json') ? false : $real(...$args)
		);
		$extractor = new GitHubArchiveExtractor($this->tempManager($file, $folder));

		$this->assertNull($extractor->extract($this->tarball(['a.json' => '{}', 'b.json' => '{}']), static fn (): bool => true, 1048576));
		$this->assertFileDoesNotExist($file);
		$this->assertDirectoryDoesNotExist($folder);
	}

	public function testNoTemporaryFileMeansNothingIsExtractedAndTheFolderIsRemoved(): void {
		$folder = $this->scratch . '/extract';
		mkdir($folder, 0700);
		$extractor = new GitHubArchiveExtractor($this->tempManager(false, $folder));

		$this->assertNull($extractor->extract($this->tarball(['a.json' => '{}']), static fn (): bool => true, 1048576));
		$this->assertDirectoryDoesNotExist($folder);
	}

	public function testNoTemporaryFolderMeansNothingIsExtractedAndTheFileIsRemoved(): void {
		$file      = $this->scratch . '/archive.tar.gz';
		$extractor = new GitHubArchiveExtractor($this->tempManager($file, false));

		$this->assertNull($extractor->extract($this->tarball(['a.json' => '{}']), static fn (): bool => true, 1048576));
		$this->assertFileDoesNotExist($file);
	}

	public function testATarballThatExpandsPastTheBoundIsRefusedThoughItsBodyFits(): void {
		$body = $this->tarball(['big.json' => str_repeat('0', 200000)]);
		$this->assertLessThan(20000, strlen($body));

		$this->assertNull((new GitHubArchiveExtractor())->extract($body, static fn (): bool => true, 20000));
		$this->assertSame(['big.json' => str_repeat('0', 200000)], (new GitHubArchiveExtractor())->extract($body, static fn (): bool => true, 300000));
	}

	public function testAnEmptyOrOversizedBodyIsRefusedBeforeAnyTemporaryPathIsAskedFor(): void {
		$manager = $this->createMock(ITempManager::class);
		$manager->expects($this->never())->method('getTemporaryFile');
		$manager->expects($this->never())->method('getTemporaryFolder');
		$extractor = new GitHubArchiveExtractor($manager);

		$this->assertNull($extractor->extract('', static fn (string $path): bool => true, 1048576));
		$this->assertNull($extractor->extract(str_repeat('x', 11), static fn (string $path): bool => true, 10));
	}

	public function testATarballWithoutASingleRootFolderExtractsNothing(): void {
		$tar  = $this->scratch . '/two-roots.tar';
		$phar = new PharData($tar);
		$phar->addFromString('one/a.json', '{}');
		$phar->addFromString('two/b.json', '{}');
		unset($phar);
		$bytes = (string) file_get_contents($tar);
		unlink($tar);

		$file   = $this->scratch . '/archive.tar.gz';
		$folder = $this->scratch . '/extract';
		mkdir($folder, 0700);
		$extractor = new GitHubArchiveExtractor($this->tempManager($file, $folder));

		$this->assertNull($extractor->extract($bytes, static fn (string $path): bool => true, 1048576));
		$this->assertFileDoesNotExist($file);
		$this->assertDirectoryDoesNotExist($folder);
	}

	public function testAnUnreadableTarballExtractsNothingAndLeavesNoPaths(): void {
		$file   = $this->scratch . '/archive.tar.gz';
		$folder = $this->scratch . '/extract';
		mkdir($folder, 0700);
		$extractor = new GitHubArchiveExtractor($this->tempManager($file, $folder));

		$this->assertNull($extractor->extract('not a tarball', static fn (string $path): bool => true, 1048576));
		$this->assertFileDoesNotExist($file);
		$this->assertDirectoryDoesNotExist($folder);
	}
}
