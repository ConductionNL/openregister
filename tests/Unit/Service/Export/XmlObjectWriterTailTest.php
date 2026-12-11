<?php

/**
 * XmlObjectWriter tail test.
 *
 * A JsonSerializable value is written as what it serialises to, recursively, so
 * a serialisable object inside a record lands as nested elements.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Export
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-system-must-support-structured-export-to-csv-excel-xlsx-json-xml-and-ods-formats
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Export;

use DOMDocument;
use DOMXPath;
use JsonSerializable;
use OCA\OpenRegister\Service\Export\XmlObjectWriter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(XmlObjectWriter::class)]
class XmlObjectWriterTailTest extends TestCase {

	public function testAJsonSerializableValueIsWrittenAsWhatItSerialisesTo(): void {
		$address = new class implements JsonSerializable {
			public function jsonSerialize(): array {
				return ['street' => 'Dorpsstraat', 'number' => 12];
			}
		};

		$document = new DOMDocument();
		$this->assertTrue($document->loadXML((new XmlObjectWriter())->write([['id' => 'a', 'address' => $address]])));
		$xpath = new DOMXPath($document);

		$this->assertSame('Dorpsstraat', $xpath->evaluate('string(/objects/object/address/street)'));
		$this->assertSame('12', $xpath->evaluate('string(/objects/object/address/number)'));
	}//end testAJsonSerializableValueIsWrittenAsWhatItSerialisesTo()
}//end class
