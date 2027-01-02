<?php

/**
 * The bookmark link service is a contract the Integrations area offers, and its former name still works.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Kernel\Contracts\Integrations\BookmarkLinkServiceInterface;
use OCA\OpenRegister\Service\BookmarkLinkService;
use OCA\OpenRegister\Service\Integration\IntegrationWiring;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversNothing]
class BookmarkLinkServiceContractTest extends TestCase {

	/**
	 * The service implements the contract under its new and its former name.
	 *
	 * @return void
	 */
	public function testTheServiceKeepsTheFormerContractName(): void {
		$former = 'OCA\\OpenRegister\\Service\\BookmarkLinkServiceInterface';

		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of(BookmarkLinkService::class, BookmarkLinkServiceInterface::class));
		$this->assertTrue(is_subclass_of(BookmarkLinkService::class, $former));
	}//end testTheServiceKeepsTheFormerContractName()

	/**
	 * The contract lives in the Integrations contracts, is bound to the service and keeps its six methods.
	 *
	 * @return void
	 */
	public function testTheContractIsAnIntegrationsContractBoundToTheService(): void {
		$contract = new ReflectionClass(BookmarkLinkServiceInterface::class);
		$methods  = array_map(static fn ($method): string => $method->getName(), $contract->getMethods());
		sort($methods);

		$this->assertSame('OCA\\OpenRegister\\Kernel\\Contracts\\Integrations', $contract->getNamespaceName());
		$this->assertSame(['createAndLinkBookmark', 'getAvailableBookmarks', 'getLinkedBookmarks', 'isBookmarksAvailable', 'linkBookmark', 'unlinkBookmark'], $methods);
		$this->assertSame(BookmarkLinkService::class, IntegrationWiring::bindings()[BookmarkLinkServiceInterface::class] ?? null);
	}//end testTheContractIsAnIntegrationsContractBoundToTheService()
}//end class
