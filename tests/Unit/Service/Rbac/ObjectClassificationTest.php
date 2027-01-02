<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Rbac\ClassifiedObject;
use OCA\OpenRegister\Service\Rbac\ObjectClassification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * An object's label, placed on its scale, with what cannot be placed logged.
 */
#[CoversClass(\OCA\OpenRegister\Service\Rbac\ObjectClassification::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClassificationScale::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClassifiedObject::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
final class ObjectClassificationTest extends TestCase {

	/**
	 * An object with the given uuid and data, on the ZGW scale.
	 *
	 * @param string               $uuid The object's uuid.
	 * @param array<string, mixed> $data The object's data.
	 *
	 * @return ClassifiedObject
	 */
	private static function classified(string $uuid, array $data): ClassifiedObject {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setObject($data);
		return new ClassifiedObject(ClassificationScaleTest::zgw(), $object);
	}

	public function testAKnownLabelIsRankedSilently(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');
		$classification = new ObjectClassification($logger);
		$this->assertSame(2, $classification->rank(self::classified('u1', ['vertrouwelijkheidaanduiding' => 'intern'])));
		$this->assertTrue($classification->readable(self::classified('u1', ['vertrouwelijkheidaanduiding' => 'intern']), 'intern'));
		$this->assertFalse($classification->readable(self::classified('u1', ['vertrouwelijkheidaanduiding' => 'zaakvertrouwelijk']), 'intern'));
	}

	/**
	 * @spec openspec/specs/classification-clearance/spec.md#scenario-an-unlabelled-object-is-hidden-from-everyone-below-the-top-level
	 */
	public function testAnUnlabelledObjectIsHiddenBelowTheTopAndNamed(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->exactly(2))->method('warning')->with($this->logicalAnd(
			$this->stringContains('"u2" carries nothing'),
			$this->stringContains('"zeer_geheim"')
		));
		$classification = new ObjectClassification($logger);
		$this->assertFalse($classification->readable(self::classified('u2', ['vertrouwelijkheidaanduiding' => '']), 'geheim'));
		$this->assertTrue($classification->readable(self::classified('u2', []), 'zeer_geheim'));
	}

	public function testAnUnknownLabelIsNamedInTheWarning(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('carries "topsecret" in "vertrouwelijkheidaanduiding"'));
		$this->assertSame(7, (new ObjectClassification($logger))->rank(self::classified('u3', ['vertrouwelijkheidaanduiding' => 'topsecret'])));
	}
}
