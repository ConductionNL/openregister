<?php

/**
 * IntegrationMailSeams resolves the mail link reader and the reply thread resolution to their services.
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
use OCA\OpenRegister\Contract\ReplyThreadResolutionInterface;
use OCA\OpenRegister\Notifications\Service\ReplyThreadService;
use OCA\OpenRegister\Service\EmailLinkService;
use OCA\OpenRegister\Service\Integration\IntegrationMailSeams;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use stdClass;

#[CoversClass(\OCA\OpenRegister\Service\Integration\IntegrationMailSeams::class)]
final class IntegrationMailSeamsTest extends TestCase {

	public function testEachSeamResolvesToItsService(): void {
		$factories = [];
		$context   = $this->createMock(IRegistrationContext::class);
		$context->method('registerService')->willReturnCallback(
			function (string $name, callable $factory) use (&$factories): void {
				$factories[$name] = $factory;
			}
		);
		$links   = new stdClass();
		$replies = new stdClass();
		$c       = $this->createMock(ContainerInterface::class);
		$c->method('get')->willReturnMap([[EmailLinkService::class, $links], [ReplyThreadService::class, $replies]]);

		(new IntegrationMailSeams())->registerMailSeams(context: $context);

		$this->assertSame([EmailLinkReaderInterface::class, ReplyThreadResolutionInterface::class], array_keys($factories));
		$this->assertSame($links, ($factories[EmailLinkReaderInterface::class])($c));
		$this->assertSame($replies, ($factories[ReplyThreadResolutionInterface::class])($c));
	}//end testEachSeamResolvesToItsService()
}//end class
