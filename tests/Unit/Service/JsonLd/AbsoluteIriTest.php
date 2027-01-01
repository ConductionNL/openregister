<?php

/**
 * Direct test of the absolute-IRI check.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\JsonLd
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\JsonLd;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\JsonLd\AbsoluteIri;
use OCA\OpenRegister\Service\JsonLd\JsonLdContextService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins AbsoluteIri::matches and that JsonLdContextService::isAbsoluteIriValue delegates.
 */
#[CoversClass(\OCA\OpenRegister\Service\JsonLd\AbsoluteIri::class)]
#[CoversClass(\OCA\OpenRegister\Service\JsonLd\JsonLdContextService::class)]
final class AbsoluteIriTest extends TestCase {

	/**
	 * A scheme followed by a colon is absolute; anything else is not.
	 *
	 * @return void
	 */
	public function testNeedsASchemeAndAColon(): void {
		$this->assertTrue(AbsoluteIri::matches(value: 'https://schema.org/Person'));
		$this->assertTrue(AbsoluteIri::matches(value: 'urn:isbn:0451450523'));
		$this->assertTrue(AbsoluteIri::matches(value: 'x-app+v1.2:thing'));
		$this->assertFalse(AbsoluteIri::matches(value: 'Person'));
		$this->assertFalse(AbsoluteIri::matches(value: '1http://x'));
		$this->assertFalse(AbsoluteIri::matches(value: ':nothing'));
		$this->assertFalse(AbsoluteIri::matches(value: ''));
		$this->assertFalse(AbsoluteIri::matches(value: null));
		$this->assertFalse(AbsoluteIri::matches(value: ['https://schema.org/Person']));
	}//end testNeedsASchemeAndAColon()

	/**
	 * JsonLdContextService::isAbsoluteIriValue delegates, so old callers get the same answer.
	 *
	 * @return void
	 */
	public function testJsonLdContextServiceAnswersTheSame(): void {
		$this->assertTrue(JsonLdContextService::isAbsoluteIriValue(value: 'https://schema.org/Person'));
		$this->assertFalse(JsonLdContextService::isAbsoluteIriValue(value: 'Person'));
	}//end testJsonLdContextServiceAnswersTheSame()
}//end class
