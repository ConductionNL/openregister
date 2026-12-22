<?php

/**
 * The role interfaces TranslationMapperInterface extends.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts;

use OCA\OpenRegister\Db\Translation\SourceLanguageBackfill;
use OCA\OpenRegister\Db\TranslationMapper;
use OCA\OpenRegister\Db\TranslationMapperInterface;
use OCA\OpenRegister\Db\TranslationSourceLanguageBackfillInterface;
use OCA\OpenRegister\Db\Translation\TranslationCoverageInterface;
use OCA\OpenRegister\Db\Translation\TranslationRowsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TranslationRowStatusInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole TranslationMapperInterface port: every role is extended, every method is declared once.
 */
final class TranslationMapperRolesTest extends TestCase {

	private const ROLES = [
		TranslationRowStatusInterface::class,
		TranslationRowsInterface::class,
		TranslationCoverageInterface::class,
	];

	public function testThePortExtendsEveryRoleAndTheImplementationStillImplementsIt(): void {
		foreach (self::ROLES as $role) {
			$this->assertContains($role, class_implements(TranslationMapperInterface::class));
			$this->assertContains($role, class_implements(TranslationMapper::class));
		}

		$this->assertContains(TranslationMapperInterface::class, class_implements(TranslationMapper::class));
	}

	public function testTheSourceLanguageBackfillLivesOutsideTheMapper(): void {
		$this->assertContains(TranslationSourceLanguageBackfillInterface::class, class_implements(SourceLanguageBackfill::class));
		$this->assertNotContains(TranslationSourceLanguageBackfillInterface::class, class_implements(TranslationMapper::class));
	}

	public function testEveryMethodLivesInExactlyOneRole(): void {
		$declared = [];
		foreach (self::ROLES as $role) {
			foreach ((new ReflectionClass($role))->getMethods() as $method) {
				$declared[] = $method->getName();
			}
		}

		$this->assertCount(12, $declared);
		$this->assertSame($declared, array_values(array_unique($declared)));
		$this->assertCount(12, (new ReflectionClass(TranslationMapperInterface::class))->getMethods());
	}
}
