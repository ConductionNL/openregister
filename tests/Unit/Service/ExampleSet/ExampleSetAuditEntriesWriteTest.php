<?php

/**
 * An example set's audit entry is written once per run, refused without its object, reported when the write fails,
 * and found lost when its row is gone.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/example-sets/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetAuditEntries;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRow;
use OCA\OpenRegister\Service\WriteCause;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

final class ExampleSetAuditEntriesWriteTest extends TestCase {

	private const CASE = '5a0c2f1e-8b7d-4c3a-9e1f-2d4b6a8c0e12';

	/**
	 * The audit trail store.
	 *
	 * @var AuditTrailMapperInterface&MockObject
	 */
	private AuditTrailMapperInterface&MockObject $trails;

	/**
	 * The object layer.
	 *
	 * @var ObjectOperationsInterface&MockObject
	 */
	private ObjectOperationsInterface&MockObject $objects;

	/**
	 * The part under test.
	 *
	 * @var ExampleSetAuditEntries
	 */
	private ExampleSetAuditEntries $entries;

	protected function setUp(): void {
		$this->trails  = $this->createMock(AuditTrailMapperInterface::class);
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$fatima = $this->createMock(IUser::class);
		$fatima->method('getDisplayName')->willReturn('Fatima el Amrani');
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnMap([['fatima', $fatima], ['ghost', null]]);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnMap(
			[
				[AuditTrailMapperInterface::class, $this->trails],
				[\OCA\OpenRegister\Kernel\Contracts\Core\Audit\ObjectActionsInterface::class, $this->trails],
				[\OCA\OpenRegister\Kernel\Contracts\Core\Audit\RowStoreInterface::class, $this->trails],
				[\OCA\OpenRegister\Kernel\Contracts\Core\Audit\AuditReaderInterface::class, $this->trails],
				[ObjectOperationsInterface::class, $this->objects],
				[IUserManager::class, $users],
			]
		);
		$this->entries = new ExampleSetAuditEntries(container: $container);
	}//end setUp()

	private function row(string $user = 'fatima'): ExampleSetRow {
		return new ExampleSetRow(
			app: 'dossiq',
			key: 'kapvergunning-opened',
			data: [
				'object' => self::CASE,
				'action' => 'update',
				'user' => $user,
				'at' => '2026-11-03T10:15:00+01:00',
				'changed' => ['status' => ['old' => 'nieuw', 'new' => 'open']],
			]
		);
	}//end row()

	private function theCase(): ObjectEntity {
		$case = new ObjectEntity();
		$case->setId(41);
		$case->setUuid(self::CASE);
		$case->setRegister('3');
		$case->setSchema('12');

		return $case;
	}//end theCase()

	public function testTheEntryIsWrittenOnTheObjectAsAnImport(): void {
		$this->objects->method('find')->willReturn($this->theCase());
		$this->trails->method('findObjectActions')->willReturn([]);
		$written = null;
		$this->trails->expects($this->once())->method('insertAuditTrails')->willReturnCallback(
			static function (array $entries) use (&$written): array {
				$written = $entries[0];
				$stored  = clone $written;
				$stored->setId(900);

				return [$stored];
			}
		);

		self::assertSame(['error' => '', 'entry' => ['id' => 900, 'object' => self::CASE]], $this->entries->write($this->row()));
		self::assertInstanceOf(AuditTrail::class, $written);
		self::assertSame(self::CASE, $written->getObjectUuid());
		self::assertSame(41, $written->getObject());
		self::assertSame(3, $written->getRegister());
		self::assertSame(12, $written->getSchema());
		self::assertSame('Fatima el Amrani', $written->getUserName());
		self::assertSame(WriteCause::IMPORT, $written->getCause());
		self::assertSame('example-set:dossiq/kapvergunning-opened', $written->getCauseRun());
		self::assertSame('2026-11-03T09:15:00+00:00', $written->getCreated()->setTimezone(new \DateTimeZone('UTC'))->format(DATE_ATOM));
	}//end testTheEntryIsWrittenOnTheObjectAsAnImport()

	public function testAnAccountWithoutADisplayNameIsNamedByItsId(): void {
		$this->objects->method('find')->willReturn($this->theCase());
		$this->trails->method('findObjectActions')->willReturn([]);
		$this->trails->method('insertAuditTrails')->willReturnCallback(
			static function (array $entries): array {
				self::assertSame('ghost', $entries[0]->getUserName());
				$entries[0]->setId(901);

				return $entries;
			}
		);

		self::assertSame(901, $this->entries->write($this->row(user: 'ghost'))['entry']['id']);
	}//end testAnAccountWithoutADisplayNameIsNamedByItsId()

	public function testARerunFindsItsEarlierEntryAndWritesNothing(): void {
		$this->objects->method('find')->willReturn($this->theCase());
		$other = new AuditTrail();
		$other->setId(5);
		$other->setCauseRun('example-set:dossiq/another');
		$mine = new AuditTrail();
		$mine->setId(7);
		$mine->setCauseRun('example-set:dossiq/kapvergunning-opened');
		$this->trails->method('findObjectActions')->willReturn([$other, $mine]);
		$this->trails->expects($this->never())->method('insertAuditTrails');

		self::assertSame(7, $this->entries->write($this->row())['entry']['id']);
	}//end testARerunFindsItsEarlierEntryAndWritesNothing()

	public function testWithoutItsObjectTheEntryIsRefused(): void {
		$this->objects->method('find')->willThrowException(new DoesNotExistException('gone'));
		$this->trails->expects($this->never())->method('insertAuditTrails');

		self::assertSame(['error' => 'no object "' . self::CASE . '" to give the entry', 'entry' => null], $this->entries->write($this->row()));
	}//end testWithoutItsObjectTheEntryIsRefused()

	public function testAFailedWriteIsReportedNotThrown(): void {
		$this->objects->method('find')->willReturn($this->theCase());
		$this->trails->method('findObjectActions')->willReturn([]);
		$this->trails->method('insertAuditTrails')->willThrowException(new RuntimeException('audit table locked'));

		self::assertSame(['error' => 'audit table locked', 'entry' => null], $this->entries->write($this->row()));
	}//end testAFailedWriteIsReportedNotThrown()

	public function testAnEntryWhoseRowIsGoneIsLost(): void {
		$this->trails->method('find')->willReturnCallback(
			static function (int $id): AuditTrail {
				if ($id === 900) {
					return new AuditTrail();
				}

				throw new DoesNotExistException('gone');
			}
		);

		self::assertFalse($this->entries->lost(['id' => 900]));
		self::assertTrue($this->entries->lost(['id' => 901]));
		self::assertSame('removed', $this->entries->revert(['id' => 900]));
	}//end testAnEntryWhoseRowIsGoneIsLost()
}//end class
