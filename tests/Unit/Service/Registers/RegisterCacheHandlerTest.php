<?php

/**
 * Unit tests for RegisterCacheHandler: invalidating a register drops the mapper's cached find for it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Registers;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Service\Registers\RegisterCacheHandler;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class RegisterCacheHandlerTest extends TestCase {

	public function testInvalidatingARegisterClearsThatRegistersCachedFindAndSaysSo(): void {
		$mapper = $this->createMock(RegisterMapperInterface::class);
		$mapper->expects($this->once())->method('clearFindCache')->with(7);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with(
			'[RegisterCacheHandler] Register cache invalidated',
			$this->callback(static fn (array $context): bool => ($context['registerId'] ?? null) === 7)
		);

		(new RegisterCacheHandler($mapper, $logger))->invalidate(7);
	}
}
