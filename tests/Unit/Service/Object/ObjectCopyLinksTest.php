<?php

/**
 * Unit tests for ObjectCopyLinks.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Object\CopyObject;
use OCA\OpenRegister\Service\Object\ObjectCopyLinks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The link bundle a copy carries: the referrers lookup and the per-link verdict.
 */
#[CoversClass(ObjectCopyLinks::class)]
final class ObjectCopyLinksTest extends TestCase {
	private function links(ObjectOperationsInterface $objects, string $uuid = 'src-uuid'): ObjectCopyLinks {
		$source = new ObjectEntity();
		$source->setUuid($uuid);

		return new ObjectCopyLinks(source: $source, copy: new ObjectEntity(), objects: $objects);
	}

	public function testReferrersAskForTheSourceUuidWithTheReferrerCap(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())
			->method('getObjectUsedBy')
			->with('src-uuid', ['_limit' => CopyObject::MAX_REFERRERS])
			->willReturn(['results' => [['id' => 'a']], 'total' => 1]);

		$this->assertSame(['results' => [['id' => 'a']], 'total' => 1], $this->links($objects)->referrers());
	}

	public function testVerdictWithoutReasonIsCopied(): void {
		$links = $this->links($this->createMock(ObjectOperationsInterface::class));

		$this->assertSame(['outcome' => CopyObject::COPIED, 'reason' => null], $links->verdict(reason: null));
	}

	public function testVerdictWithReasonIsSkippedAndKeepsTheReason(): void {
		$links = $this->links($this->createMock(ObjectOperationsInterface::class));

		$this->assertSame(
			['outcome' => CopyObject::SKIPPED, 'reason' => 'target is read only'],
			$links->verdict(reason: 'target is read only')
		);
	}

	public function testAnEmptyReasonStringStillCountsAsSkipped(): void {
		$links = $this->links($this->createMock(ObjectOperationsInterface::class));

		$this->assertSame(CopyObject::SKIPPED, $links->verdict(reason: '')['outcome']);
	}
}
