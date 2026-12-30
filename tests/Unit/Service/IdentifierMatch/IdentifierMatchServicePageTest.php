<?php

/**
 * IdentifierMatchService: a deep-link resolver that throws gives no page.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\IdentifierMatch
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\IdentifierMatch;

use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\SemanticProvidersInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\DeepLinkResolverInterface;
use OCA\OpenRegister\Service\IdentifierMatch\IdentifierMatchOptions;
use OCA\OpenRegister\Service\IdentifierMatch\IdentifierMatchReads;
use OCA\OpenRegister\Service\IdentifierMatch\IdentifierMatchService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\IdentifierMatch\IdentifierMatchService::class)]
#[UsesClass(\OCA\OpenRegister\Service\IdentifierMatch\IdentifierMatchOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\IdentifierMatch\IdentifierMatchReads::class)]
class IdentifierMatchServicePageTest extends TestCase {

	/**
	 * A resolver that throws is logged and the match carries no page.
	 *
	 * @return void
	 */
	public function testAThrowingResolverGivesNoPage(): void {
		$links = $this->createMock(DeepLinkResolverInterface::class);
		$links->expects($this->once())->method('resolveUrl')->willThrowException(new RuntimeException('registry down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('[IdentifierMatch] Could not resolve the owning app\'s page', ['exception' => 'registry down']);

		$service = new IdentifierMatchService(
			new IdentifierMatchReads(
				$this->createMock(SemanticProvidersInterface::class),
				$this->createMock(SchemaCatalogInterface::class),
				$this->createMock(ObjectOperationsInterface::class)
			),
			$logger,
			new IdentifierMatchOptions(deepLinks: $links)
		);

		$this->assertSame('', (new ReflectionMethod(IdentifierMatchService::class, 'pageOf'))->invoke($service, ['register' => 5, 'schema' => 7], 'u-1'));
	}//end testAThrowingResolverGivesNoPage()
}//end class
