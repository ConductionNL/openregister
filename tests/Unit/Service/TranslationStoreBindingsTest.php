<?php

/**
 * The translation store's bindings follow their rows: Core binds them in CoreServiceBindings.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\AppInfo\Application;
use OCA\OpenRegister\Kernel\Contracts\Core\RequestLanguagesInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SourceLanguagesInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TranslationProjectionInterface;
use OCA\OpenRegister\Service\ContractBindings;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\LanguageService;
use OCA\OpenRegister\Service\LanguageServiceInterface;
use OCA\OpenRegister\Service\PlatformServiceBindings;
use OCA\OpenRegister\Service\TranslationProjectionService;
use OCA\OpenRegister\Service\TranslationProjectionServiceInterface;
use OCA\OpenRegister\Service\TranslationStatusService;
use OCA\OpenRegister\Service\TranslationStatusServiceInterface;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The translation store and language negotiation count to Core, so Core binds them.
 */
final class TranslationStoreBindingsTest extends TestCase {

	/**
	 * Every id a caller resolves the request-scoped language service by.
	 *
	 * @var list<class-string>
	 */
	private const LANGUAGE_IDS = [
		LanguageService::class,
		LanguageServiceInterface::class,
		RequestLanguagesInterface::class,
	];

	/**
	 * The translation bindings Core owns, and the class each resolves to.
	 *
	 * @return array<class-string, class-string>
	 */
	private static function translationBindings(): array {
		return [
			LanguageServiceInterface::class => LanguageService::class,
			RequestLanguagesInterface::class => LanguageService::class,
			TranslationStatusServiceInterface::class => TranslationStatusService::class,
			TranslationProjectionServiceInterface::class => TranslationProjectionService::class,
			TranslationProjectionInterface::class => TranslationProjectionService::class,
			SourceLanguagesInterface::class => TranslationProjectionService::class,
		];
	}//end translationBindings()

	/**
	 * Core's map holds every translation binding, and the Platform and Configuration maps none.
	 *
	 * @return void
	 */
	public function testCoreBindsTheTranslationStore(): void {
		$context = new RecordingRegistrationContext();
		ContractBindings::register(context: $context);
		$contract = array_column($context->aliases, 'target', 'alias');

		foreach (self::translationBindings() as $interface => $class) {
			$this->assertSame($class, CoreServiceBindings::BINDINGS[$interface] ?? null, $interface . ' is bound by Core');
			$this->assertArrayNotHasKey($interface, PlatformServiceBindings::BINDINGS);
			$this->assertArrayNotHasKey($interface, $contract);
		}
	}//end testCoreBindsTheTranslationStore()

	/**
	 * The projection port is Core's, and the service interface is that port and nothing more.
	 *
	 * @return void
	 */
	public function testTheProjectionPortIsCores(): void {
		$interface = new ReflectionClass(TranslationProjectionServiceInterface::class);

		$this->assertSame([TranslationProjectionInterface::class], $interface->getInterfaceNames());
		$this->assertSame(['project', 'purge'], get_class_methods(TranslationProjectionInterface::class));
		$this->assertSame(['project', 'purge'], get_class_methods(TranslationProjectionServiceInterface::class));
		$this->assertFileDoesNotExist(__DIR__ . '/../../../lib/Kernel/Contracts/Processes/TranslationProjectionInterface.php');
		$this->assertTrue(is_subclass_of(TranslationProjectionService::class, TranslationProjectionServiceInterface::class));
		$this->assertTrue(is_subclass_of(TranslationProjectionService::class, SourceLanguagesInterface::class));
	}//end testTheProjectionPortIsCores()

	/**
	 * The app registers LanguageService once, by its class name (fleet apps resolve it so), and
	 * every other language id is an alias of that name, so all of them resolve to one instance.
	 *
	 * @return void
	 */
	public function testEveryLanguageIdResolvesToOneInstance(): void {
		$context = new RecordingRegistrationContext();
		(new ReflectionClass(Application::class))->newInstanceWithoutConstructor()->register($context);

		$this->assertSame(1, count(array_keys($context->services, LanguageService::class, true)));
		$aliases = [];
		foreach ($context->aliases as $alias) {
			$aliases[$alias['alias']][] = $alias['target'];
		}

		foreach (self::LANGUAGE_IDS as $id) {
			if ($id !== LanguageService::class) {
				$this->assertSame([LanguageService::class], $aliases[$id] ?? [], $id . ' is aliased once, to LanguageService');
				$this->assertNotContains($id, $context->services, $id . ' has no factory of its own');
			}
		}

		// Resolve the way a shared-service container does: an alias follows to its target, a
		// registered factory runs once and its instance is reused.
		$instances = [];
		$resolve   = static function (string $id) use (&$resolve, &$instances, $aliases, $context): object {
			if (isset($aliases[$id]) === true) {
				return $resolve($aliases[$id][0]);
			}

			$instances[$id] ??= ($context->factories[$id])(null);
			return $instances[$id];
		};

		$first = $resolve(LanguageService::class);
		$this->assertInstanceOf(LanguageService::class, $first);
		foreach (self::LANGUAGE_IDS as $id) {
			$this->assertSame($first, $resolve($id), $id . ' resolves to the one LanguageService');
		}
	}//end testEveryLanguageIdResolvesToOneInstance()
}//end class
