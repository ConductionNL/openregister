<?php

/**
 * RelatedRowClauseBatch carries the filters, target, access predicate and parameter prefix.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Query
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Query;

use OCA\OpenRegister\Service\Query\RelatedRowClauseBatch;
use OCA\OpenRegister\Service\Query\RelatedRowSqlTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * RelatedRowClauseBatch carries the filters, target, access predicate and parameter prefix.
 */
#[CoversClass(RelatedRowClauseBatch::class)]
#[UsesClass(RelatedRowSqlTarget::class)]
final class RelatedRowClauseBatchTest extends TestCase {
	public function testCarriesEveryPartWithDefaultPrefix(): void {
		$target    = new RelatedRowSqlTarget(engine: 'pgsql', table: 'oc_t', outerAlias: 'o');
		$predicate = static fn (): string => '1=1';

		$batch = new RelatedRowClauseBatch(filters: [['f' => 1]], target: $target, accessPredicateFor: $predicate);

		self::assertSame([['f' => 1]], $batch->filters);
		self::assertSame($target, $batch->target);
		self::assertSame('1=1', ($batch->accessPredicateFor)());
		self::assertSame('rel', $batch->parameterPrefix);
		self::assertSame('x', (new RelatedRowClauseBatch([], $target, $predicate, 'x'))->parameterPrefix);
	}
}
