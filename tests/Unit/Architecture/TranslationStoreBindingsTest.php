<?php

/**
 * The translation store counts to Core, so Core's own map binds it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\Kernel\Contracts\Core\RequestLanguagesInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SourceLanguagesInterface;
use OCA\OpenRegister\Service\ContractBindings;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\LanguageService;
use OCA\OpenRegister\Kernel\Contracts\Core\LanguageServiceInterface;
use OCA\OpenRegister\Service\PlatformServiceBindings;
use OCA\OpenRegister\Service\PlatformServiceRegistrar;
use OCA\OpenRegister\Service\ServiceRegistrar;
use OCA\OpenRegister\Kernel\Contracts\Core\TranslationProjectionInterface;
use OCA\OpenRegister\Service\TranslationProjectionService;
use OCA\OpenRegister\Kernel\Contracts\Core\TranslationProjectionServiceInterface;
use OCA\OpenRegister\Service\TranslationStatusService;
use OCA\OpenRegister\Kernel\Contracts\Core\TranslationStatusServiceInterface;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Configuration design CF2 (A1, W2, W3): the bindings follow the rows into Core's map.
 */
final class TranslationStoreBindingsTest extends TestCase {

	/**
	 * Every translation-store interface and the Core class it is bound to.
	 *
	 * @return array<string, array{class-string, class-string}>
	 */
	public static function bindings(): array {
		return [
			'language service'   => [LanguageServiceInterface::class, LanguageService::class],
			'request languages'  => [RequestLanguagesInterface::class, LanguageService::class],
			'projection'         => [TranslationProjectionServiceInterface::class, TranslationProjectionService::class],
			'projection port'    => [TranslationProjectionInterface::class, TranslationProjectionService::class],
			'source languages'   => [SourceLanguagesInterface::class, TranslationProjectionService::class],
			'translation status' => [TranslationStatusServiceInterface::class, TranslationStatusService::class],
		];
	}

	#[DataProvider('bindings')]
	public function testCoreBindsTheInterface(string $contract, string $class): void {
		$this->assertSame($class, CoreServiceBindings::BINDINGS[$contract] ?? null);
	}

	#[DataProvider('bindings')]
	public function testNoOtherAreaMapBindsTheInterface(string $contract, string $class): void {
		$this->assertArrayNotHasKey($contract, PlatformServiceBindings::BINDINGS);
		$this->assertArrayNotHasKey($contract, ContractBindings::bindings());
	}

	public function testEveryLanguageIdResolvesToTheOneSharedLanguageService(): void {
		$context = new RecordingRegistrationContext();
		ServiceRegistrar::register(context: $context);
		PlatformServiceRegistrar::register(context: $context);
		ContractBindings::register(context: $context);

		$aliases = [];
		foreach ($context->aliases as $alias) {
			$this->assertArrayNotHasKey($alias['alias'], $aliases, 'bound twice: ' . $alias['alias']);
			$aliases[$alias['alias']] = $alias['target'];
		}

		// The singleton stays registered under its class name: fleet apps resolve it by that name.
		$this->assertSame(1, count(array_keys($context->services, LanguageService::class, true)));
		$this->assertArrayNotHasKey(LanguageService::class, $aliases);
		foreach ([LanguageServiceInterface::class, RequestLanguagesInterface::class] as $id) {
			$this->assertSame(LanguageService::class, $aliases[$id] ?? null, $id);
		}
	}

	public function testProcessesReachesTheProjectionThroughItsKernelPort(): void {
		$this->assertSame(
			[TranslationProjectionInterface::class => TranslationProjectionInterface::class],
			class_implements(TranslationProjectionServiceInterface::class)
		);
		$this->assertSame(['project', 'purge'], get_class_methods(TranslationProjectionServiceInterface::class));
		foreach (['lib/Listener/TranslationProjectionListener.php', 'lib/BackgroundJob/TranslationProjectionJob.php'] as $file) {
			$source = (string) file_get_contents(__DIR__ . '/../../../' . $file);
			$this->assertStringNotContainsString('TranslationProjectionServiceInterface', $source, $file);
		}
	}
}
