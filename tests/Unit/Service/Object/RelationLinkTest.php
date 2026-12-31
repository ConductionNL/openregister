<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\RelationLink;
use OCA\OpenRegister\Service\Relation\RelationTypeResolver;
use PHPUnit\Framework\TestCase;

/**
 * RelationLink is one relation of an object: its target schema, its path and its direction.
 */
final class RelationLinkTest extends TestCase {

	public function testALinkIsOutgoingUntilMarkedIncoming(): void {
		$schema = new Schema();
		$link   = new RelationLink(schema: $schema, path: 'owner');

		$this->assertSame(RelationTypeResolver::DIRECTION_OUTGOING, $link->direction);
		$this->assertSame($schema, $link->schema);
		$this->assertSame('owner', $link->path);
	}//end testALinkIsOutgoingUntilMarkedIncoming()

	public function testIncomingMarksTheSameLinkAndReturnsIt(): void {
		$link = new RelationLink(schema: null, path: null);

		$this->assertSame($link, $link->incoming());
		$this->assertSame(RelationTypeResolver::DIRECTION_INCOMING, $link->direction);
	}//end testIncomingMarksTheSameLinkAndReturnsIt()
}//end class
