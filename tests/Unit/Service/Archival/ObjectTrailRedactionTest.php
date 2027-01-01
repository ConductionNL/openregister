<?php

/**
 * ObjectTrailRedaction tests: an object's earlier audit values go except the
 * kept properties, the act is recorded and the chain re-sealed; a value that
 * would survive refuses the whole redaction.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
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
use OCA\OpenRegister\Service\Archival\ObjectTrailRedaction;
use OCA\OpenRegister\Service\Archival\TrailRedactionRequest;
use OCA\OpenRegister\Service\Audit\AuditResealInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for ObjectTrailRedaction: the kept properties stay, the rest goes (openregister#2743).
 */
#[CoversClass(\OCA\OpenRegister\Service\Archival\ObjectTrailRedaction::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[CoversClass(\OCA\OpenRegister\Service\Archival\TrailRedactionRequest::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\AnonymisationAuthority::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\AnonymisationPlan::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\AnonymisedPayload::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\AuditDiffRedactionTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\AuditTrailAnonymisationTarget::class)]
class ObjectTrailRedactionTest extends TestCase {

	/**
	 * An expired report with a name, a citizen service number and a kept reference.
	 *
	 * @return ObjectEntity
	 */
	private static function report(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setId(7);
		$object->setUuid('u-7');
		$object->setObject(['id' => 'u-7', 'reference' => 'M-2026-001', 'naam' => 'Jan Jansen', 'bsn' => '123456782']);
		return $object;
	}//end report()

	/**
	 * The diffs a create and an update wrote, the update's @self naming the person too.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function diffs(): array {
		return [
			20 => ['reference' => ['old' => null, 'new' => 'M-2026-001'], 'naam' => ['old' => null, 'new' => 'Jan Jansen'], 'bsn' => ['old' => null, 'new' => '123456782']],
			22 => ['@self' => ['old' => ['name' => 'Jan Jansen'], 'new' => ['name' => 'Jan Jansen']], 'id' => ['old' => 'u-7', 'new' => 'u-7']],
		];
	}//end diffs()

	/**
	 * Kept properties and the id stay, every other value is redacted, the chain is re-sealed from the first rewrite.
	 *
	 * @return void
	 */
	public function testKeptPropertiesStayAndTheRestIsRedacted(): void {
		$store = $this->createMock(AuditDiffStoreInterface::class);
		$store->method('diffsOfObject')->with('u-7')->willReturn(self::diffs());
		$rewritten = [];
		$store->method('rewriteDiff')->willReturnCallback(function (int $id, array $changed) use (&$rewritten): void {
			$rewritten[$id] = $changed;
		});
		$act = null;
		$store->expects($this->once())->method('recordAct')->willReturnCallback(function (AuditTrail $entry) use (&$act): AuditTrail {
			$act = $entry;
			$entry->setId(30);
			return $entry;
		});
		$chain = $this->createMock(AuditResealInterface::class);
		$chain->method('verifyChain')->willReturn(['valid' => true, 'brokenAt' => null]);
		$chain->expects($this->once())->method('resealFrom')->with(20)->willReturn(['rechained' => 11, 'tombstonesPreserved' => 0]);

		(new ObjectTrailRedaction($store, $chain, $this->createMock(LoggerInterface::class)))->redactTrail(
			object: self::report(),
			redaction: new TrailRedactionRequest(
				profile: 'expiry.anonymised',
				keep: ['reference', 'id'],
				after: ['id' => 'u-7', 'reference' => 'M-2026-001', 'naam' => null, 'bsn' => null],
				job: 'expiry-sweep'
			)
		);

		$marker = AuditDiffRedactionTarget::REDACTED;
		$this->assertSame(
			[
				20 => ['reference' => ['old' => null, 'new' => 'M-2026-001'], 'naam' => ['old' => $marker, 'new' => $marker], 'bsn' => ['old' => $marker, 'new' => $marker]],
				22 => ['@self' => ['old' => $marker, 'new' => $marker], 'id' => ['old' => 'u-7', 'new' => 'u-7']],
			],
			$rewritten
		);
		$this->assertSame('job:expiry-sweep', $act->getUser());
		$this->assertSame(['naam', 'bsn', '@self'], $act->getChanged()['anonymisation']['properties']);
		$this->assertSame(['reference', 'id'], $act->getChanged()['anonymisation']['kept']);
		$this->assertStringNotContainsString('Jansen', (string)json_encode($act->getChanged()));
	}//end testKeptPropertiesStayAndTheRestIsRedacted()

	/**
	 * A removed value left under a kept property refuses the whole redaction: nothing is rewritten.
	 *
	 * @return void
	 */
	public function testARemovedValueUnderAKeptPropertyRefusesAndRewritesNothing(): void {
		$store = $this->createMock(AuditDiffStoreInterface::class);
		$store->method('diffsOfObject')->willReturn([20 => ['reference' => ['old' => null, 'new' => 'Jan Jansen'], 'naam' => ['old' => null, 'new' => 'Jan Jansen']]]);
		$store->expects($this->never())->method('rewriteDiff');
		$store->expects($this->never())->method('recordAct');
		$chain = $this->createMock(AuditResealInterface::class);
		$chain->method('verifyChain')->willReturn(['valid' => true, 'brokenAt' => null]);
		$chain->expects($this->never())->method('resealFrom');

		$this->expectException(RuntimeException::class);
		(new ObjectTrailRedaction($store, $chain, $this->createMock(LoggerInterface::class)))->redactTrail(
			object: self::report(),
			redaction: new TrailRedactionRequest(
				profile: 'expiry.anonymised',
				keep: ['reference', 'id'],
				after: ['id' => 'u-7', 'reference' => 'M-2026-001'],
				job: 'expiry-sweep'
			)
		);
	}//end testARemovedValueUnderAKeptPropertyRefusesAndRewritesNothing()

	/**
	 * An object whose trail holds nothing outside the kept list records no act.
	 *
	 * @return void
	 */
	public function testNothingToRedactRecordsNoAct(): void {
		$store = $this->createMock(AuditDiffStoreInterface::class);
		$store->method('diffsOfObject')->willReturn([20 => ['reference' => ['old' => null, 'new' => 'M-2026-001']]]);
		$store->expects($this->never())->method('recordAct');

		(new ObjectTrailRedaction($store, $this->createMock(AuditResealInterface::class), $this->createMock(LoggerInterface::class)))->redactTrail(
			object: self::report(),
			redaction: new TrailRedactionRequest(profile: 'expiry.anonymised', keep: ['reference', 'id'])
		);
		$this->addToAssertionCount(1);
	}//end testNothingToRedactRecordsNoAct()
}//end class
