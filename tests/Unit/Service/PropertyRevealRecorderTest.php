<?php

/**
 * PropertyRevealRecorderTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\PropertyRevealRecorder;
use OCA\OpenRegister\Service\ProtectedPropertyRead;
use OCA\OpenRegister\Service\Rbac\RevealCollector;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A reveal of an audited protected property is recorded for the signed-in user;
 * an unaudited or explicit-reveal property records nothing; and recording never
 * blocks the read.
 *
 * @spec openspec/specs/row-field-level-security/spec.md#requirement-a-protected-property-can-audit-every-reveal
 */
class PropertyRevealRecorderTest extends TestCase {

	/**
	 * Build a recorder for a signed-in user over a real collector.
	 *
	 * @param RevealCollector|null $collector The collector, or null for none.
	 * @param LoggerInterface|null $logger    The logger; a mock when null.
	 *
	 * @return PropertyRevealRecorder
	 */
	private function recorder(?RevealCollector $collector, ?LoggerInterface $logger=null): PropertyRevealRecorder {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new PropertyRevealRecorder($session, ($logger ?? $this->createMock(LoggerInterface::class)), $collector);
	}//end recorder()

	/**
	 * Build the read of one property that survived the read filter.
	 *
	 * @param mixed                $authorization The property's authorization block.
	 * @param array<string, mixed> $object        The object read.
	 *
	 * @return ProtectedPropertyRead
	 */
	private function read(mixed $authorization, array $object): ProtectedPropertyRead {
		$schema = new Schema();
		$schema->setId(7);

		return new ProtectedPropertyRead(schema: $schema, property: 'bsn', authorization: $authorization, object: $object);
	}//end read()

	/**
	 * An audited property is recorded once, with the user, the object, the property and the schema.
	 *
	 * @return void
	 */
	public function testAuditedPropertyIsRecordedOncePerRequest(): void {
		$collector = new RevealCollector();
		$recorder  = $this->recorder(collector: $collector);
		$read      = $this->read(authorization: ['audit' => true], object: ['uuid' => 'obj-1']);

		$recorder->record(read: $read);
		$recorder->record(read: $read);

		$entries = $collector->take();
		self::assertCount(1, $entries);
		self::assertSame('alice', $entries[0]['user']);
		self::assertSame('obj-1', $entries[0]['object']);
		self::assertSame('bsn', $entries[0]['property']);
		self::assertSame(7, $entries[0]['schema']);
	}//end testAuditedPropertyIsRecordedOncePerRequest()

	/**
	 * The object is named by id first, then uuid, then the `@self` block.
	 *
	 * @return void
	 */
	public function testObjectIsNamedByIdThenUuidThenSelf(): void {
		$collector = new RevealCollector();
		$recorder  = $this->recorder(collector: $collector);

		$recorder->record(read: $this->read(authorization: ['audit' => true], object: ['id' => 'by-id', 'uuid' => 'by-uuid']));
		$recorder->record(read: $this->read(authorization: ['audit' => true], object: ['@self' => ['id' => 'by-self']]));

		self::assertSame(['by-id', 'by-self'], array_column($collector->take(), 'object'));
	}//end testObjectIsNamedByIdThenUuidThenSelf()

	/**
	 * Without the audit flag, with an explicit-reveal block, or without a collector, nothing is recorded.
	 *
	 * @return void
	 */
	public function testUnauditedExplicitAndCollectorlessReadsRecordNothing(): void {
		$collector = new RevealCollector();
		$recorder  = $this->recorder(collector: $collector);

		$recorder->record(read: $this->read(authorization: ['audit' => false], object: ['uuid' => 'a']));
		$recorder->record(read: $this->read(authorization: null, object: ['uuid' => 'b']));
		$recorder->record(read: $this->read(authorization: ['reveal' => 'explicit', 'audit' => true], object: ['uuid' => 'c']));
		$this->recorder(collector: null)->record(read: $this->read(authorization: ['audit' => true], object: ['uuid' => 'd']));

		self::assertSame([], $collector->take());
		self::assertFalse($recorder->isAudited(authorization: ['reveal' => 'explicit', 'audit' => true]));
		self::assertTrue($recorder->isAudited(authorization: ['audit' => true]));
	}//end testUnauditedExplicitAndCollectorlessReadsRecordNothing()

	/**
	 * A failing collector is logged and never reaches the reader.
	 *
	 * @return void
	 */
	public function testFailingCollectorIsLoggedAndTheReadIsUnaffected(): void {
		$collector = $this->createMock(RevealCollector::class);
		$collector->method('isAudited')->willReturn(true);
		$collector->method('recordReveal')->willThrowException(new \RuntimeException('out of rows'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with(
			self::stringContains('Could not record a reveal'),
			self::callback(static fn (array $context): bool => $context['property'] === 'bsn' && $context['error'] === 'out of rows')
		);

		$this->recorder(collector: $collector, logger: $logger)->record(read: $this->read(authorization: ['audit' => true], object: ['uuid' => 'x']));
	}//end testFailingCollectorIsLoggedAndTheReadIsUnaffected()

	/**
	 * An administrator's bypassed read counts only the audited properties present on the object.
	 *
	 * @return void
	 */
	public function testBypassedReadCountsAuditedPresentPropertiesInARunningProcess(): void {
		$collector = $this->createMock(RevealCollector::class);
		$collector->method('inProcess')->willReturn(true);
		$collector->method('isAudited')->willReturnCallback(static fn (?array $rules): bool => ($rules['audit'] ?? false) === true);
		$collector->expects(self::once())->method('countProcessReveals')->with(1);

		$this->recorder(collector: $collector)->countBypassed(
			authorizations: ['bsn' => ['audit' => true], 'iban' => ['audit' => true], 'note' => ['audit' => false]],
			object: ['bsn' => '123', 'note' => 'x']
		);
	}//end testBypassedReadCountsAuditedPresentPropertiesInARunningProcess()

	/**
	 * Without a running process nothing is counted.
	 *
	 * @return void
	 */
	public function testBypassedReadCountsNothingOutsideAProcess(): void {
		$collector = $this->createMock(RevealCollector::class);
		$collector->method('inProcess')->willReturn(false);
		$collector->expects(self::never())->method('countProcessReveals');

		$this->recorder(collector: $collector)->countBypassed(authorizations: ['bsn' => ['audit' => true]], object: ['bsn' => '1']);
	}//end testBypassedReadCountsNothingOutsideAProcess()
}//end class
