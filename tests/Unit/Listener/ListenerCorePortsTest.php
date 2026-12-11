<?php

/**
 * The Core ports the Processes listeners ask answer what the old interfaces answered.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Listener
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

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface;
use OCA\OpenRegister\Service\Object\PermissionCacheInterface;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\OrganisationService;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Each widened port method is the bound class's own method, with the same parameters and defaults.
 */
final class ListenerCorePortsTest extends TestCase {

	public function testTheAccessPortClearsTheInheritFromPublicCacheAsThePermissionCacheDoes(): void {
		$this->assertSameSignature(PermissionCacheInterface::class, ObjectAccessInterface::class, 'clearInheritFromPublicCache');
		$this->assertTrue(is_subclass_of(PermissionHandler::class, ObjectAccessInterface::class));
	}

	public function testTheReaderPortKeepsTheMappersScopeFlagsOnFindAcrossAllSources(): void {
		$port = $this->parameters(ObjectReaderInterface::class, 'findAcrossAllSources');
		$this->assertSame(['identifier', 'includeDeleted', '_rbac', '_multitenancy'], array_keys($port));
		$this->assertSame([null, false, true, true], array_values($port));
		$mapper = $this->parameters(MagicMapper::class, 'findAcrossAllSources');
		$this->assertSame(array_slice($mapper, 0, 4, true), $port);
	}

	public function testTheTenancyPortNamesTheServicesOrganisationForANewEntity(): void {
		$this->assertTrue(is_subclass_of(OrganisationService::class, TenancyInterface::class));
		$this->assertSame('?string', (string)(new ReflectionMethod(TenancyInterface::class, 'getOrganisationForNewEntity'))->getReturnType());
	}

	private function assertSameSignature(string $old, string $port, string $method): void {
		$this->assertSame($this->parameters($old, $method), $this->parameters($port, $method));
	}

	/**
	 * The parameters of a method with their defaults.
	 *
	 * @param string $class  The class or interface.
	 * @param string $method The method.
	 *
	 * @return array<string, mixed> Parameter name => default (null when none).
	 */
	private function parameters(string $class, string $method): array {
		$out = [];
		foreach ((new ReflectionMethod($class, $method))->getParameters() as $parameter) {
			$default = null;
			if ($parameter->isDefaultValueAvailable() === true) {
				$default = $parameter->getDefaultValue();
			}

			$out[$parameter->getName()] = $default;
		}

		return $out;
	}
}
