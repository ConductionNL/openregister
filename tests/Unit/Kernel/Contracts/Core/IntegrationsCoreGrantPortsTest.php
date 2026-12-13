<?php

/**
 * The Integrations callers of Core reach it through the Core ports (Y44).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core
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

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core;

use OCA\OpenRegister\Controller\Support\FederationControllerServices;
use OCA\OpenRegister\Kernel\Contracts\Core\CreatorReadablePropertiesInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectGrantsInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Federation\CreatorPropertyFilter;
use OCA\OpenRegister\Service\Mcp\McpAgentScope;
use OCA\OpenRegister\Service\Rbac\OrganisationSpecialRightsInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The federation API's property filter and the MCP agent scope's agent_use check are typed against
 * Kernel ports that Core binds to the classes the callers named before.
 */
final class IntegrationsCoreGrantPortsTest extends TestCase {

	public function testTheCreatorPropertyFilterIsThePortAndBoundToIt(): void {
		$this->assertContains(CreatorReadablePropertiesInterface::class, class_implements(CreatorPropertyFilter::class));
		$this->assertSame(CreatorPropertyFilter::class, CoreServiceBindings::BINDINGS[CreatorReadablePropertiesInterface::class] ?? null);
	}

	public function testTheFederationServicesCarryThePortNotTheClass(): void {
		$this->assertSame(CreatorReadablePropertiesInterface::class, $this->parameterType(FederationControllerServices::class, 'creatorProperties'));
	}

	public function testTheAgentScopeAsksTheGrantsPortForAgentUse(): void {
		$this->assertSame(ObjectGrantsInterface::class, $this->parameterType(McpAgentScope::class, 'specialRights'));
		$this->assertSame(OrganisationSpecialRightsInterface::AGENT_USE, ObjectGrantsInterface::AGENT_USE);
	}

	/**
	 * The declared type of one constructor parameter.
	 *
	 * @param class-string $class The class.
	 * @param string       $name  The parameter.
	 *
	 * @return string
	 */
	private function parameterType(string $class, string $name): string {
		foreach ((new ReflectionClass($class))->getConstructor()->getParameters() as $parameter) {
			if ($parameter->getName() === $name) {
				return (string)$parameter->getType();
			}
		}

		$this->fail($class . ' has no constructor parameter $' . $name);
	}
}//end class
