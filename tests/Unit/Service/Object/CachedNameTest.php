<?php

/**
 * CachedNameTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\CachedName;
use PHPUnit\Framework\TestCase;

/**
 * The name cache envelope: the name with the owner and the source that decide its visibility.
 *
 * @spec openspec/specs/schema-driven-read-coercion/spec.md
 */
class CachedNameTest extends TestCase {

	/**
	 * The envelope carries the name, the owning organisation and the source under short keys.
	 *
	 * @return void
	 */
	public function testEnvelopeCarriesNameOwnerAndSource(): void {
		$entry = new CachedName(name: 'Aanvraag 12', organisation: 'org-uuid', source: '3:9');

		self::assertSame(['n' => 'Aanvraag 12', 'o' => 'org-uuid', 's' => '3:9'], $entry->envelope());
	}//end testEnvelopeCarriesNameOwnerAndSource()

	/**
	 * A name whose owner and source are unknown is stored with null for both.
	 *
	 * @return void
	 */
	public function testUnknownOwnerAndSourceAreNull(): void {
		$envelope = (new CachedName(name: 'Loose name'))->envelope();

		self::assertSame('Loose name', $envelope['n']);
		self::assertNull($envelope['o']);
		self::assertNull($envelope['s']);
	}//end testUnknownOwnerAndSourceAreNull()

	/**
	 * The envelope survives the JSON round trip the distributed cache puts it through.
	 *
	 * @return void
	 */
	public function testEnvelopeSurvivesAJsonRoundTrip(): void {
		$envelope = (new CachedName(name: 'Zaak', organisation: null, source: 'organisation'))->envelope();

		self::assertSame($envelope, json_decode((string)json_encode($envelope), true));
	}//end testEnvelopeSurvivesAJsonRoundTrip()
}//end class
