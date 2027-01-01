<?php

/**
 * Who still points at a credential: app config values and the listeners of CredentialReferencesEvent (#2706).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-a-credential-that-is-still-referenced-is-not-deleted
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Event\CredentialReferencesEvent;
use OCA\OpenRegister\Service\Credential\CredentialReferences;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Config values holding the id count, array values included; a listener's reference counts; nothing else does.
 */
final class CredentialReferencesTest extends TestCase {

	/**
	 * A finder over the given config, with a listener that adds the given references.
	 *
	 * @param array<string, array<string, mixed>> $config    App id => key => value.
	 * @param array<int, array<int, string>>      $listened  Arguments for addReference().
	 *
	 * @return CredentialReferences
	 */
	private function finder(array $config, array $listened = []): CredentialReferences {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getApps')->willReturn(array_keys($config));
		$appConfig->method('getAllValues')->willReturnCallback(static fn (string $app): array => $config[$app] ?? []);
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			static function (object $event) use ($listened): void {
				if ($event instanceof CredentialReferencesEvent) {
					foreach ($listened as $args) {
						$event->addReference(...$args);
					}
				}
			}
		);

		return new CredentialReferences($appConfig, $dispatcher, new NullLogger());
	}//end finder()

	public function testNothingPointsAtAnUnusedCredential(): void {
		self::assertSame([], $this->finder(['hermiq' => ['llm.credentialId' => 'other-uuid']])->of(credentialId: 'cred-uuid'));
	}//end testNothingPointsAtAnUnusedCredential()

	public function testAConfigValueHoldingTheIdIsAReference(): void {
		$found = $this->finder(['hermiq' => ['llm.anthropicConfig' => ['credentialId' => 'cred-uuid'], 'other' => 'x']])->of(credentialId: 'cred-uuid');

		self::assertSame([['app' => 'hermiq', 'location' => 'config:llm.anthropicConfig', 'label' => '']], $found);
	}//end testAConfigValueHoldingTheIdIsAReference()

	public function testAListenerAddsItsOwnReference(): void {
		$found = $this->finder([], [['dossiq', 'object:42', 'Mail account']])->of(credentialId: 'cred-uuid');

		self::assertSame([['app' => 'dossiq', 'location' => 'object:42', 'label' => 'Mail account']], $found);
	}//end testAListenerAddsItsOwnReference()

	public function testAnEmptyIdFindsNothing(): void {
		self::assertSame([], $this->finder(['hermiq' => ['k' => '']])->of(credentialId: ' '));
	}//end testAnEmptyIdFindsNothing()
}//end class
