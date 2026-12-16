<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\ContextChat\Support\ContentProviderSources;
use OCA\OpenRegister\Controller\Support\EmailLinksControllerServices;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectPermissionCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ToolCallAuditInterface;
use OCA\OpenRegister\Mcp\BuiltIn\SchemaDerivedToolServices;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * The Integrations callers of Core reach it through lib/Kernel/Contracts/Core/ (Y46).
 *
 * @spec openspec/specs/ai-mcp/spec.md
 */
final class Y46IntegrationsCorePortsTest extends TestCase {

	public function testTheContextChatSourcesTakeTheKernelCatalogPort(): void {
		$this->assertSame(RegisterSchemaCatalogInterface::class, $this->parameterType(ContentProviderSources::class, 'catalog'));
		$this->assertTrue(is_subclass_of(SchemaCatalogInterface::class, RegisterSchemaCatalogInterface::class));
	}//end testTheContextChatSourcesTakeTheKernelCatalogPort()

	public function testTheDerivedMcpToolsAuditThroughTheToolCallPort(): void {
		$this->assertSame(ToolCallAuditInterface::class, $this->parameterType(SchemaDerivedToolServices::class, 'auditTrailMapper'));
		$this->assertTrue(is_subclass_of(AuditTrailMapperInterface::class, ToolCallAuditInterface::class));
	}//end testTheDerivedMcpToolsAuditThroughTheToolCallPort()

	public function testTheEmailLinksControllerChecksTheUpdateRightThroughThePermissionPort(): void {
		$this->assertSame(ObjectPermissionCheckInterface::class, $this->parameterType(EmailLinksControllerServices::class, 'permissions'));
		$this->assertTrue(is_subclass_of(PermissionHandlerInterface::class, ObjectPermissionCheckInterface::class));
	}//end testTheEmailLinksControllerChecksTheUpdateRightThroughThePermissionPort()

	private function parameterType(string $class, string $name): string {
		foreach ((new ReflectionMethod($class, '__construct'))->getParameters() as $parameter) {
			if ($parameter->getName() === $name) {
				$type = $parameter->getType();
				$this->assertInstanceOf(ReflectionNamedType::class, $type);
				return $type->getName();
			}
		}

		$this->fail($class . ' has no constructor parameter $' . $name);
	}//end parameterType()
}//end class
