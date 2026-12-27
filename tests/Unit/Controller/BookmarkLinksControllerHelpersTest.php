<?php

/**
 * The tag list and required-field check of the bookmark link routes.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers and mock builders use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\BookmarkLinksController;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Drives the private static helpers; the routes have their own tests.
 */
class BookmarkLinksControllerHelpersTest extends TestCase {

	/**
	 * A comma-separated tag list is trimmed and loses its empty entries.
	 *
	 * @return void
	 */
	public function testACommaListIsTrimmedWithoutEmptyTags(): void {
		$commaTags = new ReflectionMethod(BookmarkLinksController::class, 'commaTags');

		$this->assertSame(['work', 'read later'], $commaTags->invoke(null, ' work, ,read later ,'));
		$this->assertSame([], $commaTags->invoke(null, ' , '));
	}//end testACommaListIsTrimmedWithoutEmptyTags()

	/**
	 * A blank title is named before a blank url; both present gives null.
	 *
	 * @return void
	 */
	public function testTheFirstBlankRequiredFieldIsNamed(): void {
		$missing = new ReflectionMethod(BookmarkLinksController::class, 'missingBookmarkField');

		$both = $missing->invoke(null, ' ', '');
		$this->assertInstanceOf(JSONResponse::class, $both);
		$this->assertStringContainsString('title', json_encode($both->getData()));

		$url = $missing->invoke(null, 'Docs', ' ');
		$this->assertInstanceOf(JSONResponse::class, $url);
		$this->assertStringContainsString('url', json_encode($url->getData()));
		$this->assertSame($both->getStatus(), $url->getStatus());

		$this->assertNull($missing->invoke(null, 'Docs', 'https://example.org'));
	}//end testTheFirstBlankRequiredFieldIsNamed()
}//end class
