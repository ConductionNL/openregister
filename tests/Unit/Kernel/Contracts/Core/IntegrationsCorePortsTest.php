<?php

/**
 * The Integrations (and the one Search) callers of Core that type against the Core ports instead of Core's own interfaces.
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

use OCA\OpenRegister\AppHost\Search\AbstractSchemaSearchProvider;
use OCA\OpenRegister\Kernel\Contracts\Core\DefinitionManageRightsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SearchResultEntryFormatterInterface;
use OCA\OpenRegister\Mcp\BuiltIn\RegistersToolProvider;
use OCA\OpenRegister\Mcp\BuiltIn\SchemasToolProvider;
use OCA\OpenRegister\Search\ObjectsProviderOutput;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Rbac\DefinitionWriteRights;
use OCA\OpenRegister\Service\Rbac\DefinitionWriteRightsInterface;
use OCA\OpenRegister\Service\Search\ObjectSearchResultFormatter;
use OCA\OpenRegister\Service\Search\ObjectSearchResultFormatterInterface;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The register and schema tools ask the definition rights through the Core port, the search providers
 * format their rows through the Core port, and Core binds each port to the class the caller used before.
 */
final class IntegrationsCorePortsTest extends TestCase {

	public function testTheDefinitionToolsAskTheDefinitionRightsThroughThePort(): void {
		$this->assertSame(DefinitionManageRightsInterface::class, $this->parameterType(RegistersToolProvider::class, 'rights'));
		$this->assertSame(DefinitionManageRightsInterface::class, $this->parameterType(SchemasToolProvider::class, 'rights'));
	}

	public function testTheSearchProvidersFormatThroughThePort(): void {
		$this->assertSame(SearchResultEntryFormatterInterface::class, $this->parameterType(AbstractSchemaSearchProvider::class, 'resultFormatter'));
		$this->assertSame(SearchResultEntryFormatterInterface::class, $this->parameterType(ObjectsProviderOutput::class, 'resultFormatter'));
	}

	public function testCoresOwnInterfacesExtendThePortsSoTheirReadersAreUnchanged(): void {
		$this->assertContains(DefinitionManageRightsInterface::class, class_implements(DefinitionWriteRights::class));
		$this->assertTrue(is_subclass_of(DefinitionWriteRightsInterface::class, DefinitionManageRightsInterface::class));
		$this->assertContains(SearchResultEntryFormatterInterface::class, class_implements(ObjectSearchResultFormatter::class));
		$this->assertTrue(is_subclass_of(ObjectSearchResultFormatterInterface::class, SearchResultEntryFormatterInterface::class));
	}

	public function testCoreBindsEachPortToTheClassItsCallerUsedBefore(): void {
		$bindings = CoreServiceBindings::bindings();

		$this->assertSame(DefinitionWriteRights::class, $bindings[DefinitionManageRightsInterface::class]);
		$this->assertSame($bindings[DefinitionWriteRightsInterface::class], $bindings[DefinitionManageRightsInterface::class]);
		$this->assertSame(ObjectSearchResultFormatter::class, $bindings[SearchResultEntryFormatterInterface::class]);
		$this->assertSame($bindings[ObjectSearchResultFormatterInterface::class], $bindings[SearchResultEntryFormatterInterface::class]);
	}

	private function parameterType(string $class, string $name): string {
		foreach ((new ReflectionMethod($class, '__construct'))->getParameters() as $parameter) {
			if ($parameter->getName() === $name) {
				return (string)$parameter->getType();
			}
		}

		$this->fail($class . ' has no constructor parameter ' . $name);
	}
}//end class
