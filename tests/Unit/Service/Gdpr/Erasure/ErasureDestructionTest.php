<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Gdpr\Erasure
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Gdpr\Erasure;

use OCA\OpenRegister\Db\ErasurePreview;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Gdpr\Erasure\ErasureDestruction;
use PHPUnit\Framework\TestCase;

/**
 * One destruction in an approved erasure names the object it destroys by uuid, empty when it has none.
 */
class ErasureDestructionTest extends TestCase {
	/**
	 * The uuid is the object's.
	 *
	 * @return void
	 */
	public function testTheUuidIsTheObjects(): void {
		$object = new ObjectEntity();
		$object->setUuid('9b1c-uuid');

		$this->assertSame(expected: '9b1c-uuid', actual: (new ErasureDestruction(object: $object, schema: null, record: new ErasurePreview()))->uuid());
	}//end testTheUuidIsTheObjects()

	/**
	 * An object without a uuid gives an empty string.
	 *
	 * @return void
	 */
	public function testAnObjectWithoutAUuidGivesAnEmptyString(): void {
		$this->assertSame(expected: '', actual: (new ErasureDestruction(object: new ObjectEntity(), schema: null, record: new ErasurePreview()))->uuid());
	}//end testAnObjectWithoutAUuidGivesAnEmptyString()
}//end class
