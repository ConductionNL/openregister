<?php

/**
 * Unit tests for ViewStoreServices.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\Core\ViewAlertsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ViewerReachInterface;
use OCA\OpenRegister\Search\Controller\Support\ViewsControllerServices;
use OCA\OpenRegister\Search\Controller\Support\ViewStoreServices;
use OCA\OpenRegister\Search\Service\ViewPresentationService;
use OCA\OpenRegister\Search\Service\ViewService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The saved-views controller reaches the view service and its presentation through one bundle.
 *
 */
#[CoversClass(\OCA\OpenRegister\Search\Controller\Support\ViewStoreServices::class)]
#[CoversClass(\OCA\OpenRegister\Search\Controller\Support\ViewsControllerServices::class)]
class ViewStoreServicesTest extends TestCase {

	/**
	 * Each service is reachable under its own name, the store pair through the bundle.
	 *
	 * @return void
	 */
	public function testEveryServiceIsReachableUnderItsName(): void {
		$service      = $this->createMock(ViewService::class);
		$presentation = $this->createMock(ViewPresentationService::class);
		$logger       = $this->createMock(LoggerInterface::class);
		$viewers      = $this->createMock(ViewerReachInterface::class);
		$alerts       = $this->createMock(ViewAlertsInterface::class);

		$services = new ViewsControllerServices(new ViewStoreServices($service, $presentation), $logger, $viewers, $alerts);

		$this->assertSame($service, $services->views->viewService);
		$this->assertSame($presentation, $services->views->viewPresentation);
		$this->assertSame($logger, $services->logger);
		$this->assertSame($viewers, $services->viewers);
		$this->assertSame($alerts, $services->alerts);
	}//end testEveryServiceIsReachableUnderItsName()
}//end class
