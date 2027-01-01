<?php

/**
 * The C10 classes in lib/Service are reached through their interfaces.
 *
 * Each class listed here was named directly by a lib file in another component
 * (lib/AppHost, lib/Reference, lib/Twig). It now has an interface next to it;
 * outside callers type against and resolve that interface, and ContractBindings
 * aliases it to the class, so every caller still gets the one shared instance.
 * A missing alias is a runtime 500 that no other unit test sees, so this test
 * pins the binding as well as the implementation and the callers.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\Service\AuthenticationService;
use OCA\OpenRegister\Service\AuthenticationTokenFetcherInterface;
use OCA\OpenRegister\Service\ContractBindings;
use OCA\OpenRegister\Service\Integration\IntegrationWiring;
use OCA\OpenRegister\Service\ProcessesServiceBindings;
use OCA\OpenRegister\Service\Credential\DoriathApplicationRegistrar;
use OCA\OpenRegister\Service\Credential\DoriathApplicationRegistrarInterface;
use OCA\OpenRegister\Service\Reference\ObjectPreviewFormatter;
use OCA\OpenRegister\Service\Reference\ObjectPreviewFormatterInterface;
use OCA\OpenRegister\Service\Task\TaskMetricsProvider;
use OCA\OpenRegister\Service\Task\TaskMetricsProviderInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

#[CoversNothing]
final class C10InterfaceBindingsTest extends TestCase {

	/**
	 * The app's lib directory.
	 *
	 * @var string
	 */
	private const LIB = __DIR__ . '/../../../lib';

	/**
	 * Class => the interface outside callers type against, and the registrar that binds it.
	 *
	 * @var array<class-string, array{class-string, class-string}>
	 */
	private const CLASSES = [
		AuthenticationService::class => [AuthenticationTokenFetcherInterface::class, IntegrationWiring::class],
		DoriathApplicationRegistrar::class => [DoriathApplicationRegistrarInterface::class, IntegrationWiring::class],
		ObjectPreviewFormatter::class => [ObjectPreviewFormatterInterface::class, ContractBindings::class],
		TaskMetricsProvider::class => [TaskMetricsProviderInterface::class, ProcessesServiceBindings::class],
	];

	/**
	 * Outside files still allowed to name the class, and why. None so far.
	 *
	 * @var array<class-string, list<string>>
	 */
	private const KEPT_CALLERS = [];

	/**
	 * One case per class.
	 *
	 * @return array<string, array{class-string}>
	 */
	public static function classes(): array {
		$cases = [];
		foreach (array_keys(self::CLASSES) as $class) {
			$cases[$class] = [$class];
		}

		return $cases;
	}//end classes()

	/**
	 * The class implements its interface, and its registrar is in its own component.
	 *
	 * @param class-string $class The class.
	 *
	 * @return void
	 */
	#[DataProvider('classes')]
	public function testTheClassImplementsItsInterface(string $class): void {
		[$contract, $registrar] = self::CLASSES[$class];
		$this->assertTrue(interface_exists($contract), $contract . ' exists');
		$this->assertContains($contract, class_implements($class), $class . ' implements ' . $contract);
		$this->assertSame(explode('\\', $class)[2], explode('\\', $registrar)[2], 'Bound in its own component');
	}//end testTheClassImplementsItsInterface()

	/**
	 * The interface is bound to the class in the registrar of the class's component.
	 *
	 * @param class-string $class The class.
	 *
	 * @return void
	 */
	#[DataProvider('classes')]
	public function testTheInterfaceIsBound(string $class): void {
		[$contract, $registrar] = self::CLASSES[$class];
		$bindings = \OCA\OpenRegister\Tests\Unit\BindingMapOf::of($registrar);
		$this->assertArrayHasKey($contract, $bindings);
		$this->assertSame($class, $bindings[$contract]);
	}//end testTheInterfaceIsBound()

	/**
	 * No lib file outside the class's component names the class.
	 *
	 * @param class-string $class The class.
	 *
	 * @return void
	 */
	#[DataProvider('classes')]
	public function testNoOutsideFileNamesTheClass(string $class): void {
		$naming = [];
		foreach ($this->outsideFiles(class: $class) as $relative => $path) {
			if ($this->namesClass(source: (string) file_get_contents($path), class: $class) === true) {
				$naming[] = $relative;
			}
		}

		$this->assertSame(self::KEPT_CALLERS[$class] ?? [], $naming, 'Type against ' . self::CLASSES[$class][0] . ' instead.');
	}//end testNoOutsideFileNamesTheClass()

	/**
	 * AppHost resolves ConfigurationService by its contract's name, not the class's.
	 *
	 * AppHostSettingsService looks the service up by a string id so leaf apps need
	 * no compile-time dependency; the id is the Core import contract
	 * AppConfigurationImporterInterface, which ContractBindings aliases to
	 * ConfigurationService. Both aliases live in ContractBindings, so the
	 * import port counts to Configuration with its implementation.
	 *
	 * @return void
	 */
	public function testAppHostResolvesConfigurationServiceByItsContract(): void {
		$source = (string) file_get_contents(self::LIB . '/AppHost/Service/AppHostSettingsService.php');
		$this->assertStringNotContainsString("'OCA\\OpenRegister\\Service\\ConfigurationService'", $source);
		$this->assertStringContainsString("'OCA\\OpenRegister\\Kernel\\Contracts\\Core\\AppConfigurationImportInterface'", $source);
		$this->assertSame(
			\OCA\OpenRegister\Service\AppConfigurationImporterInterface::class,
			ContractBindings::bindings()[\OCA\OpenRegister\Kernel\Contracts\Core\AppConfigurationImportInterface::class]
		);
		$this->assertSame(
			\OCA\OpenRegister\Service\ConfigurationService::class,
			ContractBindings::bindings()[\OCA\OpenRegister\Service\AppConfigurationImporterInterface::class]
		);
	}//end testAppHostResolvesConfigurationServiceByItsContract()

	/**
	 * Every lib PHP file outside the component of the class, keyed by its path under lib/.
	 *
	 * @param class-string $class The class.
	 *
	 * @return array<string, string>
	 */
	private function outsideFiles(string $class): array {
		$component = explode('\\', $class)[2];
		$lib       = (string) realpath(self::LIB);
		$files     = [];
		foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($lib)) as $file) {
			$relative = substr($file->getPathname(), strlen($lib) + 1);
			if ($file->getExtension() === 'php' && str_starts_with($relative, $component . '/') === false) {
				$files[$relative] = $file->getPathname();
			}
		}

		ksort($files);
		return $files;
	}//end outsideFiles()

	/**
	 * Whether code (not comments) in this source names the class.
	 *
	 * @param string       $source The PHP source.
	 * @param class-string $class  The class.
	 *
	 * @return bool
	 */
	private function namesClass(string $source, string $class): bool {
		$short    = substr($class, (int) strrpos($class, '\\') + 1);
		$imported = str_contains($source, 'use ' . $class . ';');
		foreach (token_get_all($source) as $token) {
			if (is_array($token) === false) {
				continue;
			}

			if ($this->tokenNames(token: $token, class: $class) === true
				|| ($imported === true && $token[0] === T_STRING && $token[1] === $short)
			) {
				return true;
			}
		}

		return false;
	}//end namesClass()

	/**
	 * Whether a qualified-name token is the class.
	 *
	 * @param array{int, string, int} $token The token.
	 * @param class-string            $class The class.
	 *
	 * @return bool
	 */
	private function tokenNames(array $token, string $class): bool {
		if (in_array($token[0], [T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true) === false) {
			return false;
		}

		return ltrim($token[1], '\\') === $class;
	}//end tokenNames()
}//end class
