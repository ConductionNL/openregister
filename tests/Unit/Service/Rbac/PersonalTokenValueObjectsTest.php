<?php

/**
 * The carriers #15362 split out of the personal token store and grant controller.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use DateTimeImmutable;
use OCA\OpenRegister\Service\Rbac\PersonalTokenRef;
use OCA\OpenRegister\Service\Rbac\TokenGrantWrite;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A token reference and a grant write carry exactly what they were given.
 */
#[CoversClass(PersonalTokenRef::class)]
#[CoversClass(TokenGrantWrite::class)]
final class PersonalTokenValueObjectsTest extends TestCase {

	/**
	 * A token reference names its owner and the Nextcloud token id.
	 *
	 * @return void
	 */
	public function testATokenReferenceCarriesItsOwnerAndTokenId(): void {
		$ref = new PersonalTokenRef(uid: 'annemarie', tokenId: '42');

		self::assertSame(expected: 'annemarie', actual: $ref->uid);
		self::assertSame(expected: '42', actual: $ref->tokenId);
	}//end testATokenReferenceCarriesItsOwnerAndTokenId()

	/**
	 * A grant write keeps its grant, actor and moment, and has no label unless given one.
	 *
	 * @return void
	 */
	public function testAGrantWriteKeepsItsLabelNullUnlessGiven(): void {
		$now   = new DateTimeImmutable('2026-12-13T08:00:00Z');
		$write = new TokenGrantWrite(grant: ['scopes' => ['read']], actor: 'annemarie', now: $now);

		self::assertSame(expected: ['scopes' => ['read']], actual: $write->grant);
		self::assertSame(expected: 'annemarie', actual: $write->actor);
		self::assertSame(expected: $now, actual: $write->now);
		self::assertNull(actual: $write->label);

		$labelled = new TokenGrantWrite(grant: [], actor: 'annemarie', now: $now, label: 'Laptop');
		self::assertSame(expected: 'Laptop', actual: $labelled->label);
	}//end testAGrantWriteKeepsItsLabelNullUnlessGiven()
}//end class
