<?php

/**
 * IntegrationFlowLinkFactory registers the flow link service and builds it from the container.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Contract\EmailLinkReaderInterface;
use OCA\OpenRegister\Service\FlowLinkService;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use OCA\OpenRegister\Service\Integration\IntegrationFlowLinkFactory;
use OCP\AppFramework\IAppContainer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Integration\IntegrationFlowLinkFactory::class)]
final class IntegrationFlowLinkFactoryTest extends TestCase {

	public function testTheFlowLinkServiceIsRegisteredAndBuilt(): void {
		$context = new RecordingRegistrationContext();
		(new IntegrationFlowLinkFactory())->registerFlowLinkService(context: $context);

		$this->assertSame([FlowLinkService::class], array_keys($context->factories));

		$container = $this->createMock(IAppContainer::class);
		$container->method('get')->willReturnCallback(fn (string $id) => $this->createMock($id));

		$this->assertInstanceOf(FlowLinkService::class, $context->factories[FlowLinkService::class]($container));
	}//end testTheFlowLinkServiceIsRegisteredAndBuilt()
}//end class
