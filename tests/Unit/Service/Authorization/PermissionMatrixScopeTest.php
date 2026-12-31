<?php

/**
 * Unit tests for PermissionMatrixScope and the provenance that reads it.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Authorization
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Authorization;

use OCA\OpenRegister\Service\Authorization\PermissionMatrixProvenance;
use OCA\OpenRegister\Service\Authorization\PermissionMatrixScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The scope carries the level and the deny mode; the provenance exposes both as its own.
 */
#[CoversClass(PermissionMatrixScope::class)]
#[CoversClass(PermissionMatrixProvenance::class)]
class PermissionMatrixScopeTest extends TestCase {

	/**
	 * The scope keeps the level and the deny enforcement mode it is given.
	 *
	 * @return void
	 */
	public function testScopeKeepsLevelAndDenyMode(): void {
		$scope = new PermissionMatrixScope(level: 'user', denyEnforcement: 'audit-only');

		$this->assertSame(expected: 'user', actual: $scope->level);
		$this->assertSame(expected: 'audit-only', actual: $scope->denyEnforcement);
	}//end testScopeKeepsLevelAndDenyMode()

	/**
	 * The provenance reads its level and deny mode from the scope and keeps its own stamp.
	 *
	 * @return void
	 */
	public function testProvenanceReadsLevelAndDenyModeFromTheScope(): void {
		$provenance = new PermissionMatrixProvenance(
			generatedAt: '2026-12-29T08:00:00+00:00',
			generatedBy: 'beheerder',
			instanceId: 'oc-inst',
			scope: new PermissionMatrixScope(level: 'group', denyEnforcement: 'enforcing')
		);

		$this->assertSame(expected: '2026-12-29T08:00:00+00:00', actual: $provenance->generatedAt);
		$this->assertSame(expected: 'beheerder', actual: $provenance->generatedBy);
		$this->assertSame(expected: 'oc-inst', actual: $provenance->instanceId);
		$this->assertSame(expected: 'group', actual: $provenance->level);
		$this->assertSame(expected: 'enforcing', actual: $provenance->denyEnforcement);
	}//end testProvenanceReadsLevelAndDenyModeFromTheScope()
}//end class
