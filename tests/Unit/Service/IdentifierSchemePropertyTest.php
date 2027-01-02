<?php

/**
 * Unit tests for IdentifierSchemeProperty.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\IdentifierSchemeMigrationRequest;
use OCA\OpenRegister\Service\IdentifierSchemeProperty;
use PHPUnit\Framework\TestCase;

/**
 * The register, schema and property of a scheme migration reach the request unchanged.
 */
class IdentifierSchemePropertyTest extends TestCase {
	/**
	 * Each field lands on its own request field, so register and schema are never swapped.
	 *
	 * @return void
	 */
	public function testTheRequestTakesRegisterSchemaAndPropertyFromTheTarget(): void {
		$target  = new IdentifierSchemeProperty(registerId: 4, schemaId: 11, property: 'caseNumber');
		$request = new IdentifierSchemeMigrationRequest(target: $target, previousFormat: 'C-{seq}', startedBy: 'anna');

		$this->assertSame([4, 11, 'caseNumber'], [$target->registerId, $target->schemaId, $target->property]);
		$this->assertSame([4, 11, 'caseNumber', 'C-{seq}', 'anna'], [$request->registerId, $request->schemaId, $request->property, $request->previousFormat, $request->startedBy]);
	}//end testTheRequestTakesRegisterSchemaAndPropertyFromTheTarget()
}//end class
