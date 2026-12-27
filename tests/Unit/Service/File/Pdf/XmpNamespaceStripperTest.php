<?php

/**
 * Unit tests for XmpNamespaceStripper: dc, xmp and pdf element bodies become
 * the sentinel, custom namespaces and self-closing tags stay.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File\Pdf
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/pdf-anonymisation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File\Pdf;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Files\Service\File\Pdf\XmpNamespaceStripper;
use PHPUnit\Framework\TestCase;

final class XmpNamespaceStripperTest extends TestCase {
	public function testStrippedNamespacesGetTheSentinelAndCustomOnesStay(): void {
		$xmp = '<rdf:Description>'
			.'<dc:creator>Jan Jansen</dc:creator>'
			.'<xmp:CreatorTool lang="nl">Word</xmp:CreatorTool>'
			.'<pdf:Keywords>bsn 123</pdf:Keywords>'
			.'<wcm:dossier>Z-2026-1</wcm:dossier>'
			.'<dc:empty/>'
			.'</rdf:Description>';

		$stripped = (new XmpNamespaceStripper(sentinel: 'Weg & weg'))->strip($xmp);

		$this->assertSame(
			'<rdf:Description>'
			.'<dc:creator>Weg &amp; weg</dc:creator>'
			.'<xmp:CreatorTool lang="nl">Weg &amp; weg</xmp:CreatorTool>'
			.'<pdf:Keywords>Weg &amp; weg</pdf:Keywords>'
			.'<wcm:dossier>Z-2026-1</wcm:dossier>'
			.'<dc:empty/>'
			.'</rdf:Description>',
			$stripped
		);
	}//end testStrippedNamespacesGetTheSentinelAndCustomOnesStay()

	public function testNestedAndMultilineBodiesAreReplacedWhole(): void {
		$xmp = "<dc:title>\n  <rdf:Alt><rdf:li xml:lang=\"x-default\">Geheim</rdf:li></rdf:Alt>\n</dc:title>";

		$this->assertSame('<dc:title>X</dc:title>', (new XmpNamespaceStripper(sentinel: 'X'))->strip($xmp));
	}//end testNestedAndMultilineBodiesAreReplacedWhole()

	public function testPacketWithoutStrippedNamespacesIsUnchanged(): void {
		$xmp = '<rdf:Description><wcm:case>1</wcm:case><dcx:note>keep</dcx:note></rdf:Description>';

		$this->assertSame($xmp, (new XmpNamespaceStripper(sentinel: 'X'))->strip($xmp));
	}//end testPacketWithoutStrippedNamespacesIsUnchanged()
}//end class
