<?php

/**
 * Which OpenAnonymiser ExApp AppAPI offers, why none is usable, and that no
 * request goes out without one.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/app-connections/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

use OCA\OpenRegister\Service\Anonymisation\AnonymiserCall;
use OCA\OpenRegister\Service\Anonymisation\OpenAnonymiserExApp;
use OCA\OpenRegister\Service\Anonymisation\ProbeResult;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;

#[CoversClass(OpenAnonymiserExApp::class)]
#[UsesClass(AnonymiserCall::class)]
final class OpenAnonymiserExAppTest extends TestCase {

	/**
	 * The log lines, as "level message".
	 *
	 * @var list<string>
	 */
	private array $logged = [];

	/**
	 * The ExApp over an app manager with these apps enabled and installed.
	 *
	 * @param list<string> $enabled   The enabled app ids.
	 * @param list<string> $installed The installed app ids.
	 *
	 * @return OpenAnonymiserExApp
	 */
	private function exApp(array $enabled, array $installed = []): OpenAnonymiserExApp {
		$apps = $this->createMock(IAppManager::class);
		$apps->method('isEnabledForUser')->willReturnCallback(
			static fn (string $app): bool => in_array($app, $enabled, true)
		);
		$apps->method('isInstalled')->willReturnCallback(
			static fn (string $app): bool => in_array($app, $installed, true)
		);

		$this->logged = [];
		$logged       = &$this->logged;
		$logger       = new class($logged) extends AbstractLogger {
			/**
			 * @param list<string> $lines Where the lines go.
			 */
			public function __construct(private array &$lines) {
			}

			/**
			 * @param mixed              $level   The level.
			 * @param string|\Stringable $message The message.
			 * @param array<mixed>       $context Unused.
			 */
			public function log($level, string|\Stringable $message, array $context = []): void {
				$this->lines[] = $level . ' ' . $message;
			}
		};

		return new OpenAnonymiserExApp(appManager: $apps, logger: $logger);
	}//end exApp()

	/**
	 * Why no ExApp is usable, for each state of AppAPI and the two variants.
	 *
	 * @return array<string, array{list<string>, list<string>, string|null}>
	 */
	public static function absenceCases(): array {
		return [
			'no AppAPI, even with the ExApp enabled' => [['openanonymiser'], ['openanonymiser'], ProbeResult::ERROR_APPAPI_MISSING],
			'AppAPI, no variant installed'           => [['app_api'], [], ProbeResult::ERROR_EXAPP_NOT_INSTALLED],
			'AppAPI, full installed and disabled'    => [['app_api'], ['openanonymiser'], ProbeResult::ERROR_EXAPP_DISABLED],
			'AppAPI, light installed and disabled'   => [['app_api'], ['openanonymiser_light'], ProbeResult::ERROR_EXAPP_DISABLED],
			'AppAPI and the full variant'            => [['app_api', 'openanonymiser'], ['openanonymiser'], null],
			'AppAPI and the light variant'           => [['app_api', 'openanonymiser_light'], ['openanonymiser_light'], null],
		];
	}//end absenceCases()

	/**
	 * The error names what is missing, and is null once a variant is enabled.
	 *
	 * @param list<string> $enabled   The enabled app ids.
	 * @param list<string> $installed The installed app ids.
	 * @param string|null  $expected  The error, or null.
	 *
	 * @return void
	 */
	#[DataProvider('absenceCases')]
	public function testAbsenceErrorNamesWhatIsMissing(array $enabled, array $installed, ?string $expected): void {
		$this->assertSame($expected, $this->exApp(enabled: $enabled, installed: $installed)->absenceError());
		$this->assertSame([], $this->logged);
	}//end testAbsenceErrorNamesWhatIsMissing()

	/**
	 * Both variants enabled is usable, and noted at debug level.
	 *
	 * @return void
	 */
	public function testBothVariantsEnabledIsUsableAndNoted(): void {
		$exApp = $this->exApp(enabled: ['app_api', 'openanonymiser', 'openanonymiser_light']);

		$this->assertNull($exApp->absenceError());
		$this->assertSame(
			['debug [AnonymisationBackendService] both OpenAnonymiser variants enabled; using full, light also-detected'],
			$this->logged
		);
	}//end testBothVariantsEnabledIsUsableAndNoted()

	/**
	 * The active app id for each set of enabled apps.
	 *
	 * @return array<string, array{list<string>, string|null}>
	 */
	public static function activeCases(): array {
		return [
			'nothing enabled'            => [[], null],
			'the ExApp without AppAPI'   => [['openanonymiser'], null],
			'AppAPI alone'               => [['app_api'], null],
			'AppAPI and light'           => [['app_api', 'openanonymiser_light'], 'openanonymiser_light'],
			'AppAPI and full'            => [['app_api', 'openanonymiser'], 'openanonymiser'],
			'AppAPI, full wins on light' => [['app_api', 'openanonymiser_light', 'openanonymiser'], 'openanonymiser'],
		];
	}//end activeCases()

	/**
	 * The full variant wins over the light one, and nothing is active without AppAPI.
	 *
	 * @param list<string> $enabled  The enabled app ids.
	 * @param string|null  $expected The active app id.
	 *
	 * @return void
	 */
	#[DataProvider('activeCases')]
	public function testActiveAppIdPrefersTheFullVariant(array $enabled, ?string $expected): void {
		$this->assertSame($expected, $this->exApp(enabled: $enabled)->activeAppId());
	}//end testActiveAppIdPrefersTheFullVariant()

	/**
	 * Without an active ExApp a request answers null and logs nothing: AppAPI is not asked.
	 *
	 * @return void
	 */
	public function testARequestWithoutAnActiveExAppIsNull(): void {
		$call = new AnonymiserCall(route: '/api/v1/analyze', params: ['text' => 'Jan'], method: 'POST');

		$this->assertNull($this->exApp(enabled: ['app_api'])->request(call: $call));
		$this->assertSame([], $this->logged);
	}//end testARequestWithoutAnActiveExAppIsNull()
}//end class
