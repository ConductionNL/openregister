<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair;

use OCP\Migration\IRepairStep;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The name each repair step shows in `occ maintenance:repair` and the upgrade log,
 * for the steps whose getName no test called.
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */
final class RepairStepNamesTest extends TestCase {

	/**
	 * @return array<string, array{0: class-string<IRepairStep>, 1: string}>
	 */
	public static function steps(): array {
		return [
			'MigrateTextExtractionCeiling' => [\OCA\OpenRegister\Repair\MigrateTextExtractionCeiling::class, 'State the text extraction ceiling in bytes (textExtraction.maxBytes)'],
			'GiveFederationSharesALifetime' => [\OCA\OpenRegister\Repair\GiveFederationSharesALifetime::class, 'Give every federated share without an expiry its lifetime from now'],
			'SeedAppVirtualSchemas' => [\OCA\OpenRegister\Repair\SeedAppVirtualSchemas::class, 'Seed OpenRegister app virtual schemas (nc-contact, nc-event, nc-file, nc-card, nc-conversation, nc-task, nc-note)'],
			'SeedDirectoryVirtualSchemas' => [\OCA\OpenRegister\Repair\SeedDirectoryVirtualSchemas::class, 'Seed OpenRegister directory virtual schemas (nc-user, nc-group)'],
			'PrepareSearchExtensions' => [\OCA\OpenRegister\Repair\PrepareSearchExtensions::class, 'Create the search extensions (pg_trgm, unaccent) a fresh PostgreSQL install skipped'],
			'BackfillEntityOrganisation' => [\OCA\OpenRegister\Repair\BackfillEntityOrganisation::class, 'Give detected entities the organisation of their source'],
			'PrepareAuditSealing' => [\OCA\OpenRegister\Repair\PrepareAuditSealing::class, 'Add the unsealed audit row index and record the audit seal cutover when they are missing'],
			'ProtectStoredSecrets' => [\OCA\OpenRegister\Repair\ProtectStoredSecrets::class, 'Encrypt stored webhook and consumer secrets and hash stored calendar feed tokens'],
			'KeyAuditHashChain' => [\OCA\OpenRegister\Repair\KeyAuditHashChain::class, 'Key the OpenRegister audit hash chain from the next row on'],
			'OpenSpecialRightsToEveryone' => [\OCA\OpenRegister\Repair\OpenSpecialRightsToEveryone::class, 'Keep every user able to use agents and language models now that special rights are enforced'],
			'PurgePhantomMigratedFlows' => [\OCA\OpenRegister\Repair\PurgePhantomMigratedFlows::class, 'Remove non-flow rows copied into the flow table by the mis-scoped flow migration'],
			'GrantExportWhereReadIsGranted' => [\OCA\OpenRegister\Repair\GrantExportWhereReadIsGranted::class, 'Grant the export right wherever the read right is granted'],
			'RegisterOpenRegisterWithDoriath' => [\OCA\OpenRegister\Repair\RegisterOpenRegisterWithDoriath::class, 'Register OpenRegister as a Doriath application (credential-broker Doriath custody leaf)'],
			'InitializeFlowNodeRights' => [\OCA\OpenRegister\Repair\InitializeFlowNodeRights::class, 'Add the rights flow steps declare to the openregister action matrix'],
			'AdoptOrganisationlessRows' => [\OCA\OpenRegister\Repair\AdoptOrganisationlessRows::class, 'Report stored objects without an organisation'],
			'MigrateApprovalChainsToTasks' => [\OCA\OpenRegister\Repair\MigrateApprovalChainsToTasks::class, 'Migrate OpenRegister approval chains and steps onto task sequences'],
			'ReportReferenceLoopSchemas' => [\OCA\OpenRegister\Repair\ReportReferenceLoopSchemas::class, 'Report schemas whose references loop back to themselves'],
			'NarrowMagicJsonColumns' => [\OCA\OpenRegister\Repair\NarrowMagicJsonColumns::class, 'Store the JSON columns of existing object tables so they no longer slow down database upgrades'],
		];
	}//end steps()

	#[DataProvider('steps')]
	public function testTheStepIsARepairStepWithItsName(string $class, string $name): void {
		$step = (new ReflectionClass($class))->newInstanceWithoutConstructor();
		$this->assertInstanceOf(IRepairStep::class, $step);
		$this->assertSame($name, $step->getName());
	}//end testTheStepIsARepairStepWithItsName()

	public function testNoTwoStepsShareAName(): void {
		$names = array_column(self::steps(), 1);
		$this->assertSame($names, array_values(array_unique($names)));
	}//end testNoTwoStepsShareAName()
}//end class
