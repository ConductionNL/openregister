<?php

/**
 * Unit tests for ConfidentialityFields.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Confidentiality
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Confidentiality;

use OCA\OpenRegister\Service\Confidentiality\ConfidentialityFields;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins how a confidentiality block's entries are read.
 *
 * @spec openspec/specs/confidentiality-classification/spec.md#requirement-schemas-must-be-able-to-declare-a-confidentiality-classification-via-x-openregister-confidentiality
 */
#[CoversClass(ConfidentialityFields::class)]
final class ConfidentialityFieldsTest extends TestCase {

	/**
	 * An entry the block writes comes back as written; one it leaves out is null.
	 *
	 * @return void
	 */
	public function testAnEntryIsReadAsWrittenAndAMissingOneIsNull(): void {
		$properties = ['niveau' => ['type' => 'string']];
		$fields = new ConfidentialityFields(block: ['tierProperty' => 'niveau', 'groundProperty' => ''], properties: $properties);

		$this->assertSame('niveau', $fields->entry(key: 'tierProperty'));
		$this->assertSame('', $fields->entry(key: 'groundProperty'));
		$this->assertNull($fields->entry(key: 'releaseAtProperty'));
		$this->assertSame($properties, $fields->properties);
	}//end testAnEntryIsReadAsWrittenAndAMissingOneIsNull()
}//end class
