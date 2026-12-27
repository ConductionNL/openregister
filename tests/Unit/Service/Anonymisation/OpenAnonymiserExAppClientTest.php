<?php

/**
 * Which OpenAnonymiser ExApp the client talks to, and when it does not ask at all.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Anonymisation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

use OCA\OpenRegister\Service\Anonymisation\AnonymiserCall;
use OCA\OpenRegister\Service\Anonymisation\OpenAnonymiserExAppClient;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(OpenAnonymiserExAppClient::class)]
#[UsesClass(AnonymiserCall::class)]
class OpenAnonymiserExAppClientTest extends TestCase {

	/**
	 * Enabled apps, and the ExApp id the client resolves for them.
	 *
	 * @return array<string, array{0: list<string>, 1: string|null}>
	 */
	public static function enabledApps(): array {
		return [
			'no appapi, both variants' => [['openanonymiser', 'openanonymiser_light'], null],
			'appapi, both variants'    => [['app_api', 'openanonymiser', 'openanonymiser_light'], 'openanonymiser'],
			'appapi, light only'       => [['app_api', 'openanonymiser_light'], 'openanonymiser_light'],
			'appapi, no variant'       => [['app_api'], null],
		];
	}//end enabledApps()

	/**
	 * The full variant wins over the light one, and nothing resolves without AppAPI.
	 *
	 * @param list<string> $enabled  The enabled app ids.
	 * @param string|null  $expected The resolved ExApp id.
	 *
	 * @return void
	 */
	#[DataProvider('enabledApps')]
	public function testTheActiveExAppIsResolved(array $enabled, ?string $expected): void {
		$client = new OpenAnonymiserExAppClient(
			appManager: $this->appManager(enabled: $enabled),
			logger: $this->createMock(LoggerInterface::class)
		);

		$this->assertSame($expected, $client->activeId());
	}//end testTheActiveExAppIsResolved()

	/**
	 * Without an active ExApp the client answers null and logs nothing.
	 *
	 * @return void
	 */
	public function testWithoutAnActiveExAppNothingIsAsked(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');
		$logger->expects($this->never())->method('error');

		$client = new OpenAnonymiserExAppClient(appManager: $this->appManager(enabled: ['app_api']), logger: $logger);

		$this->assertNull($client->request(call: new AnonymiserCall(route: '/analyze', params: [], method: 'POST')));
	}//end testWithoutAnActiveExAppNothingIsAsked()

	/**
	 * An app manager with exactly these apps enabled.
	 *
	 * @param list<string> $enabled The enabled app ids.
	 *
	 * @return IAppManager
	 */
	private function appManager(array $enabled): IAppManager {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isEnabledForUser')->willReturnCallback(
			static fn (string $appId): bool => in_array($appId, $enabled, true)
		);

		return $appManager;
	}//end appManager()
}//end class
