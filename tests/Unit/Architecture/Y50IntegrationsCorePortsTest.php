<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\Kernel\Contracts\Core\ConsumerTokenGrantBinderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Mcp\Command\ContextChatReindexCommand;
use OCA\OpenRegister\Service\AuthorizationService;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Rbac\TokenGrantSource;
use PHPUnit\Framework\TestCase;

/**
 * The Integrations callers of Core reach it through lib/Kernel/Contracts/Core/ (Y50).
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/contracts/core.md
 */
final class Y50IntegrationsCorePortsTest extends TestCase {

	public function testTheTokenGrantSourceIsBoundToTheConsumerGrantPortByCore(): void {
		$this->assertTrue(is_subclass_of(TokenGrantSource::class, ConsumerTokenGrantBinderInterface::class));
		$this->assertSame(
			TokenGrantSource::class,
			CoreServiceBindings::BINDINGS[ConsumerTokenGrantBinderInterface::class] ?? null
		);
	}//end testTheTokenGrantSourceIsBoundToTheConsumerGrantPortByCore()

	public function testTheAuthorizationServiceNoLongerNamesTheTokenGrantSource(): void {
		$source = $this->sourceOf(AuthorizationService::class);
		$this->assertStringNotContainsString('TokenGrantSource', $source);
		$this->assertStringContainsString('ConsumerTokenGrantBinderInterface', $source);
	}//end testTheAuthorizationServiceNoLongerNamesTheTokenGrantSource()

	public function testTheReindexCommandTakesTheKernelSchemaCatalog(): void {
		$source = $this->sourceOf(ContextChatReindexCommand::class);
		$this->assertStringNotContainsString('Db\\SchemaCatalogInterface', $source);
		$this->assertStringContainsString(RegisterSchemaCatalogInterface::class, $source);
	}//end testTheReindexCommandTakesTheKernelSchemaCatalog()

	private function sourceOf(string $class): string {
		return (string) file_get_contents((string) (new \ReflectionClass($class))->getFileName());
	}//end sourceOf()
}//end class
