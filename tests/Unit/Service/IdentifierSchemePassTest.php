<?php

/**
 * IdentifierSchemePass carries the run, the schema and both declarations unchanged.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\IdentifierSchemeRun;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\IdentifierSchemePass;
use OCA\OpenRegister\Service\Schemas\GeneratedIdentifierDeclarationInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * IdentifierSchemePass carries the run, the schema and both declarations unchanged.
 */
#[CoversClass(IdentifierSchemePass::class)]
final class IdentifierSchemePassTest extends TestCase {
	public function testCarriesEveryPart(): void {
		$run      = $this->createMock(IdentifierSchemeRun::class);
		$schema   = $this->createMock(Schema::class);
		$current  = $this->createMock(GeneratedIdentifierDeclarationInterface::class);
		$previous = $this->createMock(GeneratedIdentifierDeclarationInterface::class);

		$pass = new IdentifierSchemePass(run: $run, schema: $schema, current: $current, previous: $previous);

		self::assertSame($run, $pass->run);
		self::assertSame($schema, $pass->schema);
		self::assertSame($current, $pass->current);
		self::assertSame($previous, $pass->previous);
	}
}
