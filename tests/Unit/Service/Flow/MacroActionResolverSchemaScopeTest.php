<?php

/**
 * MacroActionResolver: a schema that cannot be read in scope is none.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowService;
use OCA\OpenRegister\Service\Flow\MacroActionResolver;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\MacroActionResolver::class)]
class MacroActionResolverSchemaScopeTest extends TestCase {

	/**
	 * A schema the caller may not see, or that is gone, loads as null.
	 *
	 * @return void
	 */
	public function testAnUnreadableSchemaIsNull(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->once())->method('find')
			->with('person', $this->anything(), true, true)
			->willThrowException(new DoesNotExistException('gone'));

		$this->assertNull((new MacroActionResolver($schemas, $this->createMock(FlowService::class)))->loadSchemaInScope('person'));
	}//end testAnUnreadableSchemaIsNull()
}//end class
