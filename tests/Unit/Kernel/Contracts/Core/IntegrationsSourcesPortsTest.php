<?php

/**
 * What the sources API of Integrations asks of the Core DBAL ports.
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

use OCA\OpenRegister\Controller\Support\SourcesDatabase;
use OCA\OpenRegister\Kernel\Contracts\Core\DatabaseIntrospectionInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\DbalConnectionsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\QueryPreviewInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Dbal\DatabaseIntrospectionService;
use OCA\OpenRegister\Service\Dbal\DatabaseIntrospectionServiceInterface;
use OCA\OpenRegister\Service\Dbal\DbalConnectionFactory;
use OCA\OpenRegister\Service\Dbal\DbalConnectionFactoryInterface;
use OCA\OpenRegister\Service\Dbal\QueryPreviewService;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The sources domain types against the Kernel ports, and Core binds each to the class it already used.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
class IntegrationsSourcesPortsTest extends TestCase {

	public function testTheSourcesDatabaseTypesAgainstTheKernelPorts(): void {
		$types = [];
		foreach ((new ReflectionClass(SourcesDatabase::class))->getConstructor()->getParameters() as $parameter) {
			$types[$parameter->getName()] = (string)$parameter->getType();
		}

		$this->assertSame(DbalConnectionsInterface::class, $types['connectionFactory']);
		$this->assertSame(DatabaseIntrospectionInterface::class, $types['introspectionService']);
		$this->assertSame(QueryPreviewInterface::class, $types['queryPreview']);
	}

	public function testCoreBindsEachPortToTheClassItAlreadyUsed(): void {
		$this->assertSame(DbalConnectionFactory::class, CoreServiceBindings::BINDINGS[DbalConnectionsInterface::class]);
		$this->assertSame(DatabaseIntrospectionService::class, CoreServiceBindings::BINDINGS[DatabaseIntrospectionInterface::class]);
		$this->assertSame(QueryPreviewService::class, CoreServiceBindings::BINDINGS[QueryPreviewInterface::class]);
	}

	public function testTheCoreInterfacesExtendThePorts(): void {
		$this->assertTrue(is_subclass_of(DbalConnectionFactoryInterface::class, DbalConnectionsInterface::class));
		$this->assertTrue(is_subclass_of(DatabaseIntrospectionServiceInterface::class, DatabaseIntrospectionInterface::class));
		$this->assertTrue(is_subclass_of(QueryPreviewService::class, QueryPreviewInterface::class));
	}
}//end class
