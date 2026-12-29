<?php

/**
 * CredentialReferences: an app config that cannot be listed or read.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/credential-broker/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Service\Credential\CredentialReferences;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Credential\CredentialReferences::class)]
#[UsesClass(\OCA\OpenRegister\Event\CredentialReferencesEvent::class)]
class CredentialReferencesConfigFailuresTest extends TestCase {

	private const CREDENTIAL = '6f1c2b8e-0000-4000-8000-000000000001';

	/**
	 * An app list that cannot be read is logged and gives no config references.
	 *
	 * @return void
	 */
	public function testAnUnlistableAppConfigIsLoggedAndGivesNothing(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getApps')->willThrowException(new RuntimeException('db down'));
		$appConfig->expects($this->never())->method('getAllValues');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('[CredentialReferences] Could not list app config', ['error' => 'db down']);

		$references = new CredentialReferences($appConfig, $this->createMock(IEventDispatcher::class), $logger);

		$this->assertSame([], $references->of(self::CREDENTIAL));
	}//end testAnUnlistableAppConfigIsLoggedAndGivesNothing()

	/**
	 * An app whose values cannot be read is skipped; the next app is still searched.
	 *
	 * @return void
	 */
	public function testAnUnreadableAppIsSkippedAndTheNextSearched(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getApps')->willReturn(['broken', 'openconnector']);
		$appConfig->expects($this->exactly(2))->method('getAllValues')->willReturnCallback(
			static function (string $app): array {
				if ($app === 'broken') {
					throw new RuntimeException('corrupt');
				}

				return ['source_auth' => ['credential' => self::CREDENTIAL], 'other' => 'x'];
			}
		);

		$references = new CredentialReferences($appConfig, $this->createMock(IEventDispatcher::class), $this->createMock(LoggerInterface::class));

		$this->assertSame(
			[['app' => 'openconnector', 'location' => 'config:source_auth', 'label' => '']],
			$references->of(self::CREDENTIAL)
		);
	}//end testAnUnreadableAppIsSkippedAndTheNextSearched()
}//end class
