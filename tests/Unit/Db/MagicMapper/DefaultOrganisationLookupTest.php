<?php

/**
 * DefaultOrganisationLookupTest
 *
 * The Default Organisation is looked up once, and an unreadable one counts as none.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\DefaultOrganisationLookup;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\OpenRegister\Db\MagicMapper\DefaultOrganisationLookup
 */
class DefaultOrganisationLookupTest extends TestCase {

	/**
	 * A container that hands out the given organisation mapper answer.
	 *
	 * @param mixed $default What the mapper says the default is.
	 * @param int   $times   How often the container may be asked.
	 *
	 * @return ContainerInterface
	 */
	private function containerAnswering(mixed $default, int $times): ContainerInterface {
		$organisations = $this->createMock(OrganisationMapperInterface::class);
		$organisations->method('getDefaultOrganisationFromConfig')->willReturn($default);
		$container = $this->createMock(ContainerInterface::class);
		$container->expects(self::exactly($times))
			->method('get')
			->with(OrganisationMapperInterface::class)
			->willReturn($organisations);
		return $container;
	}//end containerAnswering()

	/**
	 * The configured UUID comes back, and the container is asked only once.
	 *
	 * @return void
	 */
	public function testTheConfiguredOrganisationIsReadOnce(): void {
		$lookup = new DefaultOrganisationLookup(
			container: $this->containerAnswering(default: 'org-default', times: 1),
			logger: $this->createMock(LoggerInterface::class)
		);

		self::assertSame('org-default', $lookup->uuid());
		self::assertSame('org-default', $lookup->uuid());
	}//end testTheConfiguredOrganisationIsReadOnce()

	/**
	 * An empty or missing default is none.
	 *
	 * @return void
	 */
	public function testAnEmptyDefaultIsNone(): void {
		$lookup = new DefaultOrganisationLookup(
			container: $this->containerAnswering(default: '', times: 1),
			logger: $this->createMock(LoggerInterface::class)
		);

		self::assertNull($lookup->uuid());
		self::assertNull($lookup->uuid());
	}//end testAnEmptyDefaultIsNone()

	/**
	 * A container that fails is logged once and counts as none.
	 *
	 * @return void
	 */
	public function testAnUnreadableDefaultIsLoggedAndNone(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects(self::once())->method('get')->willThrowException(new \RuntimeException('no mapper'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning');

		$lookup = new DefaultOrganisationLookup(container: $container, logger: $logger);

		self::assertNull($lookup->uuid());
		self::assertNull($lookup->uuid());
	}//end testAnUnreadableDefaultIsLoggedAndNone()

	/**
	 * Something that is not the organisation mapper is not asked.
	 *
	 * @return void
	 */
	public function testAnotherServiceIsNotAsked(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn(new \stdClass());

		$lookup = new DefaultOrganisationLookup(container: $container, logger: $this->createMock(LoggerInterface::class));

		self::assertNull($lookup->uuid());
	}//end testAnotherServiceIsNotAsked()
}//end class
