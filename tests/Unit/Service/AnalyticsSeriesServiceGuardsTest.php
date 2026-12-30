<?php

/**
 * AnalyticsSeriesService: the register guard, and reading as nobody.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/integration-leaf-foundation/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Db\AnalyticsSeries;
use OCA\OpenRegister\Db\AnalyticsSeriesMapperInterface;
use OCA\OpenRegister\Service\AnalyticsSeriesService;
use OCA\OpenRegister\Service\Integration\PageWidgetRegistryInterface;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\AnalyticsSeriesService::class)]
#[UsesClass(\OCA\OpenRegister\Db\AnalyticsSeries::class)]
#[UsesClass(\OCA\OpenRegister\Db\TypedFieldsJson::class)]
class AnalyticsSeriesServiceGuardsTest extends TestCase {

	private AnalyticsSeriesMapperInterface&MockObject $mapper;

	private IUserSession&MockObject $session;

	/**
	 * Fresh doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->mapper  = $this->createMock(AnalyticsSeriesMapperInterface::class);
		$this->session = $this->createMock(IUserSession::class);
	}//end setUp()

	/**
	 * The service under test.
	 *
	 * @return AnalyticsSeriesService The service.
	 */
	private function service(): AnalyticsSeriesService {
		return new AnalyticsSeriesService(
			$this->mapper,
			$this->createMock(PageWidgetRegistryInterface::class),
			$this->session,
			$this->createMock(IGroupManager::class)
		);
	}//end service()

	/**
	 * Registering needs somebody signed in.
	 *
	 * @return void
	 */
	public function testRegisteringWithoutAUserIsRefused(): void {
		$this->session->method('getUser')->willReturn(null);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('A logged-in user is required to register a series');

		$this->service()->ensureCanRegister();
	}//end testRegisteringWithoutAUserIsRefused()

	/**
	 * Somebody signed in may register.
	 *
	 * @return void
	 */
	public function testRegisteringWithAUserPasses(): void {
		$this->session->expects($this->once())->method('getUser')->willReturn($this->createMock(IUser::class));

		$this->service()->ensureCanRegister();
	}//end testRegisteringWithAUserPasses()

	/**
	 * A private series read by nobody is no series; a public one is read by anybody.
	 *
	 * @return void
	 */
	public function testANonPublicSeriesIsNullForNobodyAndAPublicOneIsRead(): void {
		$private = new AnalyticsSeries();
		$private->setSeriesKey('private-one');
		$private->setVisibility('private');
		$public = new AnalyticsSeries();
		$public->setSeriesKey('public-one');
		$public->setVisibility('public');
		$this->mapper->method('findByKey')->willReturnCallback(
			static fn (string $key): ?AnalyticsSeries => ['private-one' => $private, 'public-one' => $public][$key] ?? null
		);
		$this->session->method('getUser')->willReturn(null);

		$service = $this->service();

		$this->assertNull($service->ensureReadableOrNull('private-one'));
		$this->assertNull($service->ensureReadableOrNull('missing'));
		$this->assertSame('public-one', $service->ensureReadableOrNull('public-one')['seriesKey']);
	}//end testANonPublicSeriesIsNullForNobodyAndAPublicOneIsRead()
}//end class
