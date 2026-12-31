<?php

/**
 * Unit tests for ProvenanceDenials.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Service\Rbac\ProvenanceDenials;
use OCA\OpenRegister\Service\Rbac\ProvenanceResolver;
use PHPUnit\Framework\TestCase;

/**
 * An enforced deny replaces the grant and names the rule it beat; a staged one rides beside it.
 */
class ProvenanceDenialsTest extends TestCase {

	/**
	 * A grant record from the schema.
	 *
	 * @return array<string, mixed>
	 */
	private static function schemaGrant(): array {
		return ['action' => 'update', 'granted' => true, 'source' => ProvenanceResolver::SOURCE_SCHEMA, 'rule' => 'editors', 'principal' => 'group:editors', 'role' => null];
	}//end schemaGrant()

	/**
	 * An enforced deny is the answer and names the source it beat.
	 *
	 * @return void
	 */
	public function testAnEnforcedDenyReplacesTheGrant(): void {
		$denial = ['rule' => ['group' => 'interns'], 'principal' => 'group:interns'];

		$record = (new ProvenanceDenials())->attach(grant: self::schemaGrant(), denial: $denial, enforced: true);

		$this->assertSame(
			expected: [
				'action' => 'update',
				'granted' => false,
				'source' => ProvenanceResolver::SOURCE_DENY,
				'rule' => ['group' => 'interns'],
				'principal' => 'group:interns',
				'role' => null,
				'deny' => $denial,
				'stagedDeny' => null,
				'wouldHaveBeenGrantedBy' => ProvenanceResolver::SOURCE_SCHEMA,
			],
			actual: $record
		);
	}//end testAnEnforcedDenyReplacesTheGrant()

	/**
	 * An enforced deny on an action nobody granted names no beaten rule.
	 *
	 * @return void
	 */
	public function testAnEnforcedDenyOnAnUngrantedActionBeatsNothing(): void {
		$grant = ['action' => 'delete', 'granted' => false, 'source' => ProvenanceResolver::SOURCE_NONE, 'rule' => null, 'principal' => null, 'role' => null];

		$record = (new ProvenanceDenials())->attach(grant: $grant, denial: ['rule' => 'x'], enforced: true);

		$this->assertFalse(condition: $record['granted']);
		$this->assertNull(actual: $record['principal']);
		$this->assertNull(actual: $record['wouldHaveBeenGrantedBy']);
	}//end testAnEnforcedDenyOnAnUngrantedActionBeatsNothing()

	/**
	 * With no deny, enforced or not, the grant stands with empty deny fields.
	 *
	 * @return void
	 */
	public function testNoDenyLeavesTheGrantStanding(): void {
		$expected = self::schemaGrant() + ['deny' => null, 'stagedDeny' => null, 'wouldHaveBeenGrantedBy' => null];

		$this->assertSame(expected: $expected, actual: (new ProvenanceDenials())->attach(grant: self::schemaGrant(), denial: null, enforced: true));
		$this->assertSame(expected: $expected, actual: (new ProvenanceDenials())->attach(grant: self::schemaGrant(), denial: null, enforced: false));
	}//end testNoDenyLeavesTheGrantStanding()

	/**
	 * A staged deny rides beside the grant that still stands.
	 *
	 * @return void
	 */
	public function testAStagedDenyRidesBesideTheGrant(): void {
		$denial = ['rule' => ['group' => 'interns'], 'principal' => 'group:interns'];

		$record = (new ProvenanceDenials())->attach(grant: self::schemaGrant(), denial: $denial, enforced: false);

		$this->assertTrue(condition: $record['granted']);
		$this->assertSame(expected: ProvenanceResolver::SOURCE_SCHEMA, actual: $record['source']);
		$this->assertNull(actual: $record['deny']);
		$this->assertSame(expected: $denial, actual: $record['stagedDeny']);
		$this->assertNull(actual: $record['wouldHaveBeenGrantedBy']);
	}//end testAStagedDenyRidesBesideTheGrant()
}//end class
