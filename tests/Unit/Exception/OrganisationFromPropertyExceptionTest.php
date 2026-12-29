<?php

/**
 * Tests for OrganisationFromPropertyException: the three refusals and their answers.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Exception
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Exception;

use OCA\OpenRegister\Exception\OrganisationFromPropertyException;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/archive/2026-12-05-object-organisation-from-a-property/specs/saas-multi-tenant/spec.md#requirement-a-schema-can-derive-an-objects-organisation-from-a-property-req-oop-001
 */
final class OrganisationFromPropertyExceptionTest extends TestCase {

	public function testAContradictionIs422AndNamesBothOrganisations(): void {
		$refusal = OrganisationFromPropertyException::contradiction(property: 'gemeente', organisation: 'org-a', selfSubmission: 'org-b');

		$this->assertSame(422, $refusal->getStatusCode());
		$this->assertSame(
			[
				'error' => OrganisationFromPropertyException::CONTRADICTION,
				'property' => 'gemeente',
				'organisation' => 'org-a',
				'message' => $refusal->getMessage(),
				'selfOrganisation' => 'org-b',
			],
			$refusal->getBody()
		);
		$this->assertStringContainsString('leave @self.organisation out', $refusal->getMessage());
	}

	public function testAnUnknownOrganisationIs422(): void {
		$refusal = OrganisationFromPropertyException::unknown(property: 'gemeente', organisation: 'org-x');

		$this->assertSame(422, $refusal->getStatusCode());
		$this->assertSame(
			[
				'error' => OrganisationFromPropertyException::UNKNOWN,
				'property' => 'gemeente',
				'organisation' => 'org-x',
				'message' => '"gemeente" names the organisation "org-x", which does not exist.',
			],
			$refusal->getBody()
		);
	}

	public function testNotBeingAMemberIs403(): void {
		$refusal = OrganisationFromPropertyException::notAMember(property: 'gemeente', organisation: 'org-a');

		$this->assertSame(403, $refusal->getStatusCode());
		$this->assertSame(OrganisationFromPropertyException::NOT_A_MEMBER, $refusal->getBody()['error']);
		$this->assertSame('org-a', $refusal->getBody()['organisation']);
		$this->assertSame(['error', 'property', 'organisation', 'message'], array_keys($refusal->getBody()));
	}
}//end class
