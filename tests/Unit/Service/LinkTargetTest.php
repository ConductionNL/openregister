<?php

/**
 * LinkTarget: the object a link row points at, its schema and the stamp it puts on a row.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use DateTime;
use OCA\OpenRegister\Db\DeckLink;
use OCA\OpenRegister\Service\LinkTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/generic-integrations/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Service\LinkTarget::class)]
class LinkTargetTest extends TestCase {

	public function testSchemaIdIsZeroUntilGiven(): void {
		$target = new LinkTarget('uuid-1', 7);

		$this->assertSame('uuid-1', $target->objectUuid);
		$this->assertSame(7, $target->registerId);
		$this->assertSame(0, $target->schemaId());
	}

	public function testInSchemaReturnsACopyAndLeavesTheOriginal(): void {
		$target = new LinkTarget('uuid-1', 7);
		$copy   = $target->inSchema(42);

		$this->assertNotSame($target, $copy);
		$this->assertSame(42, $copy->schemaId());
		$this->assertSame(0, $target->schemaId());
		$this->assertSame('uuid-1', $copy->objectUuid);
		$this->assertSame(7, $copy->registerId);
	}

	public function testStampSetsTargetUserAndTimeOnTheRow(): void {
		$link   = new DeckLink();
		$before = new DateTime();

		(new LinkTarget('uuid-9', 3))->inSchema(5)->stamp($link, 'alice');

		$this->assertSame('uuid-9', $link->getObjectUuid());
		$this->assertSame(3, $link->getRegisterId());
		$this->assertSame(5, $link->getSchemaId());
		$this->assertSame('alice', $link->getLinkedBy());
		$this->assertGreaterThanOrEqual($before->getTimestamp(), $link->getLinkedAt()->getTimestamp());
	}

	public function testStampWithoutSchemaWritesZero(): void {
		$link = new DeckLink();

		(new LinkTarget('uuid-9', 3))->stamp($link, 'bob');

		$this->assertSame(0, $link->getSchemaId());
	}
}
