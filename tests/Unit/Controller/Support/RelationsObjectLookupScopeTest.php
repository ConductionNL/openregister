<?php

/**
 * RelationsObjectLookup::scope, called directly.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Controller\Support
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\RelationsObjectLookup;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use PHPUnit\Framework\TestCase;

/**
 * Scoping the lookup scopes its object service to that register and schema.
 */
final class RelationsObjectLookupScopeTest extends TestCase {

	public function testScopeSetsTheRegisterAndTheSchemaOnTheObjectService(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('setRegister')->with('zaken');
		$objects->expects($this->once())->method('setSchema')->with('zaak');

		(new RelationsObjectLookup(objects: $objects))->scope('zaken', 'zaak');
	}//end testScopeSetsTheRegisterAndTheSchemaOnTheObjectService()
}//end class
