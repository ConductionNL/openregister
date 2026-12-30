<?php

/**
 * Tests of six read-only carriers in lib/Controller/Support whose constructors no covering test ran:
 * each keeps exactly what it was given and refuses a later write.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Error;
use OCA\OpenRegister\Controller\Support\CopyRun;
use OCA\OpenRegister\Controller\Support\DerivedLineage;
use OCA\OpenRegister\Controller\Support\MachineCredentialGrantServices;
use OCA\OpenRegister\Controller\Support\MachineCredentialPlatformServices;
use OCA\OpenRegister\Controller\Support\MachineCredentialsServices;
use OCA\OpenRegister\Controller\Support\ObjectCreate;
use OCA\OpenRegister\Controller\Support\ObjectCreateControls;
use OCA\OpenRegister\Controller\Support\PersonalTokenGrantCallers;
use OCA\OpenRegister\Controller\Support\PersonalTokenGrantIssuing;
use OCA\OpenRegister\Controller\Support\PersonalTokenGrantPreviewing;
use OCA\OpenRegister\Controller\Support\PersonalTokenGrantsServices;
use OCA\OpenRegister\Controller\Support\RecordImportTargets;
use OCA\OpenRegister\Controller\Support\TaskCompletionCommand;
use OCA\OpenRegister\Controller\Support\WriteCaller;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditEntryWriterInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Authorization\AppPasswordIssuerInterface;
use OCA\OpenRegister\Service\Authorization\MachineCredentialService;
use OCA\OpenRegister\Service\Rbac\PermissionCatalogueInterface;
use OCA\OpenRegister\Service\Rbac\PersonalTokenGrantBinder;
use OCA\OpenRegister\Service\Rbac\PersonalTokenGrantStore;
use OCA\OpenRegister\Service\Rbac\TokenGrantSource;
use OCA\OpenRegister\Service\Rbac\TokenGrantValidator;
use OCA\OpenRegister\Service\Task\TaskAnswer;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Controller\Support\CopyRun::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\DerivedLineage::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\MachineCredentialGrantServices::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\MachineCredentialPlatformServices::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\MachineCredentialsServices::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\PersonalTokenGrantsServices::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\PersonalTokenGrantCallers::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\PersonalTokenGrantIssuing::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\PersonalTokenGrantPreviewing::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\RecordImportTargets::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\TaskCompletionCommand::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectCreate::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectCreateControls::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\WriteCaller::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskAnswer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskAnswerPayload::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class ControllerSupportSixCarriersTest extends TestCase {

	/**
	 * A copy run keeps the source object, the create step and the included properties.
	 *
	 * @return void
	 */
	public function testACopyRunKeepsSourceCreateAndInclude(): void {
		$source = new ObjectEntity();
		$create = new ObjectCreate(
			['title' => 'x'],
			['register' => 1, 'schema' => 2],
			$this->createMock(ObjectOperationsInterface::class),
			new ObjectCreateControls($this->createMock(IRequest::class), new WriteCaller([], true))
		);
		$run    = new CopyRun($source, $create, ['title', 'owner']);

		$this->assertSame($source, $run->source);
		$this->assertSame($create, $run->create);
		$this->assertSame(['title', 'owner'], $run->include);

		$this->expectException(Error::class);
		$run->include = [];
	}

	/**
	 * A derived lineage keeps the source, the created object and the inherited fields.
	 *
	 * @return void
	 */
	public function testADerivedLineageKeepsItsParts(): void {
		$source  = new ObjectEntity();
		$created = new ObjectEntity();
		$lineage = new DerivedLineage($source, $created, ['zaaktype' => 'z-1']);

		$this->assertSame($source, $lineage->source);
		$this->assertSame($created, $lineage->created);
		$this->assertSame(['zaaktype' => 'z-1'], $lineage->inherited);

		$this->expectException(Error::class);
		$lineage->created = $source;
	}

	/**
	 * The machine-credentials bundle hands out the very services it was built with.
	 *
	 * @return void
	 */
	public function testMachineCredentialsServicesKeepEveryService(): void {
		$accounts  = $this->createMock(MachineCredentialService::class);
		$passwords = $this->createMock(AppPasswordIssuerInterface::class);
		$grants    = $this->createMock(PersonalTokenGrantStore::class);
		$validator = $this->createMock(TokenGrantValidator::class);
		$catalogue = $this->createMock(PermissionCatalogueInterface::class);
		$groups    = $this->createMock(IGroupManager::class);
		$users     = $this->createMock(IUserManager::class);
		$trail     = $this->createMock(AuditEntryWriterInterface::class);
		$logger    = $this->createMock(LoggerInterface::class);

		$services = new MachineCredentialsServices(
			$accounts,
			$passwords,
			new MachineCredentialGrantServices($grants, $validator, $catalogue),
			new MachineCredentialPlatformServices($groups, $users, $trail, $logger)
		);

		$this->assertSame(
			[$accounts, $passwords, $grants, $validator, $catalogue, $groups, $users, $trail, $logger],
			[
				$services->accounts,
				$services->passwords,
				$services->grants->store,
				$services->grants->validator,
				$services->grants->catalogue,
				$services->platform->groups,
				$services->platform->users,
				$services->platform->trail,
				$services->platform->logger,
			]
		);
	}

	/**
	 * The personal-token-grants bundle keeps its required services and leaves the optional ones null.
	 *
	 * @return void
	 */
	public function testPersonalTokenGrantsServicesDefaultTheOptionalOnesToNull(): void {
		$store     = $this->createMock(PersonalTokenGrantStore::class);
		$binder    = $this->createMock(PersonalTokenGrantBinder::class);
		$source    = $this->createMock(TokenGrantSource::class);
		$validator = $this->createMock(TokenGrantValidator::class);
		$catalogue = $this->createMock(PermissionCatalogueInterface::class);
		$schemas   = $this->createMock(SchemaMapperInterface::class);

		$services = new PersonalTokenGrantsServices(
			$store,
			new PersonalTokenGrantCallers($binder, $source),
			new PersonalTokenGrantIssuing($validator, $catalogue),
			new PersonalTokenGrantPreviewing(schemas: $schemas)
		);

		$this->assertSame(
			[$store, $binder, $source, $validator, $catalogue],
			[$services->store, $services->callers->binder, $services->callers->source, $services->issuing->validator, $services->issuing->catalogue]
		);
		$this->assertNull($services->callers->tokenProvider);
		$this->assertNull($services->previewing->gate);
		$this->assertSame($schemas, $services->previewing->schemas);
		$this->assertNull($services->previewing->preview);
		$this->assertNull((new PersonalTokenGrantsServices($store, $services->callers, $services->issuing))->previewing->schemas);
	}

	/**
	 * The record-import targets keep the register and schema mappers.
	 *
	 * @return void
	 */
	public function testRecordImportTargetsKeepBothMappers(): void {
		$registers = $this->createMock(RegisterMapperInterface::class);
		$schemas   = $this->createMock(SchemaMapperInterface::class);
		$targets   = new RecordImportTargets($registers, $schemas);

		$this->assertSame($registers, $targets->registers);
		$this->assertSame($schemas, $targets->schemas);

		$this->expectException(Error::class);
		$targets->schemas = $this->createMock(SchemaMapperInterface::class);
	}

	/**
	 * A task completion command keeps the uuid, the answer and the free-form data.
	 *
	 * @return void
	 */
	public function testATaskCompletionCommandKeepsItsParts(): void {
		$answer  = new TaskAnswer('approved', 'Looks good');
		$command = new TaskCompletionCommand('t-1', $answer, ['score' => 4]);

		$this->assertSame('t-1', $command->uuid);
		$this->assertSame($answer, $command->answer);
		$this->assertSame(['score' => 4], $command->data);

		$this->expectException(Error::class);
		$command->uuid = 't-2';
	}
}//end class
