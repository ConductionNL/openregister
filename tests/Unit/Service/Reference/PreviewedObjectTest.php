<?php

/**
 * Unit tests for PreviewedObject.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Reference
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Reference;

use OCA\OpenRegister\Service\Reference\PreviewedObject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins that a previewed object carries its reference and its data as given.
 *
 * @spec openspec/specs/schema-scoped-reference-providers/spec.md
 */
#[CoversClass(PreviewedObject::class)]
final class PreviewedObjectTest extends TestCase {

	/**
	 * The parsed reference and the object data come back unchanged.
	 *
	 * @return void
	 */
	public function testItCarriesTheReferenceAndTheDataAsGiven(): void {
		$parsed = ['registerId' => 2, 'schemaId' => 5, 'uuid' => 'a1b2'];
		$data = ['naam' => 'Fiets', '@self' => ['updated' => '2026-12-28']];

		$object = new PreviewedObject(parsed: $parsed, objectData: $data);

		$this->assertSame($parsed, $object->parsed);
		$this->assertSame($data, $object->objectData);
	}//end testItCarriesTheReferenceAndTheDataAsGiven()
}//end class
