<?php

/**
 * Unit tests for SchemaSlugCounts.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Exception
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Exception;

use OCA\OpenRegister\Exception\SchemaNotInRegisterException;
use OCA\OpenRegister\Exception\SchemaSlugCounts;
use PHPUnit\Framework\TestCase;

/**
 * The counts default to none, and the exception reports the counts it was given.
 *
 * @spec openspec/specs/register-scoped-slug-resolution/spec.md
 */
final class SchemaSlugCountsTest extends TestCase {
	public function testCountsDefaultToNone(): void {
		$counts = new SchemaSlugCounts();

		$this->assertSame(0, $counts->candidatesElsewhere);
		$this->assertSame(0, $counts->registerSchemaCount);
	}

	public function testTheExceptionReportsEachCountFromItsOwnField(): void {
		$exception = new SchemaNotInRegisterException('slug', 4, 'reg', new SchemaSlugCounts(candidatesElsewhere: 5, registerSchemaCount: 6));

		$this->assertSame(5, $exception->getCandidatesElsewhere());
		$this->assertSame(6, $exception->getRegisterSchemaCount());
	}

	public function testAnExceptionWithoutCountsReadsAsAnEmptyRegister(): void {
		$exception = new SchemaNotInRegisterException('slug');

		$this->assertSame(0, $exception->getCandidatesElsewhere());
		$this->assertSame(0, $exception->getRegisterSchemaCount());
		$this->assertStringContainsString('carries no schemas at all', $exception->getMessage());
	}
}
