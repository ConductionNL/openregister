<?php

/**
 * The audit entries of a held change and its rejection (approval-workflow).
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Listener\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/approval-workflow/spec.md#requirement-a-gated-new-record-does-not-exist-until-it-is-approved
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener\Support;

use OCA\OpenRegister\Db\AuditTrail\AuditedChange;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Listener\Support\HeldChangeAudit;
use OCA\OpenRegister\Listener\Support\HeldChangeFacts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * HeldChangeAudit writes one `held` or `rejected` entry with the facts as marks,
 * and a write that fails is logged instead of thrown.
 */
#[CoversClass(HeldChangeAudit::class)]
#[CoversClass(HeldChangeFacts::class)]
final class HeldChangeAuditTest extends TestCase {

	/**
	 * A held change is written as a `held` entry on the record with the submitter, chain and pending change.
	 *
	 * @return void
	 */
	public function testAHeldChangeIsWrittenWithItsSubmitter(): void {
		$record  = $this->record();
		$written = $this->capture();

		$audit = new HeldChangeAudit(auditTrails: $written['mapper'], logger: $this->createStub(LoggerInterface::class));
		$audit->held(record: $record, facts: (new HeldChangeFacts(chainKey: 'permit-chain', draftKey: 'draft-7'))->by(actor: 'anna'));

		$change = $written['changes'][0];
		self::assertCount(1, $written['changes']);
		self::assertSame('held', $change->action);
		self::assertNull($change->old);
		self::assertSame($record->getUuid(), $change->new->getUuid());
		self::assertArrayNotHasKey('iban', $change->new->getObject(), 'a held update never lists the stored record as changed');
		self::assertSame(
			['chain' => 'permit-chain', 'pendingChange' => 'draft-7', 'submittedBy' => 'anna'],
			$change->details->marks
		);
	}//end testAHeldChangeIsWrittenWithItsSubmitter()

	/**
	 * A rejection is written as a `rejected` entry with the reviewer and the reason.
	 *
	 * @return void
	 */
	public function testARejectionIsWrittenWithItsReviewerAndReason(): void {
		$record  = $this->record();
		$written = $this->capture();

		$audit = new HeldChangeAudit(auditTrails: $written['mapper'], logger: $this->createStub(LoggerInterface::class));
		$audit->rejected(
			record: $record,
			facts: (new HeldChangeFacts(chainKey: 'permit-chain', draftKey: 'draft-7'))->by(actor: 'bram')->because(reason: 'Incomplete')
		);

		$change = $written['changes'][0];
		self::assertSame('rejected', $change->action);
		self::assertSame(
			['chain' => 'permit-chain', 'pendingChange' => 'draft-7', 'rejectedBy' => 'bram', 'reason' => 'Incomplete'],
			$change->details->marks
		);
		self::assertArrayNotHasKey('submittedBy', $change->details->marks);
	}//end testARejectionIsWrittenWithItsReviewerAndReason()

	/**
	 * An entry that cannot be written is logged as a warning and never thrown to the gate.
	 *
	 * @return void
	 */
	public function testAFailedWriteIsLoggedAndNotThrown(): void {
		$mapper = $this->createMock(AuditTrailMapperInterface::class);
		$mapper->expects(self::once())->method('recordChange')->willThrowException(new RuntimeException('database gone'));

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with(
			self::stringContains('could not be written'),
			self::callback(
				static fn (array $context): bool => $context['action'] === 'rejected'
					&& $context['object'] === 'record-1'
					&& $context['error'] === 'database gone'
			)
		);

		$audit = new HeldChangeAudit(auditTrails: $mapper, logger: $logger);
		$audit->rejected(record: $this->record(), facts: new HeldChangeFacts(chainKey: 'permit-chain', draftKey: 'draft-7'));
	}//end testAFailedWriteIsLoggedAndNotThrown()

	/**
	 * Without an actor or reason the marks still name them, as null.
	 *
	 * @return void
	 */
	public function testFactsWithoutActorCarryNull(): void {
		$facts = new HeldChangeFacts(chainKey: 'c', draftKey: 'd');

		self::assertSame(['chain' => 'c', 'pendingChange' => 'd', 'submittedBy' => null], $facts->marks(action: 'held'));
		self::assertSame(
			['chain' => 'c', 'pendingChange' => 'd', 'rejectedBy' => null, 'reason' => null],
			$facts->marks(action: 'rejected')
		);
	}//end testFactsWithoutActorCarryNull()

	/**
	 * A record with a uuid.
	 *
	 * @return ObjectEntity
	 */
	private function record(): ObjectEntity {
		$record = new ObjectEntity();
		$record->setUuid('record-1');
		$record->setObject(['iban' => 'NL02STORED']);

		return $record;
	}//end record()

	/**
	 * A mapper that keeps every change it is asked to record.
	 *
	 * @return array{mapper: AuditTrailMapperInterface, changes: \ArrayObject<int, AuditedChange>}
	 */
	private function capture(): array {
		$changes = new \ArrayObject();
		$mapper  = $this->createStub(AuditTrailMapperInterface::class);
		$mapper->method('recordChange')->willReturnCallback(
			static function (AuditedChange $change) use ($changes): \OCA\OpenRegister\Db\AuditTrail {
				$changes[] = $change;

				return new \OCA\OpenRegister\Db\AuditTrail();
			}
		);

		return ['mapper' => $mapper, 'changes' => $changes];
	}//end capture()
}//end class
