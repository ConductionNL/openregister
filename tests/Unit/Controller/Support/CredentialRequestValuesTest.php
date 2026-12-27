<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of request-value cleaning (plumbing).
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\CredentialRequestValues;
use PHPUnit\Framework\TestCase;

/**
 * The credential endpoints keep only well-formed apps, headers and bodies from a request.
 */
class CredentialRequestValuesTest extends TestCase {

	/**
	 * Only non-empty strings are allowed apps; anything that is no list allows none.
	 *
	 * @return void
	 */
	public function testAllowedAppsKeepsNonEmptyStrings(): void {
		$values = new CredentialRequestValues();

		$this->assertSame(expected: ['dossiq', 'pipelinq'], actual: $values->allowedApps(value: ['dossiq', '', 3, null, ['x'], 'pipelinq']));
		$this->assertSame(expected: [], actual: $values->allowedApps(value: 'dossiq'));
		$this->assertSame(expected: [], actual: $values->allowedApps(value: null));
	}//end testAllowedAppsKeepsNonEmptyStrings()

	/**
	 * A header needs a name and a text or numeric value; numbers become text.
	 *
	 * @return void
	 */
	public function testHeadersKeepNamedTextAndNumericValues(): void {
		$values = new CredentialRequestValues();

		$headers = $values->headers(
			value: ['X-Tenant' => 'acme', 'X-Version' => 2, 0 => 'no name', 'X-Flag' => true, 'X-List' => ['a'], 'X-Rate' => '1.5']
		);

		$this->assertSame(expected: ['X-Tenant' => 'acme', 'X-Version' => '2', 'X-Rate' => '1.5'], actual: $headers);
		$this->assertSame(expected: [], actual: $values->headers(value: 'X-Tenant: acme'));
	}//end testHeadersKeepNamedTextAndNumericValues()

	/**
	 * A text body is kept as is, a structured one is sent as JSON, anything else is no body.
	 *
	 * @return void
	 */
	public function testBodyIsTextOrJson(): void {
		$values = new CredentialRequestValues();

		$this->assertSame(expected: 'grant_type=client_credentials', actual: $values->body(value: 'grant_type=client_credentials'));
		$this->assertSame(expected: '{"scope":"read","ids":[1,2]}', actual: $values->body(value: ['scope' => 'read', 'ids' => [1, 2]]));
		$this->assertNull(actual: $values->body(value: 42));
		$this->assertNull(actual: $values->body(value: null));
		$this->assertNull(actual: $values->body(value: ["\xB1\x31"]));
	}//end testBodyIsTextOrJson()
}//end class
