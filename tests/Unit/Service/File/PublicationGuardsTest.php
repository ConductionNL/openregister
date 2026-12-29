<?php

/**
 * The PublicationGuards' own contract: the checks a file passes before it is published, and the original's custody.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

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
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(PublicationGuards::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\AnonymisedCopyName::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class PublicationGuardsTest extends TestCase {
	private IServerContainer&MockObject $container;
	private LoggerInterface&MockObject $logger;
	private PublicationGuards $guards;

	protected function setUp(): void {
		parent::setUp();
		$this->container = $this->createMock(IServerContainer::class);
		$this->logger    = $this->createMock(LoggerInterface::class);
		$this->guards    = new PublicationGuards(container: $this->container, logger: $this->logger);
	}//end setUp()

	private function file(string $name, int $id=9): File&MockObject {
		$file = $this->createMock(File::class);
		$file->method('getName')->willReturn($name);
		$file->method('getId')->willReturn($id);

		return $file;
	}//end file()

	public function testARestrictedFileCannotBePublishedAndAFreeOneCan(): void {
		$restriction = $this->createMock(FileReadRestrictionInterface::class);
		$restriction->method('isRestricted')->willReturnCallback(static fn (int $fileId): bool => $fileId === 9);
		$this->container->method('get')->with(FileReadRestrictionInterface::class)->willReturn($restriction);

		$this->guards->assertNotRestricted(fileNode: $this->file('free.pdf', 10));

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('A restricted file cannot be published');
		$this->guards->assertNotRestricted(fileNode: $this->file('secret.pdf', 9));
	}//end testARestrictedFileCannotBePublishedAndAFreeOneCan()

	public function testTheRedactionVerdictIsOnlyAskedForAnAnonymisedCopy(): void {
		$this->container->expects($this->never())->method('get');

		$this->guards->assertRedactionVerdictPermits(fileNode: $this->file('plain.pdf'));
	}//end testTheRedactionVerdictIsOnlyAskedForAnAnonymisedCopy()

	public function testAnAnonymisedCopyMustHaveAVerdictThatPermitsPublication(): void {
		$copy  = $this->file('report_anonymized.pdf');
		$store = $this->createMock(RedactionVerdictStore::class);
		$store->expects($this->once())->method('assertMayBePublished')->with($copy)->willThrowException(new RuntimeException('not signed off'));
		$this->container->method('get')->with(RedactionVerdictStore::class)->willReturn($store);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('not signed off');
		$this->guards->assertRedactionVerdictPermits(fileNode: $copy);
	}//end testAnAnonymisedCopyMustHaveAVerdictThatPermitsPublication()

	public function testThePartyIndicatorRefusalIsAskedForTheObjectBeingPublished(): void {
		$refusal = $this->createMock(PublicationRefusalInterface::class);
		$refusal->expects($this->once())->method('assertPublicationAllowed')->with('obj-uuid');
		$this->container->method('get')->with(PublicationRefusalInterface::class)->willReturn($refusal);

		$this->guards->assertPublicationAllowed(objectUuid: 'obj-uuid');
	}//end testThePartyIndicatorRefusalIsAskedForTheObjectBeingPublished()

	public function testARefusalFromThePartyIndicatorIsNotSwallowed(): void {
		$refusal = $this->createMock(PublicationRefusalInterface::class);
		$refusal->method('assertPublicationAllowed')->willThrowException(new RuntimeException('protected address'));
		$this->container->method('get')->willReturn($refusal);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('protected address');
		$this->guards->assertPublicationAllowed(objectUuid: 'obj-uuid');
	}//end testARefusalFromThePartyIndicatorIsNotSwallowed()

	public function testOnlyARedactedCopyHasItsOriginalScheduledForCustody(): void {
		$this->container->expects($this->never())->method('get');

		$this->guards->scheduleOriginalCustody(fileNode: $this->file('plain.pdf'), object: new ObjectEntity());
	}//end testOnlyARedactedCopyHasItsOriginalScheduledForCustody()

	public function testACopyIsHandedToTheCustodyServiceWithTheObjectUuid(): void {
		$copy = $this->file('report_anonymized.pdf');
		$object = new ObjectEntity();
		$object->setUuid('obj-uuid');
		$custody = $this->createMock(OriginalCustodyService::class);
		$custody->expects($this->once())->method('scheduleOnPublication')->with($copy, 'obj-uuid');
		$this->container->method('get')->with(OriginalCustodyService::class)->willReturn($custody);

		$this->guards->scheduleOriginalCustody(fileNode: $copy, object: $object);
	}//end testACopyIsHandedToTheCustodyServiceWithTheObjectUuid()

	public function testAFailingCustodySchedulingIsLoggedAndNeverBlocksThePublication(): void {
		$custody = $this->createMock(OriginalCustodyService::class);
		$custody->method('scheduleOnPublication')->willThrowException(new RuntimeException('retention unreadable'));
		$this->container->method('get')->willReturn($custody);
		$logged = [];
		$this->logger->method('error')->willReturnCallback(function (string $message, array $context = []) use (&$logged): void {
			$logged[] = [$message, $context];
		});

		$this->guards->scheduleOriginalCustody(fileNode: $this->file('report_anonymized.pdf', 4), object: new ObjectEntity());

		$this->assertCount(1, $logged);
		$this->assertStringContainsString('the original is kept', $logged[0][0]);
		$this->assertSame(['fileId' => 4, 'error' => 'retention unreadable'], $logged[0][1]);
	}//end testAFailingCustodySchedulingIsLoggedAndNeverBlocksThePublication()
}//end class
