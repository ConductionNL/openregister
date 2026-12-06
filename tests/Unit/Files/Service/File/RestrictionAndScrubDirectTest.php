<?php

/**
 * Direct calls of FileRestrictionService::restrictionOf and OfficePartSurgery::scrubNodes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Files\Service\File
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use DOMDocument;
use DOMXPath;
use OCA\OpenRegister\Files\Db\FileMapperInterface;
use OCA\OpenRegister\Files\Service\File\FileRestrictionGuard;
use OCA\OpenRegister\Files\Service\File\FileRestrictionRecords;
use OCA\OpenRegister\Files\Service\File\FileRestrictionService;
use OCA\OpenRegister\Files\Service\File\FileRestrictionStore;
use OCA\OpenRegister\Files\Service\File\Sanitizer\OfficePartSurgery;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * A file's restriction is the store's record; scrubbing replaces only nodes that hold text.
 */
final class RestrictionAndScrubDirectTest extends TestCase {

	public function testTheRestrictionOfAFileIsWhatTheStoreHoldsForIt(): void {
		$store = $this->createMock(FileRestrictionStore::class);
		$store->method('find')->willReturnMap(
			[
				[12, ['users' => ['jan'], 'groups' => ['juristen']]],
				[13, null],
			]
		);

		$service = new FileRestrictionService(
			records: new FileRestrictionRecords(store: $store, guard: $this->createMock(FileRestrictionGuard::class)),
			userSession: $this->createMock(IUserSession::class),
			logger: new NullLogger(),
			fileMapper: $this->createMock(FileMapperInterface::class)
		);

		$this->assertSame(['users' => ['jan'], 'groups' => ['juristen']], $service->restrictionOf(12));
		$this->assertNull($service->restrictionOf(13));
	}//end testTheRestrictionOfAFileIsWhatTheStoreHoldsForIt()

	public function testScrubbingReplacesTheTextOfEveryNodeThatHoldsTextAndCountsThem(): void {
		$dom = new DOMDocument();
		$dom->loadXML('<root><t>Jan de Vries</t><t>   </t><t/><t>BSN 123456782</t></root>');
		$nodes = (new DOMXPath($dom))->query('//t');

		$count = (new OfficePartSurgery(sentinel: '[verwijderd]'))->scrubNodes($nodes);

		$this->assertSame(2, $count);
		$this->assertSame('<root><t>[verwijderd]</t><t>   </t><t/><t>[verwijderd]</t></root>', $dom->saveXML($dom->documentElement));
	}//end testScrubbingReplacesTheTextOfEveryNodeThatHoldsTextAndCountsThem()

	public function testScrubbingNothingCountsNothing(): void {
		$this->assertSame(0, (new OfficePartSurgery(sentinel: 'x'))->scrubNodes([]));
	}//end testScrubbingNothingCountsNothing()
}//end class
