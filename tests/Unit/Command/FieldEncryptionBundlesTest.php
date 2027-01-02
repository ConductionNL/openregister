<?php

/**
 * EncryptedColumns and FieldKeyRewrap hand the field-encryption commands the services they were given.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Command
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/field-level-encryption/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Command;

use OCA\OpenRegister\Command\EncryptedColumns;
use OCA\OpenRegister\Command\FieldKeyRewrap;
use OCA\OpenRegister\Kernel\Contracts\Core\FieldEncryptionHandlerInterface;
use OCA\OpenRegister\Service\FieldEncryptionKeyRing;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

/**
 * Each bundle keeps every service in its own slot.
 */
class FieldEncryptionBundlesTest extends TestCase {
	public function testEncryptedColumnsKeepsTheHandlerAndTheConnection(): void {
		$encryption = $this->createMock(FieldEncryptionHandlerInterface::class);
		$db = $this->createMock(IDBConnection::class);

		$columns = new EncryptedColumns(encryption: $encryption, db: $db);

		self::assertSame($encryption, $columns->encryption);
		self::assertSame($db, $columns->db);
	}

	public function testFieldKeyRewrapKeepsTheKeyRingAndTheColumns(): void {
		$ring = $this->createMock(FieldEncryptionKeyRing::class);
		$columns = new EncryptedColumns(
			encryption: $this->createMock(FieldEncryptionHandlerInterface::class),
			db: $this->createMock(IDBConnection::class)
		);

		$rewrap = new FieldKeyRewrap(keyRing: $ring, columns: $columns);

		self::assertSame($ring, $rewrap->keyRing);
		self::assertSame($columns, $rewrap->columns);
	}
}//end class
