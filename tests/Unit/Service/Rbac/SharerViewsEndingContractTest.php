<?php

/**
 * The other areas reach the sharer views through a Kernel contract, not through the Core class.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\BackgroundJob\SharerAccessSweepJob;
use OCA\OpenRegister\Kernel\Contracts\Core\SharerViewsEndingInterface;
use OCA\OpenRegister\Listener\SharerViewsEndWithUserListener;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Rbac\SharerFolderAccess;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Pins the contract the sweep job (Compliance) and the user-removal listener (Processes) ask for.
 */
#[CoversClass(\OCA\OpenRegister\Service\CoreServiceBindings::class)]
final class SharerViewsEndingContractTest extends TestCase {

	public function testTheContractIsBoundToTheCoreClass(): void {
		$this->assertSame(
			SharerFolderAccess::class,
			CoreServiceBindings::bindings()[SharerViewsEndingInterface::class] ?? null,
		);
		$this->assertTrue((new ReflectionClass(SharerFolderAccess::class))->implementsInterface(SharerViewsEndingInterface::class));
	}

	public function testTheOtherAreasAskForTheContract(): void {
		foreach ([SharerAccessSweepJob::class, SharerViewsEndWithUserListener::class] as $class) {
			$type = null;
			foreach ((new ReflectionClass($class))->getConstructor()->getParameters() as $parameter) {
				if ($parameter->getName() === 'sharerAccess') {
					$type = (string) $parameter->getType();
				}
			}

			$this->assertSame(SharerViewsEndingInterface::class, $type, $class);
		}
	}
}
