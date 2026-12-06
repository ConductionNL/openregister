<?php

/**
 * SubjectObjectWriterTest
 *
 * Direct tests of {@see \OCA\OpenRegister\Service\Gdpr\Subject\SubjectObjectWriter},
 * the write half of a data-subject request: attribution to the DSAR processing
 * activity, the scoped save, the logged failure and the acting user.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Gdpr\Subject;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\DsarService;
use OCA\OpenRegister\Service\Gdpr\Subject\SubjectObjectWriter;
use OCA\OpenRegister\Service\Gdpr\Subject\SubjectWriteLabel;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Attribution, scoped save, logged failure and the acting user of a subject write.
 */
final class SubjectObjectWriterTest extends TestCase {

	/** @var ObjectOperationsInterface&MockObject */
	private ObjectOperationsInterface $objects;

	/** @var DsarService&MockObject */
	private DsarService $dsar;

	/** @var IUserSession&MockObject */
	private IUserSession $session;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	private SubjectObjectWriter $writer;

	/**
	 * Build the writer over mocked collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$this->dsar    = $this->createMock(DsarService::class);
		$this->session = $this->createMock(IUserSession::class);
		$this->logger  = $this->createMock(LoggerInterface::class);
		$this->writer  = new SubjectObjectWriter($this->objects, $this->dsar, $this->session, $this->logger);
	}//end setUp()

	/**
	 * A configured DSAR activity is stamped on the object; without one the object keeps its own.
	 *
	 * @return void
	 */
	public function testAttributeStampsTheDsarActivity(): void {
		$this->dsar->method('getDsarProcessingActivityUuid')->willReturnOnConsecutiveCalls('activity-1', null);
		$object = new ObjectEntity();
		$object->setProcessingActivityId('own');

		$this->writer->attribute(object: $object);
		$this->assertSame('activity-1', $object->getProcessingActivityId());

		$other = new ObjectEntity();
		$other->setProcessingActivityId('own');
		$this->writer->attribute(object: $other);
		$this->assertSame('own', $other->getProcessingActivityId());
	}//end testAttributeStampsTheDsarActivity()

	/**
	 * Save targets the object's own register and schema, with RBAC and multitenancy on.
	 *
	 * @return void
	 */
	public function testSaveIsScopedToTheObjectsTable(): void {
		$object = $this->object();
		$this->objects->expects($this->once())->method('saveObject')
			->willReturnCallback(
				function (ObjectEntity $saved, ObjectSaveOptions $options, bool $_rbac, bool $_multitenancy) use ($object): ObjectEntity {
					$this->assertSame($object, $saved);
					$this->assertSame('7', (string) $options->target->register);
					$this->assertSame('9', (string) $options->target->schema);
					$this->assertTrue($_rbac);
					$this->assertTrue($_multitenancy);
					return $saved;
				}
			);

		$this->assertSame($object, $this->writer->save(object: $object));
	}//end testSaveIsScopedToTheObjectsTable()

	/**
	 * PersistAs answers the saved object's serialisation.
	 *
	 * @return void
	 */
	public function testPersistAsAnswersTheSavedObject(): void {
		$object = $this->object();
		$this->objects->method('saveObject')->willReturn($object);
		$this->logger->expects($this->never())->method('warning');

		$this->assertSame($object->jsonSerialize(), $this->writer->persistAs(object: $object, label: new SubjectWriteLabel(op: 'rectify', identifier: 'o-1')));
	}//end testPersistAsAnswersTheSavedObject()

	/**
	 * A failed save answers null and logs the operation and object, never throws.
	 *
	 * @return void
	 */
	public function testPersistAsLogsAFailedSave(): void {
		$this->objects->method('saveObject')->willThrowException(new RuntimeException('locked'));
		$this->logger->expects($this->once())->method('warning')
			->with('[DSR] restrict update failed', ['object' => 'o-1', 'error' => 'locked']);

		$this->assertNull($this->writer->persistAs(object: $this->object(), label: new SubjectWriteLabel(op: 'restrict', identifier: 'o-1')));
	}//end testPersistAsLogsAFailedSave()

	/**
	 * The acting user is the session user, or `system` without one.
	 *
	 * @return void
	 */
	public function testCurrentUserId(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('anna');
		$this->session->method('getUser')->willReturnOnConsecutiveCalls($user, null);

		$this->assertSame('anna', $this->writer->currentUserId());
		$this->assertSame('system', $this->writer->currentUserId());
	}//end testCurrentUserId()

	/**
	 * An object in register 7, schema 9.
	 *
	 * @return ObjectEntity The object.
	 */
	private function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('o-1');
		$object->setRegister('7');
		$object->setSchema('9');
		return $object;
	}//end object()
}//end class
