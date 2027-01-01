<?php

/**
 * The saved and created stamps of a migration pack.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/migration-mapping-packs/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\MigrationPack;
use PHPUnit\Framework\TestCase;

/**
 * A new pack is stamped created and saved; a saved one only saved.
 */
class MigrationPackStampTest extends TestCase {
	public function testStampCreatedSetsBothStamps(): void {
		$pack = new MigrationPack();
		$pack->stampCreated();

		$this->assertInstanceOf(DateTime::class, $pack->getCreatedAt());
		$this->assertInstanceOf(DateTime::class, $pack->getUpdatedAt());
	}

	public function testStampSavedLeavesTheCreatedStampAlone(): void {
		$created = new DateTime('2020-01-02 03:04:05');
		$pack    = new MigrationPack();
		$pack->setCreatedAt($created);
		$pack->stampSaved();

		$this->assertSame($created, $pack->getCreatedAt());
		$this->assertGreaterThan($created, $pack->getUpdatedAt());
	}
}
