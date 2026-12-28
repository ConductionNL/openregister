<?php

/**
 * Characterisation of the uuid and time stamps a new row gets on insert.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec exclude characterisation of an existing insert helper of the mappers; no requirement owns it
 */
declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\NewRowStamps;
use OCP\AppFramework\Db\Entity;
use PHPUnit\Framework\TestCase;

/**
 * A new row gets a uuid when it has none, a created stamp when it has none, and always a fresh updated stamp.
 */
final class NewRowStampsTest extends TestCase {

	/**
	 * A row with a uuid and the two stamps, as the mapped entities declare them.
	 *
	 * @return Entity The row.
	 */
	private static function row(): Entity {
		return new class extends Entity {
			/**
			 * The uuid.
			 *
			 * @var string|null
			 */
			protected ?string $uuid = null;

			/**
			 * When it was created.
			 *
			 * @var DateTime|null
			 */
			protected ?DateTime $created = null;

			/**
			 * When it was last updated.
			 *
			 * @var DateTime|null
			 */
			protected ?DateTime $updated = null;
		};
	}//end row()

	/**
	 * A blank or empty uuid is filled with an RFC 4122 uuid, and both stamps are set.
	 *
	 * @return void
	 */
	public function testABlankRowGetsAUuidAndBothStamps(): void {
		foreach ([null, ''] as $blank) {
			$row = self::row();
			$row->setUuid($blank);

			(new NewRowStamps())->onInsert(entity: $row);

			$this->assertMatchesRegularExpression(pattern: '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', string: $row->getUuid());
			$this->assertInstanceOf(expected: DateTime::class, actual: $row->getCreated());
			$this->assertSame(expected: $row->getCreated(), actual: $row->getUpdated());
		}
	}//end testABlankRowGetsAUuidAndBothStamps()

	/**
	 * A uuid and a created stamp the row already has are kept; updated is always renewed.
	 *
	 * @return void
	 */
	public function testAnExistingUuidAndCreatedAreKeptAndUpdatedIsRenewed(): void {
		$created = new DateTime('2020-01-01T00:00:00+00:00');
		$stale   = new DateTime('2021-01-01T00:00:00+00:00');
		$row     = self::row();
		$row->setUuid('kept-uuid');
		$row->setCreated($created);
		$row->setUpdated($stale);

		(new NewRowStamps())->onInsert(entity: $row);

		$this->assertSame(expected: 'kept-uuid', actual: $row->getUuid());
		$this->assertSame(expected: $created, actual: $row->getCreated());
		$this->assertNotSame(expected: $stale, actual: $row->getUpdated());
		$this->assertGreaterThan(expected: $stale, actual: $row->getUpdated());
	}//end testAnExistingUuidAndCreatedAreKeptAndUpdatedIsRenewed()
}//end class
