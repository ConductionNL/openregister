<?php

/**
 * BookmarkDraftTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\BookmarkDraft;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The bookmark a caller asks to create and link: a title and address, then optional details and an owner.
 */
#[CoversClass(BookmarkDraft::class)]
class BookmarkDraftTest extends TestCase {

	public function testADraftStartsWithItsTitleAndAddressAndNothingElse(): void {
		$draft = new BookmarkDraft(title: 'OpenRegister', url: 'https://openregister.app');

		$this->assertSame('OpenRegister', $draft->title);
		$this->assertSame('https://openregister.app', $draft->url);
		$this->assertNull($draft->description());
		$this->assertSame([], $draft->tags());
		$this->assertSame('', $draft->ownerId());
	}//end testADraftStartsWithItsTitleAndAddressAndNothingElse()

	public function testDetailsComeOnACopyAndLeaveTheOriginalAsItWas(): void {
		$draft    = new BookmarkDraft(title: 'T', url: 'https://x.nl');
		$detailed = $draft->withDetails(description: 'A page', tags: ['a', 'b']);

		$this->assertNotSame($draft, $detailed);
		$this->assertSame('A page', $detailed->description());
		$this->assertSame(['a', 'b'], $detailed->tags());
		$this->assertNull($draft->description());
		$this->assertSame([], $draft->tags());
	}//end testDetailsComeOnACopyAndLeaveTheOriginalAsItWas()

	public function testAnOwnerComesOnACopyAndKeepsTheDetails(): void {
		$detailed = (new BookmarkDraft(title: 'T', url: 'https://x.nl'))->withDetails(description: null, tags: ['a']);
		$owned    = $detailed->ownedBy(ownerId: 'alice');

		$this->assertNotSame($detailed, $owned);
		$this->assertSame('alice', $owned->ownerId());
		$this->assertSame('', $detailed->ownerId());
		$this->assertSame(['a'], $owned->tags());
		$this->assertSame('T', $owned->title);
	}//end testAnOwnerComesOnACopyAndKeepsTheDetails()

	public function testDetailsOnAnOwnedDraftKeepTheOwner(): void {
		$owned = (new BookmarkDraft(title: 'T', url: 'https://x.nl'))->ownedBy(ownerId: 'bob')->withDetails(description: 'd', tags: []);

		$this->assertSame('bob', $owned->ownerId());
		$this->assertSame('d', $owned->description());
	}//end testDetailsOnAnOwnedDraftKeepTheOwner()
}//end class
