<?php

/**
 * A document copy run reads its version switches off the move target.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Service\File\DocumentCopyRun;
use OCA\OpenRegister\Service\File\DocumentMoveOutcome;
use OCA\OpenRegister\Service\File\DocumentMoveTarget;
use OCA\OpenRegister\Service\File\DocumentStoreMoveOptions;
use OCP\Files\Folder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DocumentCopyRun::class)]
class DocumentCopyRunTargetTest extends TestCase {

	/**
	 * Whether the target keeps versions and whether the run may drop them both come from the target.
	 *
	 * @return void
	 */
	public function testTheVersionSwitchesComeFromTheTarget(): void {
		$keeping  = new DocumentMoveTarget(root: $this->createMock(Folder::class), keepsVersions: true, options: new DocumentStoreMoveOptions(target: 'a'));
		$dropping = new DocumentMoveTarget(
			root: $this->createMock(Folder::class),
			keepsVersions: false,
			options: new DocumentStoreMoveOptions(target: 'a', withoutVersions: true)
		);

		$first  = new DocumentCopyRun(registerId: 1, rows: [], target: $keeping, outcome: new DocumentMoveOutcome(registerId: 1, name: 'r'));
		$second = new DocumentCopyRun(registerId: 1, rows: [], target: $dropping, outcome: new DocumentMoveOutcome(registerId: 1, name: 'r'));

		$this->assertTrue($first->keepsVersions);
		$this->assertFalse($first->allowWithoutVersions);
		$this->assertFalse($second->keepsVersions);
		$this->assertTrue($second->allowWithoutVersions);
	}//end testTheVersionSwitchesComeFromTheTarget()
}//end class
