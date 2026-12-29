<?php

/**
 * PublicationGuardsTest: the publication guards keep their own contract.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\FileReadRestrictionInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\PublicationRefusalInterface;
use OCA\OpenRegister\Service\Anonymisation\OriginalCustodyService;
use OCA\OpenRegister\Service\Anonymisation\RedactionVerdictStore;
use OCA\OpenRegister\Service\File\PublicationGuards;
use OCP\Files\File;
use OCP\IServerContainer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Each guard asks its collaborator and refuses or stays silent as the collaborator says.
 */
#[CoversClass(PublicationGuards::class)]
final class PublicationGuardsTest extends TestCase {

	/**
	 * Builds a file stub with a name and an id.
	 *
	 * @param string $name The file name.
	 *
	 * @return File The file.
	 */
	private function file(string $name): File {
		$file = $this->createMock(File::class);
		$file->method('getName')->willReturn($name);
		$file->method('getId')->willReturn(42);

		return $file;
	}//end file()

	/**
	 * A restricted file is refused and a free one passes.
	 *
	 * @return void
	 */
	public function testARestrictedFileCannotBePublished(): void {
		$restriction = $this->createMock(FileReadRestrictionInterface::class);
		$restriction->method('isRestricted')->willReturnOnConsecutiveCalls(true, false);
		$container = $this->createMock(IServerContainer::class);
		$container->method('get')->with(FileReadRestrictionInterface::class)->willReturn($restriction);
		$guards = new PublicationGuards($container, $this->createMock(LoggerInterface::class));

		try {
			$guards->assertNotRestricted($this->file('a.pdf'));
			self::fail('A restricted file must be refused.');
		} catch (Exception $refusal) {
			self::assertSame('A restricted file cannot be published', $refusal->getMessage());
		}

		$guards->assertNotRestricted($this->file('a.pdf'));
		self::addToAssertionCount(1);
	}//end testARestrictedFileCannotBePublished()

	/**
	 * The redaction verdict is only asked for a file whose name marks it as redacted.
	 *
	 * @return void
	 */
	public function testTheVerdictIsAskedOnlyForARedactedName(): void {
		$verdicts = $this->createMock(RedactionVerdictStore::class);
		$verdicts->expects(self::once())->method('assertMayBePublished');
		$container = $this->createMock(IServerContainer::class);
		$container->method('get')->with(RedactionVerdictStore::class)->willReturn($verdicts);
		$guards = new PublicationGuards($container, $this->createMock(LoggerInterface::class));

		$guards->assertRedactionVerdictPermits($this->file('plain.pdf'));
		$guards->assertRedactionVerdictPermits($this->file('besluit_anonymized.pdf'));
	}//end testTheVerdictIsAskedOnlyForARedactedName()

	/**
	 * The publication refusal is asked for the object uuid it was given.
	 *
	 * @return void
	 */
	public function testPublicationIsAskedForTheObjectUuid(): void {
		$refusal = $this->createMock(PublicationRefusalInterface::class);
		$refusal->expects(self::once())->method('assertPublicationAllowed')->with(objectUuid: 'obj-1');
		$container = $this->createMock(IServerContainer::class);
		$container->method('get')->with(PublicationRefusalInterface::class)->willReturn($refusal);

		(new PublicationGuards($container, $this->createMock(LoggerInterface::class)))->assertPublicationAllowed('obj-1');
	}//end testPublicationIsAskedForTheObjectUuid()

	/**
	 * Custody is scheduled only for an anonymised copy, and a failure is logged, not thrown.
	 *
	 * @return void
	 */
	public function testCustodyIsScheduledOnlyForACopyAndAFailureIsLogged(): void {
		$custody = $this->createMock(OriginalCustodyService::class);
		$custody->expects(self::once())->method('scheduleOnPublication')->willThrowException(new Exception('boom'));
		$container = $this->createMock(IServerContainer::class);
		$container->expects(self::once())->method('get')->with(OriginalCustodyService::class)->willReturn($custody);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('error');
		$guards = new PublicationGuards($container, $logger);
		$object = new ObjectEntity();

		$guards->scheduleOriginalCustody($this->file('plain.pdf'), $object);
		$guards->scheduleOriginalCustody($this->file('besluit_anonymized.pdf'), $object);
	}//end testCustodyIsScheduledOnlyForACopyAndAFailureIsLogged()
}//end class
