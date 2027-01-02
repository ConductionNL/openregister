<?php

/**
 * Unit tests for the notes API's optional services.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\NoteServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\TablePdfRendererInterface;
use OCA\OpenRegister\Notifications\Controller\Support\NotesControllerServices;
use OCA\OpenRegister\Notifications\Controller\Support\NotesOptionalServices;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineWriteService;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityServiceInterface;
use PHPUnit\Framework\TestCase;

/**
 * The services bundle reads its export renderer and audience from the optional group.
 */
class NotesOptionalServicesTest extends TestCase {

	/**
	 * The bundle without the optional group has neither; with it, it has what the group holds.
	 *
	 * @return void
	 */
	public function testTheBundleReadsTheOptionalGroup(): void {
		$bare = $this->services(optional: null);
		$this->assertNull($bare->export);
		$this->assertNull($bare->audience);

		$export = $this->createMock(TablePdfRendererInterface::class);
		$full   = $this->services(optional: new NotesOptionalServices(export: $export));
		$this->assertSame($export, $full->export);
		$this->assertNull($full->audience);
	}//end testTheBundleReadsTheOptionalGroup()

	/**
	 * Build the services bundle with mocks and the given optional group.
	 *
	 * @param NotesOptionalServices|null $optional The optional group.
	 *
	 * @return NotesControllerServices
	 */
	private function services(?NotesOptionalServices $optional): NotesControllerServices {
		return new NotesControllerServices(
			noteService: $this->createMock(NoteServiceInterface::class),
			objectService: $this->createMock(ObjectOperationsInterface::class),
			visibility: $this->createMock(TimelineVisibilityServiceInterface::class),
			timeline: $this->createMock(TimelineWriteService::class),
			optional: $optional
		);
	}//end services()
}//end class
