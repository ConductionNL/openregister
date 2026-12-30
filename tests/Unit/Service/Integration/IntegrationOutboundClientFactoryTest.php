<?php

/**
 * IntegrationOutboundClientFactory binds this app's IClientService, and only that, to the proxy-aware factory.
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
use OCA\OpenRegister\Service\Integration\IntegrationOutboundClientFactory;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\Http\Client\IClientService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Integration\IntegrationOutboundClientFactory::class)]
final class IntegrationOutboundClientFactoryTest extends TestCase {

	public function testOnlyTheClientServiceIsBound(): void {
		$names   = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->expects($this->once())->method('registerService')->willReturnCallback(
			function (string $name, callable $factory) use (&$names): void {
				$names[] = $name;
			}
		);

		(new IntegrationOutboundClientFactory())->registerOutboundClient(context: $context);

		$this->assertSame([IClientService::class], $names);
	}//end testOnlyTheClientServiceIsBound()
}//end class
