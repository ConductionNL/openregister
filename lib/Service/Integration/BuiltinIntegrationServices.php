<?php

/**
 * Constructor wiring of the built-in integration providers and their link services.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration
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

namespace OCA\OpenRegister\Service\Integration;

use Psr\Container\ContainerInterface;

/**
 * Builds the integration providers and link services that the app wires by hand.
 *
 * Each entry of builtin-integration-services.json maps a service class to its
 * named constructor arguments. An argument is a container id, one of the
 * markers below, a dependency bundle (a list of the bundle class and its own
 * named arguments) or "@bundle:<name>", a shared bundle from the file's
 * "bundles". Arguments are resolved in the listed order.
 *
 * @spec openspec/specs/integration-registry/spec.md
 */
final class BuiltinIntegrationServices {

	/**
	 * Argument marker: pass the container itself.
	 */
	public const CONTAINER = '@container';

	/**
	 * Argument marker: pass the app id.
	 */
	public const APP_NAME = '@appName';

	/**
	 * The id of the app these services belong to, handed to a constructor that asks for APP_NAME.
	 *
	 * @var string
	 */
	private const OWN_APP_ID = 'openregister';

	/**
	 * Argument prefix in the JSON file: the named shared bundle under "bundles".
	 */
	private const BUNDLE_PREFIX = '@bundle:';

	/**
	 * Named constructor arguments per service class, read once per process from
	 * builtin-integration-services.json, with every shared bundle written out.
	 *
	 * @return array<class-string, array<string, string|array{0: class-string, 1: array<string, string>}>>
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	public static function factories(): array {
		static $factories = null;
		if ($factories === null) {
			$file      = json_decode((string) file_get_contents(__DIR__ . '/builtin-integration-services.json'), true, 16, JSON_THROW_ON_ERROR);
			$factories = array_map(
				fn (array $sources): array => self::expand(sources: $sources, bundles: $file['bundles']),
				$file['factories']
			);
		}

		return $factories;
	}//end factories()

	/**
	 * Write out the shared bundles one entry's arguments name.
	 *
	 * @param array<string, string|array{0: class-string, 1: array<string, string>}> $sources Argument name to source.
	 * @param array<string, array{0: class-string, 1: array<string, string>}>        $bundles Bundle name to bundle.
	 *
	 * @return array<string, string|array{0: class-string, 1: array<string, string>}> Argument name to source.
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	private static function expand(array $sources, array $bundles): array {
		foreach ($sources as $name => $source) {
			if (is_array($source) === true) {
				$sources[$name] = [$source[0], self::expand(sources: $source[1], bundles: $bundles)];
			} else if (str_starts_with($source, self::BUNDLE_PREFIX) === true) {
				$sources[$name] = $bundles[substr($source, strlen(self::BUNDLE_PREFIX))];
			}
		}

		return $sources;
	}//end expand()

	/**
	 * Build one service from its table entry.
	 *
	 * @param ContainerInterface $container The app container.
	 * @param string             $class     A key of factories().
	 *
	 * @return object The constructed service.
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	public static function build(ContainerInterface $container, string $class): object {
		return new $class(...self::arguments(container: $container, sources: self::factories()[$class]));
	}//end build()

	/**
	 * Resolve a list of named constructor arguments, in the listed order.
	 *
	 * @param ContainerInterface    $container The app container.
	 * @param array<string, string|array{0: class-string, 1: array<string, string>}> $sources Argument name to source.
	 *
	 * @return array<string, mixed> Argument name to value.
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	private static function arguments(ContainerInterface $container, array $sources): array {
		$arguments = [];
		foreach ($sources as $name => $source) {
			$arguments[$name] = self::resolve(container: $container, source: $source);
		}

		return $arguments;
	}//end arguments()

	/**
	 * Resolve one constructor argument.
	 *
	 * A list source is a dependency bundle: its class, then its own named
	 * arguments, resolved the same way.
	 *
	 * @param ContainerInterface $container The app container.
	 * @param string|array{0: class-string, 1: array<string, string>} $source A container id, an argument marker or a bundle.
	 *
	 * @return mixed The argument value.
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	private static function resolve(ContainerInterface $container, string|array $source): mixed {
		if (is_array($source) === true) {
			return new $source[0](...self::arguments(container: $container, sources: $source[1]));
		}

		return match ($source) {
			self::CONTAINER => $container,
			self::APP_NAME  => self::OWN_APP_ID,
			default         => $container->get($source),
		};
	}//end resolve()
}//end class
