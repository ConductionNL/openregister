<?php

/**
 * DraftTrailRedaction tests: a removed draft's audit values are redacted, the
 * act is recorded under the remover and the chain re-sealed; a failure is
 * logged without values and never thrown.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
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

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\AuditDiffStoreInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Archival\AuditDiffRedactionTarget;
use OCA\OpenRegister\Service\Archival\AuditTrailAnonymisationTarget;
use OCA\OpenRegister\Service\Audit\AuditResealInterface;
use OCA\OpenRegister\Service\Archival\DraftTrailRedaction;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for DraftTrailRedaction.
 */
#[CoversClass(\OCA\OpenRegister\Service\Archival\DraftTrailRedaction::class)]
#[CoversClass(\OCA\OpenRegister\Service\Archival\ObjectTrailRedaction::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\TrailRedactionRequest::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\AnonymisationAuthority::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\AnonymisationPlan::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\AnonymisedPayload::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\AuditDiffRedactionTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\AuditTrailAnonymisationTarget::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class DraftTrailRedactionTest extends TestCase {

	/**
	 * The draft every test removes.
	 *
	 * @var string
	 */
	private const UUID = 'd0000000-0000-4000-8000-000000000001';

	/**
	 * A draft with a payload.
	 *
	 * @return ObjectEntity
	 */
	private function draft(): ObjectEntity {
		$draft = new ObjectEntity();
		$draft->setId(42);
		$draft->setUuid(self::UUID);
		$draft->setObject(['name' => 'J. Jansen', 'email' => 'jan@example.nl']);
		return $draft;
	}//end draft()

	/**
	 * A chain that verifies valid and re-seals.
	 *
	 * @return AuditResealInterface
	 */
	private function chain(?int $resealFrom): AuditResealInterface {
		$chain = $this->createMock(AuditResealInterface::class);
		$chain->method('verifyChain')->willReturn(['valid' => true, 'brokenAt' => null]);
		if ($resealFrom === null) {
			$chain->expects($this->never())->method('resealFrom');
		} else {
			$chain->expects($this->once())->method('resealFrom')->with($resealFrom)->willReturn(['rechained' => 3, 'tombstonesPreserved' => 0]);
		}

		return $chain;
	}//end chain()

	/**
	 * Every value of every entry goes, also one typed and cleared; the act names the user.
	 *
	 * @return void
	 */
	public function testEveryValueOfEveryEntryIsRedactedAndTheActNamesTheUser(): void {
		$store = $this->createMock(AuditDiffStoreInterface::class);
		$store->method('diffsOfObject')->with(self::UUID)->willReturn([
			11 => ['name' => ['old' => null, 'new' => 'Jan Jansen'], 'phone' => ['old' => null, 'new' => '0612345678']],
			14 => ['name' => ['old' => 'Jan Jansen', 'new' => 'J. Jansen'], 'phone' => ['old' => '0612345678', 'new' => null]],
		]);
		$rewritten = [];
		$store->method('rewriteDiff')->willReturnCallback(function (int $id, array $changed) use (&$rewritten): void {
			$rewritten[$id] = $changed;
		});
		$act = null;
		$store->expects($this->once())->method('recordAct')->willReturnCallback(function (AuditTrail $entry) use (&$act): AuditTrail {
			$act = $entry;
			$entry->setId(15);
			return $entry;
		});
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('sanne');
		$user->method('getDisplayName')->willReturn('Sanne de Vries');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$done = (new DraftTrailRedaction($store, $this->chain(resealFrom: 11), $this->createMock(LoggerInterface::class), $session))->redact(draft: $this->draft());

		$this->assertTrue($done);
		$marker = AuditDiffRedactionTarget::REDACTED;
		$this->assertSame(
			[
				11 => ['name' => ['old' => $marker, 'new' => $marker], 'phone' => ['old' => $marker, 'new' => $marker]],
				14 => ['name' => ['old' => $marker, 'new' => $marker], 'phone' => ['old' => $marker, 'new' => $marker]],
			],
			$rewritten
		);
		$this->assertSame(AuditTrailAnonymisationTarget::ACTION, $act->getAction());
		$this->assertSame('sanne', $act->getUser());
		$this->assertSame(DraftTrailRedaction::PROFILE, $act->getChanged()['anonymisation']['decision']);
		$this->assertStringNotContainsString('Jansen', (string)json_encode($act->getChanged()));
	}//end testEveryValueOfEveryEntryIsRedactedAndTheActNamesTheUser()

	/**
	 * A draft removed by a job names the job.
	 *
	 * @return void
	 */
	public function testARemovingJobIsNamed(): void {
		$store = $this->createMock(AuditDiffStoreInterface::class);
		$store->method('diffsOfObject')->willReturn([3 => ['name' => ['old' => null, 'new' => 'Jan Jansen']]]);
		$act = null;
		$store->method('recordAct')->willReturnCallback(function (AuditTrail $entry) use (&$act): AuditTrail {
			$act = $entry;
			return $entry;
		});

		(new DraftTrailRedaction($store, $this->chain(resealFrom: 3), $this->createMock(LoggerInterface::class)))->redact(draft: $this->draft(), job: 'draft-expiry');

		$this->assertSame('job:draft-expiry', $act->getUser());
	}//end testARemovingJobIsNamed()

	/**
	 * A draft that left nothing in the trail records no act.
	 *
	 * @return void
	 */
	public function testNothingInTheTrailRecordsNoAct(): void {
		$store = $this->createMock(AuditDiffStoreInterface::class);
		$store->method('diffsOfObject')->willReturn([]);
		$store->expects($this->never())->method('recordAct');

		$this->assertTrue((new DraftTrailRedaction($store, $this->chain(resealFrom: null), $this->createMock(LoggerInterface::class)))->redact(draft: $this->draft()));
	}//end testNothingInTheTrailRecordsNoAct()

	/**
	 * A failing re-seal is logged with identifiers only and not thrown.
	 *
	 * @return void
	 */
	public function testAFailureIsLoggedWithoutValuesAndNotThrown(): void {
		$store = $this->createMock(AuditDiffStoreInterface::class);
		$store->method('diffsOfObject')->willReturn([3 => ['name' => ['old' => null, 'new' => 'Jan Jansen']]]);
		$store->method('recordAct')->willReturnArgument(0);
		$chain = $this->createMock(AuditResealInterface::class);
		$chain->method('verifyChain')->willReturn(['valid' => true, 'brokenAt' => null]);
		$chain->method('resealFrom')->willThrowException(new RuntimeException('lock Jan Jansen'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			$this->anything(),
			['uuid' => self::UUID, 'error' => RuntimeException::class]
		);

		$this->assertFalse((new DraftTrailRedaction($store, $chain, $logger))->redact(draft: $this->draft()));
	}//end testAFailureIsLoggedWithoutValuesAndNotThrown()
}//end class
