<?php

/**
 * Unit tests for the origin of one cascade delete and the audit context it gives each target.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use DateTimeImmutable;
use OCA\OpenRegister\Service\Object\CascadeDeleteOrigin;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Every audit row of a cascade names the root object, its schema, the cascade action and
 * the property the target was reached through.
 */
#[CoversClass(CascadeDeleteOrigin::class)]
class CascadeDeleteOriginTest extends TestCase {

	/**
	 * The audit context names the root, its schema, the cascade action and the target's property.
	 *
	 * @return void
	 */
	public function testTheAuditContextNamesTheRootAndTheProperty(): void {
		$origin = new CascadeDeleteOrigin(userId: 'anouk', cascadeSource: 'root-uuid', triggerSchemaSlug: 'zaak');

		$this->assertSame(
			[
				'triggerObject' => 'root-uuid',
				'triggerSchema' => 'zaak',
				'action_type'   => 'referential_integrity.cascade_delete',
				'property'      => 'documents',
			],
			$origin->auditContext(target: ['property' => 'documents', 'schema' => 'document'])
		);
	}//end testTheAuditContextNamesTheRootAndTheProperty()

	/**
	 * A target without a property and a root without a schema slug leave those keys null, not absent.
	 *
	 * @return void
	 */
	public function testMissingPropertyAndSchemaAreNull(): void {
		$context = (new CascadeDeleteOrigin(userId: 'anouk', cascadeSource: 'root-uuid', triggerSchemaSlug: null))
			->auditContext(target: []);

		$this->assertArrayHasKey('property', $context);
		$this->assertArrayHasKey('triggerSchema', $context);
		$this->assertNull($context['property']);
		$this->assertNull($context['triggerSchema']);
		$this->assertSame('root-uuid', $context['triggerObject']);
	}//end testMissingPropertyAndSchemaAreNull()

	/**
	 * The organisation and recovery window are optional and kept as given.
	 *
	 * @return void
	 */
	public function testTheOrganisationAndRecoveryWindowAreKept(): void {
		$bare = new CascadeDeleteOrigin(userId: 'anouk', cascadeSource: 'root-uuid', triggerSchemaSlug: 'zaak');
		$this->assertNull($bare->organisationId);
		$this->assertNull($bare->evidenceUntil);

		$until  = new DateTimeImmutable('2027-01-28T00:00:00Z');
		$origin = new CascadeDeleteOrigin(
			userId: 'anouk',
			cascadeSource: 'root-uuid',
			triggerSchemaSlug: 'zaak',
			organisationId: 'org-1',
			evidenceUntil: $until
		);

		$this->assertSame('anouk', $origin->userId);
		$this->assertSame('org-1', $origin->organisationId);
		$this->assertSame($until, $origin->evidenceUntil);
	}//end testTheOrganisationAndRecoveryWindowAreKept()
}//end class
