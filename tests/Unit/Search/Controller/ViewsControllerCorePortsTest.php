<?php

/**
 * The saved-views API reaches Core only through its ports.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Controller;

use OCA\OpenRegister\BackgroundJob\Support\ViewAlertCheck;
use OCA\OpenRegister\Kernel\Contracts\Core\ViewAlertsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ViewerReachInterface;
use OCA\OpenRegister\Kernel\Contracts\ViewAlertInterface;
use OCA\OpenRegister\Search\Controller\Support\ViewsControllerServices;
use OCA\OpenRegister\Service\Rbac\ViewerReachResolver;
use OCA\OpenRegister\Service\View\ViewAlert;
use OCA\OpenRegister\Service\View\ViewAlertDeclarations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;

/**
 * Pins that the views controller, its services and the alert check type against the Core ports.
 */
#[CoversClass(\OCA\OpenRegister\Search\Controller\Support\ViewsControllerServices::class)]
#[CoversClass(\OCA\OpenRegister\BackgroundJob\Support\ViewAlertCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\View\ViewAlert::class)]
#[UsesClass(\OCA\OpenRegister\Service\View\ViewAlertDeclarations::class)]
#[UsesClass(\OCA\OpenRegister\Service\View\ViewAlertLine::class)]
final class ViewsControllerCorePortsTest extends TestCase {

	/**
	 * The services bag names the viewer-reach and alert ports, not the Core classes.
	 *
	 * @return void
	 */
	public function testTheServicesTypeAgainstThePorts(): void {
		$params = (new ReflectionClass(ViewsControllerServices::class))->getConstructor()->getParameters();
		$types  = [];
		foreach ($params as $param) {
			$type = $param->getType();
			self::assertInstanceOf(ReflectionNamedType::class, $type);
			$types[$param->getName()] = $type->getName();
		}

		self::assertSame(ViewerReachInterface::class, $types['viewers']);
		self::assertSame(ViewAlertsInterface::class, $types['alerts']);
	}//end testTheServicesTypeAgainstThePorts()

	/**
	 * The Core classes Core binds behind the ports implement them.
	 *
	 * @return void
	 */
	public function testTheCoreClassesImplementThePorts(): void {
		self::assertContains(ViewerReachInterface::class, class_implements(ViewerReachResolver::class));
		self::assertContains(ViewAlertsInterface::class, class_implements(ViewAlertDeclarations::class));
		self::assertContains(ViewAlertInterface::class, class_implements(ViewAlert::class));
	}//end testTheCoreClassesImplementThePorts()

	/**
	 * The alert check carries the Kernel read contract, and its decision is the alert's own.
	 *
	 * @return void
	 */
	public function testTheAlertCheckCarriesTheContract(): void {
		$type = (new ReflectionClass(ViewAlertCheck::class))->getProperty('alert')->getType();
		self::assertInstanceOf(ReflectionNamedType::class, $type);
		self::assertSame(ViewAlertInterface::class, $type->getName());

		$alert = (new ViewAlertDeclarations())->parse(['operator' => 'gte', 'threshold' => 5, 'recipients' => ['user:alice']]);
		self::assertInstanceOf(ViewAlertInterface::class, $alert);
		self::assertSame(['state' => ViewAlert::FIRED, 'fires' => true], $alert->decide(state: ViewAlert::ARMED, count: 7));
		self::assertSame(['state' => ViewAlert::ARMED, 'fires' => false], $alert->decide(state: ViewAlert::FIRED, count: 2));
	}//end testTheAlertCheckCarriesTheContract()
}//end class
