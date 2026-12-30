<?php

/**
 * RedactedCopyCustodyTest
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Anonymisation\OriginalCustodyService;
use OCA\OpenRegister\Service\File\RedactedCopyCustody;
use OCP\Files\File;
use OCP\IServerContainer;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The custody of a published redacted copy's original.
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-the-unredacted-originals-custody-is-stated-and-its-deletion-scheduled-req-rrs-005
 */
final class RedactedCopyCustodyTest extends TestCase {

	private function node(string $name): File {
		$node = $this->createMock(File::class);
		$node->method('getName')->willReturn($name);
		$node->method('getId')->willReturn(11);
		return $node;
	}

	private function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('obj-1');
		return $object;
	}

	public function testAFileThatIsNotACopySchedulesNothing(): void {
		$container = $this->createMock(IServerContainer::class);
		$container->expects($this->never())->method('get');
		$custody = new RedactedCopyCustody($container, $this->createMock(LoggerInterface::class));
		$custody->scheduleOnPublication($this->node('besluit.pdf'), $this->object());
	}

	public function testAPublishedCopySchedulesItsOriginal(): void {
		$copy    = $this->node('besluit_anonymized.pdf');
		$custody = $this->createMock(OriginalCustodyService::class);
		$custody->expects($this->once())->method('scheduleOnPublication')->with($copy, 'obj-1');
		$container = $this->createMock(IServerContainer::class);
		$container->method('get')->with(OriginalCustodyService::class)->willReturn($custody);
		(new RedactedCopyCustody($container, $this->createMock(LoggerInterface::class)))->scheduleOnPublication($copy, $this->object());
	}

	public function testAFailureIsLoggedAndThePublicationStands(): void {
		$custody = $this->createMock(OriginalCustodyService::class);
		$custody->method('scheduleOnPublication')->willThrowException(new RuntimeException('no setting'));
		$container = $this->createMock(IServerContainer::class);
		$container->method('get')->willReturn($custody);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			$this->stringContains('the original is kept'),
			['fileId' => 11, 'error' => 'no setting']
		);
		(new RedactedCopyCustody($container, $logger))->scheduleOnPublication($this->node('besluit_anonymized.pdf'), $this->object());
	}
}
