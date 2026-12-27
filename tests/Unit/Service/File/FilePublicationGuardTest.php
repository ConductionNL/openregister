<?php

/**
 * FilePublicationGuardTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\FileReadRestrictionInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\PublicationRefusalInterface;
use OCA\OpenRegister\Service\Anonymisation\RedactionVerdictStore;
use OCA\OpenRegister\Service\File\FilePublicationGuard;
use OCA\OpenRegister\Service\FileHandlerSupportInterface;
use OCP\Files\File;
use OCP\IServerContainer;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The lookup of the file to publish, and the checks that refuse it.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class FilePublicationGuardTest extends TestCase {

	/** @var list<string> */
	private array $calls = [];

	private function guard(string $name, bool $restricted=false, ?Exception $refusal=null): FilePublicationGuard {
		$node = $this->createMock(File::class);
		$node->method('getId')->willReturn(5);
		$node->method('getName')->willReturn($name);
		$node->method('getPath')->willReturn('/o/' . $name);
		$fileService = $this->createMock(FileHandlerSupportInterface::class);
		$fileService->method('getFile')->willReturnCallback(function () use ($node): File {
			$this->calls[] = 'find';
			return $node;
		});

		$parties = $this->createMock(PublicationRefusalInterface::class);
		$parties->method('assertPublicationAllowed')->willReturnCallback(function (string $objectUuid) use ($refusal): void {
			$this->calls[] = 'party:' . $objectUuid;
			if ($refusal !== null) {
				throw $refusal;
			}
		});
		$restrictions = $this->createMock(FileReadRestrictionInterface::class);
		$restrictions->method('isRestricted')->willReturnCallback(function (int $fileId) use ($restricted): bool {
			$this->calls[] = 'restricted:' . $fileId;
			return $restricted;
		});
		$verdicts = $this->createMock(RedactionVerdictStore::class);
		$verdicts->method('assertMayBePublished')->willReturnCallback(function (): void {
			$this->calls[] = 'verdict';
		});
		$container = $this->createMock(IServerContainer::class);
		$container->method('get')->willReturnCallback(fn (string $id): object => match ($id) {
			PublicationRefusalInterface::class => $parties,
			FileReadRestrictionInterface::class => $restrictions,
			RedactionVerdictStore::class => $verdicts,
		});

		return new FilePublicationGuard($container, $this->createMock(LoggerInterface::class), $fileService);
	}

	private function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('obj-1');
		return $object;
	}

	public function testAPublishableFileIsCheckedInOrderAndReturned(): void {
		$file = $this->guard('besluit.pdf')->publishableFileNode($this->object(), 5);
		$this->assertSame('besluit.pdf', $file->getName());
		$this->assertSame(['party:obj-1', 'find', 'restricted:5'], $this->calls, 'no verdict is asked for a file that is not an anonymised copy');
	}

	public function testAPartyIndicatorRefusesBeforeTheFileIsLookedUp(): void {
		try {
			$this->guard('besluit.pdf', refusal: new Exception('protected address'))->publishableFileNode($this->object(), 5);
			$this->fail('the refusal must stop the publication');
		} catch (Exception $e) {
			$this->assertSame('protected address', $e->getMessage());
		}
		$this->assertSame(['party:obj-1'], $this->calls);
	}

	public function testARestrictedFileIsRefused(): void {
		$this->expectExceptionMessage('A restricted file cannot be published');
		$this->guard('besluit.pdf', restricted: true)->publishableFileNode($this->object(), 5);
	}

	public function testAnAnonymisedCopyNeedsAPermittingVerdict(): void {
		$this->guard('besluit_anonymized.pdf')->publishableFileNode($this->object(), 5);
		$this->assertSame(['party:obj-1', 'find', 'restricted:5', 'verdict'], $this->calls);
	}

	public function testFindLooksTheFileUpWithoutTheChecks(): void {
		$file = $this->guard('besluit.pdf', restricted: true)->find($this->object(), 5, 'unpublishFile');
		$this->assertSame(5, $file->getId());
		$this->assertSame(['find'], $this->calls);
	}
}
