<?php

/**
 * The log fields a manual-entity request carries.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use OCA\OpenRegister\Files\Service\File\ManualEntityRequest;
use OCP\IUser;
use PHPUnit\Framework\TestCase;

class ManualEntityRequestLogFieldsTest extends TestCase {

	/**
	 * The log fields name the file and the acting user's id, and nothing of the entity text.
	 *
	 * @return void
	 */
	public function testTheLogFieldsNameTheFileAndTheActorOnly(): void {
		$actor = $this->createMock(type: IUser::class);
		$actor->method('getUID')->willReturn('ines');

		$request = new ManualEntityRequest(fileId: 42, value: 'Jan Jansen', type: 'PERSON', actor: $actor);

		$this->assertSame(expected: ['fileId' => 42, 'actor' => 'ines'], actual: $request->logFields());
	}//end testTheLogFieldsNameTheFileAndTheActorOnly()
}//end class
