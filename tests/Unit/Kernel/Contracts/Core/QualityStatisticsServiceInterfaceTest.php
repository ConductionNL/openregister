<?php

/**
 * QualityStatisticsServiceInterfaceTest
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core;

use OCA\OpenRegister\Kernel\Contracts\Core\QualityStatisticsServiceInterface;
use OCA\OpenRegister\Service\Quality\QualityListingWindow;
use OCA\OpenRegister\Service\Quality\QualityStatisticsService;
use PHPUnit\Framework\TestCase;

/**
 * The quality statistics port lives with the other Core ports, and its page size stays 20.
 */
final class QualityStatisticsServiceInterfaceTest extends TestCase {

	/**
	 * The default page size is 20 on the port and on a window built without a limit.
	 *
	 * @return void
	 */
	public function testTheDefaultPageSizeIsTwentyOnThePortAndTheWindow(): void {
		$this->assertSame(20, QualityStatisticsServiceInterface::DEFAULT_LIMIT);
		$this->assertSame(QualityStatisticsServiceInterface::DEFAULT_LIMIT, (new QualityListingWindow())->limit);
	}//end testTheDefaultPageSizeIsTwentyOnThePortAndTheWindow()

	/**
	 * Core's statistics service answers the port.
	 *
	 * @return void
	 */
	public function testTheCoreServiceImplementsThePort(): void {
		$this->assertTrue(is_subclass_of(QualityStatisticsService::class, QualityStatisticsServiceInterface::class));
	}//end testTheCoreServiceImplementsThePort()
}//end class
