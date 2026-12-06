<?php

/**
 * Every integration provider describes itself: id, label, icon, group, required app and storage strategy.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration;

use OCA\OpenRegister\Service\Integration\IntegrationProvider;
use OCA\OpenRegister\Service\ObjectSource\ConfiguredSourceUpstream;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;

/**
 * The sidebar and the registry read these by interface; here each provider class is built and asked directly.
 *
 * @spec openspec/specs/generic-integrations/spec.md
 */
class IntegrationProviderDescriptorsTest extends TestCase {
	private const LIB = __DIR__.'/../../../../lib/Service/';

	/**
	 * Every concrete IntegrationProvider under Integration/Providers, Integration/BuiltinProviders and the configured-source upstream.
	 *
	 * @return array<string, array{0: class-string<IntegrationProvider>}>
	 */
	public static function providerClasses(): array {
		$classes = ['ConfiguredSourceUpstream' => [ConfiguredSourceUpstream::class]];
		foreach (['Providers', 'BuiltinProviders'] as $folder) {
			foreach (glob(self::LIB.'Integration/'.$folder.'/*.php') ?: [] as $file) {
				$class = 'OCA\\OpenRegister\\Service\\Integration\\'.$folder.'\\'.basename($file, '.php');
				if (class_exists($class) === false) {
					continue;
				}

				$reflection = new ReflectionClass($class);
				if ($reflection->isAbstract() === false && $reflection->implementsInterface(IntegrationProvider::class) === true) {
					$classes[basename($file, '.php')] = [$class];
				}
			}
		}

		ksort($classes);
		return $classes;
	}

	/**
	 * Construct a class whose arguments are mocks, a pass-through translator, a fixed text,
	 * or (a final parameter object) built the same way.
	 *
	 * @param class-string $class
	 */
	private function built(string $class): object {
		$arguments = [];
		foreach ((new ReflectionClass($class))->getConstructor()?->getParameters() ?? [] as $parameter) {
			if ($parameter->isDefaultValueAvailable() === true) {
				break;
			}

			$type = $parameter->getType();
			if (($type instanceof ReflectionNamedType) === false) {
				$this->fail($class.' takes an argument this test cannot build: $'.$parameter->getName());
			}

			$arguments[] = match (true) {
				$type->getName() === 'string' => 'source-1',
				$type->isBuiltin() === true   => $this->fail($class.' takes a '.$type->getName().' this test cannot build'),
				default                       => $this->double($type->getName()),
			};
		}

		return new $class(...$arguments);
	}

	/**
	 * @param class-string $type
	 */
	private function double(string $type): object {
		if ($type === IL10N::class) {
			$l10n = $this->createMock(IL10N::class);
			$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));
			return $l10n;
		}

		if ((new ReflectionClass($type))->isFinal() === true) {
			return $this->built($type);
		}

		return $this->createMock($type);
	}

	/**
	 * @param class-string<IntegrationProvider> $class
	 */
	#[DataProvider('providerClasses')]
	public function testTheProviderDescribesItself(string $class): void {
		$provider = $this->built($class);
		$this->assertInstanceOf(IntegrationProvider::class, $provider);

		$this->assertMatchesRegularExpression('/^[a-z][a-z0-9]*([_:-][a-z0-9]+)*$/', $provider->getId(), $class.' id');
		$this->assertNotSame('', trim($provider->getLabel()), $class.' label');
		$this->assertMatchesRegularExpression('/^[A-Z][A-Za-z0-9]*$/', $provider->getIcon(), $class.' icon is an MDI component name');
		$group = $provider->getGroup();
		if ($group !== null) {
			$this->assertMatchesRegularExpression('/^[a-z]+$/', $group, $class.' group');
		}

		$app = $provider->getRequiredApp();
		if ($app !== null) {
			$this->assertMatchesRegularExpression('/^[a-z][a-z0-9_]*$/', $app, $class.' required app');
		}

		$this->assertNotSame('', $provider->getStorageStrategy(), $class.' storage strategy');
	}

	public function testABuiltinProviderIsACoreProviderThatNeedsNoApp(): void {
		foreach (self::providerClasses() as [$class]) {
			if (str_contains($class, '\\BuiltinProviders\\') === false) {
				continue;
			}

			$provider = $this->built($class);
			$this->assertSame(['core', null, true], [$provider->getGroup(), $provider->getRequiredApp(), $provider->isEnabled()], $class);
		}
	}

	public function testTheConfiguredSourceUpstreamNamesItsSource(): void {
		$upstream = new ConfiguredSourceUpstream('bag-adressen');

		$this->assertSame('OpenConnector source bag-adressen', $upstream->getLabel());
		$this->assertSame(['Web', 'openconnector'], [$upstream->getIcon(), $upstream->getRequiredApp()]);
	}

	public function testNoTwoProvidersShareAnId(): void {
		$ids = [];
		foreach (self::providerClasses() as $name => [$class]) {
			if ($class === ConfiguredSourceUpstream::class) {
				continue;
			}

			$ids[$name] = $this->built($class)->getId();
		}

		$this->assertGreaterThan(20, count($ids));
		$this->assertSame(array_values(array_unique($ids)), array_values($ids), 'duplicate ids: '.json_encode(array_diff_assoc($ids, array_unique($ids))));
	}
}
