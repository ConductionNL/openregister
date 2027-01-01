<?php

/**
 * Unit tests for AppHostSettingsAudit
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\AppHost\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\AppHost\Service;

use OCA\OpenRegister\AppHost\Service\AppHostSettingsAudit;
use OCA\OpenRegister\AppHost\Service\AppHostSettingsServices;
use OCA\OpenRegister\Service\Rbac\SettingsImport;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The hand-off of settings changes and imports to the settings-change auditor.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md
 */
#[CoversClass(AppHostSettingsAudit::class)]
#[UsesClass(AppHostSettingsServices::class)]
#[UsesClass(SettingsImport::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class AppHostSettingsAuditTest extends TestCase {

	/**
	 * Warnings the logger received.
	 *
	 * @var array<int, string>
	 */
	private array $warnings = [];

	public function testAnUpdateIsHandedOverWithTheSecretKeysTheCallbackGives(): void {
		$auditor = new class {
			/**
			 * @var array<int, mixed>
			 */
			public array $calls = [];

			public function recordUpdate(string $app, array $before, array $after, array $secrets): void {
				$this->calls[] = [$app, $before, $after, $secrets];
			}
		};
		$seen    = [];

		$this->audit(auditor: $auditor)->update(
			change: ['before' => ['a' => 1], 'after' => ['a' => 2, 'b' => 3]],
			secretKeys: function (object $given, array $changedKeys) use ($auditor, &$seen): array {
				$seen = [$given === $auditor, $changedKeys];
				return ['b'];
			}
		);

		$this->assertSame([true, ['a', 'b']], $seen);
		$this->assertSame([['myapp', ['a' => 1], ['a' => 2, 'b' => 3], ['b']]], $auditor->calls);
		$this->assertSame([], $this->warnings);
	}

	public function testAnUpdateWithoutAnAuditorIsAWarningNotAnError(): void {
		$this->audit(auditor: null)->update(change: ['before' => [], 'after' => ['a' => 1]], secretKeys: static fn (): array => []);

		$this->assertSame(['[AppHost:myapp] Settings change was stored but not audited: no auditor'], $this->warnings);
	}

	public function testAnAuditorWithoutRecordUpdateIsSkippedSilently(): void {
		$this->audit(auditor: new \stdClass())->update(
			change: ['before' => [], 'after' => ['a' => 1]],
			secretKeys: function (): array {
				$this->fail('The secret keys are not needed when nothing is recorded.');
			}
		);

		$this->assertSame([], $this->warnings);
	}

	public function testAnImportIsHandedOverWithTheCountAndTheForceFlag(): void {
		$auditor = new class {
			/**
			 * @var array<int, mixed>
			 */
			public array $calls = [];

			public function recordImport(string $app, object $import): void {
				$this->calls[] = [$app, $import];
			}
		};

		$this->audit(auditor: $auditor)->import(keysOverwritten: static fn (): int => 2, forced: true);

		$this->assertCount(1, $auditor->calls);
		$this->assertSame('myapp', $auditor->calls[0][0]);
		$this->assertInstanceOf(SettingsImport::class, $auditor->calls[0][1]);
		$this->assertTrue($auditor->calls[0][1]->forced);
		$this->assertSame(2, $auditor->calls[0][1]->keysOverwritten);
		$this->assertSame([], $this->warnings);
	}

	public function testACountThatThrowsIsAWarningAndNothingIsRecorded(): void {
		$auditor = new class {
			/**
			 * How often an import was recorded.
			 *
			 * @var integer
			 */
			public int $calls = 0;

			public function recordImport(string $app, object $import): void {
				$this->calls++;
			}
		};

		$this->audit(auditor: $auditor)->import(
			keysOverwritten: static function (): int {
				throw new RuntimeException('settings unreadable');
			},
			forced: false
		);

		$this->assertSame(0, $auditor->calls);
		$this->assertSame(['[AppHost:myapp] Configuration import was stored but not audited: settings unreadable'], $this->warnings);
	}

	public function testOnlyKeysThatHeldADifferentValueCountAsOverwritten(): void {
		$count = $this->audit(auditor: null)->overwrittenKeyCount(
			keys: ['same', 'changed', 'new', 'empty', 'asText', 'list', 'unmanaged'],
			change: [
				'before' => ['same' => 'x', 'changed' => 'x', 'empty' => '', 'asText' => 1, 'list' => ['a'], 'other' => 'x'],
				'after'  => ['same' => 'x', 'changed' => 'y', 'new' => 'z', 'empty' => 'z', 'asText' => '1', 'list' => ['b'], 'other' => 'y'],
			]
		);

		// `changed` and `list` differ; a new key, a formerly empty key, "1" over 1 and an unmanaged key do not count.
		$this->assertSame(2, $count);
	}

	/**
	 * The hand-off for app `myapp`, whose container gives $auditor (null throws).
	 *
	 * @param object|null $auditor The auditor.
	 *
	 * @return AppHostSettingsAudit
	 */
	private function audit(?object $auditor): AppHostSettingsAudit {
		$container = $this->createMock(ContainerInterface::class);
		if ($auditor === null) {
			$container->method('get')->willThrowException(new RuntimeException('no auditor'));
		} else {
			$container->method('get')->willReturn($auditor);
		}

		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(function (string|\Stringable $message): void {
			$this->warnings[] = (string)$message;
		});

		$services = new AppHostSettingsServices(
			appConfig: $this->createMock(IAppConfig::class),
			appManager: $this->createMock(IAppManager::class),
			container: $container,
			logger: $logger
		);

		return $services->settingsAudit(appId: 'myapp');
	}
}//end class
