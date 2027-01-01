<?php

/**
 * LeanPreflightTest: when the minimal boot may run (ADR-015 step 2).
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Middleware\Support
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Middleware\Support;

use OCA\OpenRegister\Middleware\Support\LeanPreflight;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Middleware\Support\LeanPreflight::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class LeanPreflightTest extends TestCase {

	private const BASE = "<?php\nclass OC {\n\tpublic static function init(): void {\n\t}\n}\n\nOC::init();\n";

	private const VERSION = [34, 0, 7, 2];

	/**
	 * A config the minimal boot accepts.
	 *
	 * @return array<string, mixed> The config.
	 */
	private static function config(): array {
		return [
			LeanPreflight::SYSTEM_FLAG => true,
			'installed'           => true,
			'maintenance'         => false,
			'version'             => '34.0.7.2',
			'trusted_domains'     => ['localhost', 'Registers.Example.NL'],
		];
	}//end config()

	/**
	 * The accepted case: flag on, installed, same version, literally trusted host, known base.php.
	 *
	 * @return void
	 */
	public function testPreflightAcceptsAKnownInstance(): void {
		$this->assertNull(
			LeanPreflight::reason(request: ['config' => self::config(), 'ocVersion' => self::VERSION, 'host' => 'registers.example.nl', 'baseSource' => self::BASE])
		);
	}//end testPreflightAcceptsAKnownInstance()

	/**
	 * Every condition that sends a read to the normal boot.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: array<int, int>, 2: string, 3: string, 4: string}>
	 */
	public static function refusals(): array {
		$base = self::config();
		return [
			'flag absent'       => [array_diff_key($base, [LeanPreflight::SYSTEM_FLAG => 1]), self::VERSION, 'localhost', self::BASE, 'lean_boot off'],
			'flag not true'     => [[LeanPreflight::SYSTEM_FLAG => 'yes'] + $base, self::VERSION, 'localhost', self::BASE, 'lean_boot off'],
			'not installed'     => [['installed' => false] + $base, self::VERSION, 'localhost', self::BASE, 'not installed or in maintenance'],
			'maintenance'       => [['maintenance' => true] + $base, self::VERSION, 'localhost', self::BASE, 'not installed or in maintenance'],
			'other major'       => [['version' => '35.0.0.1'] + $base, [35, 0, 0, 1], 'localhost', self::BASE, 'unsupported Nextcloud version'],
			'upgrade pending'   => [['version' => '34.0.6.1'] + $base, self::VERSION, 'localhost', self::BASE, 'core upgrade pending'],
			'untrusted host'    => [$base, self::VERSION, 'evil.example', self::BASE, 'host not literally trusted'],
			'no host'           => [$base, self::VERSION, '', self::BASE, 'host not literally trusted'],
			'wildcard only'     => [['trusted_domains' => ['*.example.nl']] + $base, self::VERSION, 'a.example.nl', self::BASE, 'host not literally trusted'],
			'overwritehost'     => [['overwritehost' => 'proxy.example'] + $base, self::VERSION, 'localhost', self::BASE, 'host not literally trusted'],
			'trusted proxies'   => [['trusted_proxies' => ['10.0.0.1']] + $base, self::VERSION, 'localhost', self::BASE, 'host not literally trusted'],
			'base.php changed'  => [$base, self::VERSION, 'localhost', self::BASE . "echo 1;\n", 'unexpected base.php'],
			'init called twice' => [$base, self::VERSION, 'localhost', "<?php\nOC::init();\nOC::init();\n", 'unexpected base.php'],
		];
	}//end refusals()

	/**
	 * A read that asks to extend into related objects takes the normal boot; other parameters do not.
	 *
	 * @return void
	 */
	public function testExtendTakesTheNormalBoot(): void {
		foreach (['_extend=owner', '_extend[]=owner&_limit=2', 'extend=owner', '_limit=5&_extend=a,b'] as $query) {
			$this->assertSame(
				'extend asked',
				LeanPreflight::reason(request: ['config' => self::config(), 'ocVersion' => self::VERSION, 'host' => 'localhost', 'baseSource' => self::BASE, 'query' => $query]),
				$query
			);
		}

		foreach (['', '_limit=5&_page=2', '_search=extend', '_order[n]=desc'] as $query) {
			$this->assertNull(
				LeanPreflight::reason(request: ['config' => self::config(), 'ocVersion' => self::VERSION, 'host' => 'localhost', 'baseSource' => self::BASE, 'query' => $query]),
				$query
			);
		}
	}//end testExtendTakesTheNormalBoot()

	/**
	 * Each refusal names its reason.
	 *
	 * @param array<string, mixed> $config  The system config.
	 * @param array<int, int>      $version The core version.
	 * @param string               $host    The requested host.
	 * @param string               $base    The base.php source.
	 * @param string               $reason  The expected reason.
	 *
	 * @return void
	 */
	#[DataProvider('refusals')]
	public function testPreflightRefuses(array $config, array $version, string $host, string $base, string $reason): void {
		$this->assertSame($reason, LeanPreflight::reason(request: ['config' => $config, 'ocVersion' => $version, 'host' => $host, 'baseSource' => $base]));
	}//end testPreflightRefuses()

	/**
	 * The config is read like OC\Config: config.php first, then *.config.php overriding it.
	 *
	 * @return void
	 */
	public function testReadConfigMergesExtraConfigFiles(): void {
		$dir = sys_get_temp_dir() . '/or-lean-boot-' . bin2hex(random_bytes(4)) . '/';
		mkdir($dir);
		file_put_contents($dir . 'config.php', "<?php\n\$CONFIG = ['installed' => true, 'version' => '34.0.0.0'];\n");
		file_put_contents($dir . 'lean.config.php', "<?php\n\$CONFIG = ['version' => '34.0.7.2', '" . LeanPreflight::SYSTEM_FLAG . "' => true];\n");

		try {
			$config = LeanPreflight::readConfig(configDir: $dir);
		} finally {
			array_map('unlink', (array)glob($dir . '*.php'));
			rmdir($dir);
		}

		$this->assertSame(['installed' => true, 'version' => '34.0.7.2', LeanPreflight::SYSTEM_FLAG => true], $config);
		$this->assertSame([], LeanPreflight::readConfig(configDir: $dir));
	}//end testReadConfigMergesExtraConfigFiles()

	/**
	 * A host is trusted only through a trusted_domains list; any other shape trusts nothing.
	 *
	 * @return void
	 */
	public function testTrustedHostNeedsADomainList(): void {
		$this->assertTrue(LeanPreflight::trustedHost(config: ['trusted_domains' => ['Example.org']], host: 'example.ORG'));
		$this->assertFalse(LeanPreflight::trustedHost(config: ['trusted_domains' => 'example.org'], host: 'example.org'));
		$this->assertFalse(LeanPreflight::trustedHost(config: [], host: 'example.org'));
	}//end testTrustedHostNeedsADomainList()

	/**
	 * A config file that defines no $CONFIG array adds nothing; the files beside it still count.
	 *
	 * @return void
	 */
	public function testReadConfigIgnoresAFileWithoutAConfigArray(): void {
		$dir = sys_get_temp_dir() . '/or-lean-boot-' . bin2hex(random_bytes(4)) . '/';
		mkdir($dir);
		file_put_contents($dir . 'config.php', "<?php\n\$CONFIG = 'not an array';\n");
		file_put_contents($dir . 'extra.config.php', "<?php\n\$CONFIG = ['installed' => true];\n");

		try {
			$config = LeanPreflight::readConfig(configDir: $dir);
		} finally {
			array_map('unlink', (array)glob($dir . '*.php'));
			rmdir($dir);
		}

		$this->assertSame(['installed' => true], $config);
	}//end testReadConfigIgnoresAFileWithoutAConfigArray()

	/**
	 * Drop the glob override a test set.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * A failing glob still reads config.php; only the extra *.config.php files are skipped.
	 *
	 * @return void
	 */
	public function testReadConfigSurvivesAFailingGlob(): void {
		$dir = sys_get_temp_dir() . '/or-lean-boot-' . bin2hex(random_bytes(4)) . '/';
		mkdir($dir);
		file_put_contents($dir . 'config.php', "<?php\n\$CONFIG = ['installed' => true];\n");
		file_put_contents($dir . 'extra.config.php', "<?php\n\$CONFIG = ['version' => '34.0.7.2'];\n");

		try {
			FunctionShadow::override('glob', static fn (): bool => false);
			$config = LeanPreflight::readConfig(configDir: $dir);
		} finally {
			FunctionShadow::reset();
			array_map('unlink', (array)glob($dir . '*.php'));
			rmdir($dir);
		}

		$this->assertSame(['installed' => true], $config);
	}//end testReadConfigSurvivesAFailingGlob()
	/**
	 * A config file that needs Nextcloud loaded (the official image's apps.config.php reads OC::$SERVERROOT)
	 * is not fatal: the config is marked unreadable and the read takes the normal boot.
	 *
	 * @return void
	 */
	public function testConfigThatNeedsNextcloudTakesTheNormalBoot(): void {
		$dir = sys_get_temp_dir() . '/or-lean-boot-' . bin2hex(random_bytes(4)) . '/';
		mkdir($dir);
		$config = self::config();
		file_put_contents($dir . 'config.php', "<?php\n\$CONFIG = " . var_export($config, true) . ";\n");
		file_put_contents($dir . 'apps.config.php', "<?php\n\$CONFIG = ['apps_paths' => [['path' => \\OCA\\NoSuchApp\\Root::\$PATH . '/apps']]];\n");

		try {
			$read = LeanPreflight::readConfig(configDir: $dir);
		} finally {
			array_map('unlink', (array)glob($dir . '*.php'));
			rmdir($dir);
		}

		$this->assertSame('apps.config.php', $read[LeanPreflight::CONFIG_UNREADABLE] ?? null);
		$this->assertTrue($read['installed'] ?? false);
		$this->assertSame(
			'config needs Nextcloud loaded',
			LeanPreflight::reason(request: ['config' => $read, 'ocVersion' => self::VERSION, 'host' => 'registers.example.nl', 'baseSource' => self::BASE])
		);
	}//end testConfigThatNeedsNextcloudTakesTheNormalBoot()

	/**
	 * A file the plain read fails on gets the caller's second reading; when that gives nothing it stays unreadable.
	 *
	 * @return void
	 */
	public function testReadConfigGivesAFailingFileASecondChance(): void {
		$dir = sys_get_temp_dir() . '/or-lean-boot-' . bin2hex(random_bytes(4)) . '/';
		mkdir($dir);
		file_put_contents($dir . 'config.php', "<?php\n\$CONFIG = ['installed' => true];\n");
		file_put_contents($dir . 'apps.config.php', "<?php\n\$CONFIG = ['x' => \\OCA\\NoSuchApp\\Root::\$PATH];\n");
		$seen = [];

		try {
			$read = LeanPreflight::readConfig(
				configDir: $dir,
				unreadable: static function (string $file, array $config) use (&$seen): ?array {
					$seen[] = [basename($file), $config];
					return ['apps_paths' => []];
				}
			);
			$refused = LeanPreflight::readConfig(configDir: $dir, unreadable: static fn (): ?array => null);
			$thrown  = LeanPreflight::readConfig(
				configDir: $dir,
				unreadable: static function (): ?array {
					throw new \RuntimeException('no');
				}
			);
		} finally {
			array_map('unlink', (array)glob($dir . '*.php'));
			rmdir($dir);
		}

		$this->assertSame(['installed' => true, 'apps_paths' => []], $read);
		$this->assertSame([['apps.config.php', ['installed' => true]]], $seen);
		$this->assertSame('apps.config.php', $refused[LeanPreflight::CONFIG_UNREADABLE] ?? null);
		$this->assertSame('apps.config.php', $thrown[LeanPreflight::CONFIG_UNREADABLE] ?? null);
	}//end testReadConfigGivesAFailingFileASecondChance()
}//end class
