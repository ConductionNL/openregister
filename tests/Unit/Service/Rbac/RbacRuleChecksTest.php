<?php

/**
 * Each RBAC rule check comes from RbacRuleChecks as the implementation its contract names.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Rbac\AggregateVisibility;
use OCA\OpenRegister\Service\Rbac\AggregateVisibilityInterface;
use OCA\OpenRegister\Service\Rbac\CrossOrganisationMarkerChange;
use OCA\OpenRegister\Service\Rbac\CrossOrganisationMarkerChangeInterface;
use OCA\OpenRegister\Service\Rbac\DefinitionWriteRights;
use OCA\OpenRegister\Service\Rbac\DefinitionWriteRightsInterface;
use OCA\OpenRegister\Service\Rbac\OrphanCleanupFlag;
use OCA\OpenRegister\Service\Rbac\OrphanCleanupFlagInterface;
use OCA\OpenRegister\Service\Rbac\RbacRuleChecks;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Rbac\RbacRuleChecks::class)]
final class RbacRuleChecksTest extends TestCase {

	public function testDefinitionWriteRightsIsTheSessionBackedCheck(): void {
		$check = RbacRuleChecks::definitionWriteRights(
			$this->createMock(IUserSession::class),
			$this->createMock(IGroupManager::class)
		);

		$this->assertInstanceOf(DefinitionWriteRightsInterface::class, $check);
		$this->assertInstanceOf(DefinitionWriteRights::class, $check);
	}

	public function testCrossOrganisationMarkerChangeIsTheMarkerCheck(): void {
		$check = RbacRuleChecks::crossOrganisationMarkerChange();

		$this->assertInstanceOf(CrossOrganisationMarkerChangeInterface::class, $check);
		$this->assertInstanceOf(CrossOrganisationMarkerChange::class, $check);
	}

	public function testOrphanCleanupFlagIsTheFlagCheck(): void {
		$check = RbacRuleChecks::orphanCleanupFlag();

		$this->assertInstanceOf(OrphanCleanupFlagInterface::class, $check);
		$this->assertInstanceOf(OrphanCleanupFlag::class, $check);
	}

	public function testAggregateVisibilityBuildsWithoutAnRbacHandler(): void {
		$check = RbacRuleChecks::aggregateVisibility();

		$this->assertInstanceOf(AggregateVisibilityInterface::class, $check);
		$this->assertInstanceOf(AggregateVisibility::class, $check);
	}

	public function testEveryCallBuildsAFreshCheck(): void {
		$this->assertNotSame(RbacRuleChecks::orphanCleanupFlag(), RbacRuleChecks::orphanCleanupFlag());
		$this->assertNotSame(RbacRuleChecks::crossOrganisationMarkerChange(), RbacRuleChecks::crossOrganisationMarkerChange());
	}
}//end class
