<?php

/**
 * MergeAccess unit tests.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Merge
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Merge;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Merge\MergeAccess;
use OCA\OpenRegister\Service\PropertyRbacHandlerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The access value keeps the object path and the field-level security it was given.
 */
#[CoversClass(MergeAccess::class)]
final class MergeAccessTest extends TestCase {

	/**
	 * Both parts come back as the same instances.
	 *
	 * @return void
	 */
	public function testKeepsTheObjectPathAndTheFieldSecurity(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$rbac    = $this->createMock(PropertyRbacHandlerInterface::class);

		$access = new MergeAccess(objectService: $objects, propertyRbac: $rbac);

		$this->assertSame($objects, $access->objectService);
		$this->assertSame($rbac, $access->propertyRbac);
	}//end testKeepsTheObjectPathAndTheFieldSecurity()
}//end class
