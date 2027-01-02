<?php

/**
 * The draft and object-write carriers hold exactly what they were built with.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Value\PlannedAccountsCheck;
use OCA\OpenRegister\Service\Object\CorrectionAuditing;
use OCA\OpenRegister\Service\Object\DiscardDraftRequest;
use OCA\OpenRegister\Service\Object\DraftAddress;
use OCA\OpenRegister\Service\Object\DraftOwner;
use OCA\OpenRegister\Service\Object\DraftPromotion;
use OCA\OpenRegister\Service\Object\RemovedDraft;
use OCA\OpenRegister\Service\Object\UserDraftActivation;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use stdClass;

/**
 * The draft and object-write carriers hold exactly what they were built with.
 */
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(CorrectionAuditing::class)]
#[CoversClass(DiscardDraftRequest::class)]
#[CoversClass(DraftPromotion::class)]
#[CoversClass(PlannedAccountsCheck::class)]
#[CoversClass(UserDraftActivation::class)]
#[CoversClass(RemovedDraft::class)]
#[UsesClass(DraftOwner::class)]
#[UsesClass(DraftAddress::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\LockTerms::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\SoftDeletion::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\MagicMappingOptions::class)]
final class DraftCarrierValueObjectsTest extends TestCase {
	private function address(): DraftAddress {
		return new DraftAddress(
			register: $this->createMock(Register::class),
			schema: $this->createMock(Schema::class),
			draftId: 'draft-1',
		);
	}

	public function testCorrectionAuditingCarriesMapperAndLogger(): void {
		$mapper = $this->createMock(AuditTrailMapperInterface::class);
		$logger = $this->createMock(LoggerInterface::class);

		$auditing = new CorrectionAuditing(auditTrailMapper: $mapper, logger: $logger);

		self::assertSame($mapper, $auditing->auditTrailMapper);
		self::assertSame($logger, $auditing->logger);
	}

	public function testDiscardDraftRequestCarriesDestinationDraftAndOwner(): void {
		$owner   = DraftOwner::scoped('form', 'abc');
		$request = new DiscardDraftRequest(destination: ['register' => 'r'], draftId: 'd-1', owner: $owner);

		self::assertSame(['register' => 'r'], $request->destination);
		self::assertSame('d-1', $request->draftId);
		self::assertSame($owner, $request->owner);
	}

	public function testDraftPromotionDefaultsToNoChanges(): void {
		$address = $this->address();
		$owner   = DraftOwner::scoped('form', 'abc');

		$promotion = new DraftPromotion(address: $address, owner: $owner);

		self::assertSame($address, $promotion->address);
		self::assertSame($owner, $promotion->owner);
		self::assertSame([], $promotion->changes);
		self::assertSame(['x' => 1], (new DraftPromotion($address, $owner, ['x' => 1]))->changes);
	}

	public function testPlannedAccountsCheckDefaults(): void {
		$check = new PlannedAccountsCheck();

		self::assertNull($check->schema);
		self::assertInstanceOf(stdClass::class, $check->schemaObject);
		self::assertSame([], $check->plannedUsers);

		$full = new PlannedAccountsCheck(schema: 7, schemaObject: (object) ['a' => 1], plannedUsers: ['alice']);
		self::assertSame(7, $full->schema);
		self::assertSame(['alice'], $full->plannedUsers);
	}

	public function testUserDraftActivationCarriesAddressUserAndChanges(): void {
		$address = $this->address();
		$user    = $this->createMock(IUser::class);

		$activation = new UserDraftActivation(address: $address, user: $user, changes: ['k' => 'v']);

		self::assertSame($address, $activation->address);
		self::assertSame($user, $activation->user);
		self::assertSame(['k' => 'v'], $activation->changes);
		self::assertSame([], (new UserDraftActivation($address, $user))->changes);
	}

	public function testRemovedDraftCarriesDraftRegisterAndSchema(): void {
		$draft    = $this->createMock(ObjectEntity::class);
		$register = $this->createMock(Register::class);

		$removed = new RemovedDraft(draft: $draft, register: $register, schema: null);

		self::assertSame($draft, $removed->draft);
		self::assertSame($register, $removed->register);
		self::assertNull($removed->schema);
	}
}
