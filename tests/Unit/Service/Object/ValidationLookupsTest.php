<?php

/**
 * ValidationLookups: without a container there is no preferred language and no
 * organisation service; with one, both come from it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use OCA\OpenRegister\Service\Object\ValidationLookups;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * ValidationLookups.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\ValidationLookups::class)]
final class ValidationLookupsTest extends TestCase {

	private function lookups(?ContainerInterface $container): ValidationLookups {
		return new ValidationLookups(
			objectMapper: $this->createMock(MagicMapperInterface::class),
			userManager: $this->createMock(IUserManager::class),
			container: $container
		);
	}

	public function testWithoutAContainerThereIsNoOrganisationService(): void {
		$this->assertNull($this->lookups(null)->organisations());
		$this->assertNull($this->lookups(null)->preferredLanguage());
	}

	public function testTheOrganisationServiceComesFromTheContainer(): void {
		$organisations = $this->createMock(OrganisationServiceInterface::class);
		$container     = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(OrganisationServiceInterface::class)->willReturn($organisations);

		$this->assertSame($organisations, $this->lookups($container)->organisations());
	}
}
