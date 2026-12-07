<?php

/**
 * The federated-config API base: GitHub unless an administrator names a usable other one.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Config
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/federated-store-api-base/specs/federated-config-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Config;

use OCA\OpenRegister\Service\Config\GitHubApiBase;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(GitHubApiBase::class)]
final class GitHubApiBaseTest extends TestCase {

	public function testWithoutAppConfigOrSettingTheBaseIsGitHub(): void {
		self::assertSame('https://api.github.com', (new GitHubApiBase())->url());

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->expects(self::once())->method('getValueString')
			->with('openregister', 'federated_config_api_base', '')
			->willReturn('');
		self::assertSame('https://api.github.com', (new GitHubApiBase(appConfig: $appConfig))->url());
	}

	public function testAConfiguredBaseIsUsedWithoutItsTrailingSlash(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn(' http://store-fixtures.test:8089/api/ ');

		self::assertSame('http://store-fixtures.test:8089/api', (new GitHubApiBase(appConfig: $appConfig))->url());
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function unusableBases(): array {
		return [
			'no scheme' => ['store-fixtures.test'],
			'file scheme' => ['file:///etc/passwd'],
			'ftp scheme' => ['ftp://store-fixtures.test'],
			'no host' => ['http:///api'],
			'query' => ['https://ghe.example/api?x=1'],
			'fragment' => ['https://ghe.example/api#x'],
			'credentials' => ['https://user:pass@ghe.example/api'],
			'not a url' => ['http://'],
		];
	}

	#[DataProvider('unusableBases')]
	public function testAnUnusableBaseFallsBackToGitHub(string $value): void {
		self::assertSame(GitHubApiBase::DEFAULT, GitHubApiBase::normalise(value: $value));
	}

	public function testAGitHubEnterpriseBaseIsKept(): void {
		self::assertSame('https://ghe.example/api/v3', GitHubApiBase::normalise(value: 'https://ghe.example/api/v3/'));
	}
}
