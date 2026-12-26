<?php

/**
 * Integrations reaches Core through lib/Kernel/Contracts/Core/ only (package Y50).
 *
 * The consumer authentication bound a consumer's token grant through Core's
 * TokenGrantSource, and the Context Chat reindex command took Core's
 * SchemaCatalogInterface. They now type against ports in
 * lib/Kernel/Contracts/Core/, and Core's own binding map aliases each port to
 * the class that answered before. A missing alias is a runtime 500 that no
 * other unit test sees, so this test pins the binding as well as the
 * implementation and the callers.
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

use OCA\OpenRegister\Db\DbRegistrar;
use OCA\OpenRegister\Db\LazySchemaCatalog;
use OCA\OpenRegister\Kernel\Contracts\Core\ConsumerGrantBindingInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Mcp\Command\ContextChatReindexCommand;
use OCA\OpenRegister\Service\AuthorizationService;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Rbac\TokenGrantSource;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;

/**
 * @coversNothing
 */
final class Y50IntegrationsCorePortsTest extends TestCase {

	/**
	 * The grant port is aliased, in Core's own map, to the one shared TokenGrantSource.
	 *
	 * @return void
	 */
	public function testTheGrantPortIsBoundToTheTokenGrantSource(): void {
		$this->assertSame(TokenGrantSource::class, CoreServiceBindings::BINDINGS[ConsumerGrantBindingInterface::class] ?? null);
		$this->assertTrue(is_subclass_of(TokenGrantSource::class, ConsumerGrantBindingInterface::class));
	}//end testTheGrantPortIsBoundToTheTokenGrantSource()

	/**
	 * The catalogue port resolves to the same lazy catalogue as Core's own interface.
	 *
	 * @return void
	 */
	public function testTheCataloguePortIsBound(): void {
		$source = (string)file_get_contents((string)(new ReflectionClass(DbRegistrar::class))->getFileName());

		$this->assertStringContainsString('RegisterSchemaCatalogInterface::class => LazySchemaCatalog::class', $source);
		$this->assertTrue(is_subclass_of(LazySchemaCatalog::class, RegisterSchemaCatalogInterface::class));
	}//end testTheCataloguePortIsBound()

	/**
	 * The Integrations callers take the ports in their constructors.
	 *
	 * @return void
	 */
	public function testTheCallersTypeAgainstThePorts(): void {
		$this->assertSame(ConsumerGrantBindingInterface::class, $this->parameterType(class: AuthorizationService::class, name: 'tokenGrantSource'));
		$this->assertSame(RegisterSchemaCatalogInterface::class, $this->parameterType(class: ContextChatReindexCommand::class, name: 'catalog'));
	}//end testTheCallersTypeAgainstThePorts()

	/**
	 * The declared type of one constructor parameter.
	 *
	 * @param string $class The class.
	 * @param string $name  The parameter name.
	 *
	 * @return string|null The type name, or null when the parameter is missing or untyped.
	 */
	private function parameterType(string $class, string $name): ?string {
		$constructor = (new ReflectionClass($class))->getConstructor();
		foreach (($constructor?->getParameters() ?? []) as $parameter) {
			$type = $parameter->getType();
			if ($parameter->getName() === $name && $type instanceof ReflectionNamedType) {
				return $type->getName();
			}
		}

		return null;
	}//end parameterType()
}//end class
