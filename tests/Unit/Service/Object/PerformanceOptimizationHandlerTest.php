<?php

/**
 * PerformanceOptimizationHandler gives the active organisation's uuid for a
 * query's context, or null when there is none or reading it fails.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Service\Object
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Service\Object\PerformanceOptimizationHandler;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Tests for the active organisation context lookup.
 */
#[CoversClass(PerformanceOptimizationHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\Organisation::class)]
class PerformanceOptimizationHandlerTest extends TestCase {

	/**
	 * The active organisation's uuid is the context.
	 *
	 * @return void
	 */
	public function testTheActiveOrganisationsUuidIsTheContext(): void {
		$organisation = new Organisation();
		$organisation->setUuid('org-1');
		$organisation->setName('Gemeente');
		$organisations = $this->createStub(type: OrganisationServiceInterface::class);
		$organisations->method('getActiveOrganisation')->willReturn(value: $organisation);
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$handler = new PerformanceOptimizationHandler(organisationService: $organisations, logger: $logger);

		self::assertSame(expected: 'org-1', actual: $handler->getActiveOrganisationForContext());
	}//end testTheActiveOrganisationsUuidIsTheContext()

	/**
	 * No active organisation gives no context, without a warning.
	 *
	 * @return void
	 */
	public function testNoActiveOrganisationGivesNull(): void {
		$organisations = $this->createStub(type: OrganisationServiceInterface::class);
		$organisations->method('getActiveOrganisation')->willReturn(value: null);
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$handler = new PerformanceOptimizationHandler(organisationService: $organisations, logger: $logger);

		self::assertNull(actual: $handler->getActiveOrganisationForContext());
	}//end testNoActiveOrganisationGivesNull()

	/**
	 * A failing lookup is logged as a warning with its message and gives no context.
	 *
	 * @return void
	 */
	public function testAFailingLookupIsLoggedAndGivesNull(): void {
		$organisations = $this->createStub(type: OrganisationServiceInterface::class);
		$organisations->method('getActiveOrganisation')->willThrowException(exception: new RuntimeException(message: 'session gone'));
		$contexts = [];
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->willReturnCallback(
			static function (string $message, array $context) use (&$contexts): void {
				$contexts[] = $context;
			}
		);

		$handler = new PerformanceOptimizationHandler(organisationService: $organisations, logger: $logger);

		self::assertNull(actual: $handler->getActiveOrganisationForContext());
		self::assertSame(expected: 'session gone', actual: $contexts[0]['error']);
	}//end testAFailingLookupIsLoggedAndGivesNull()
}//end class
