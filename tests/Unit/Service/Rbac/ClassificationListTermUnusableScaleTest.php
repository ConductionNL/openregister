<?php

/**
 * A classification block that names no property, or fewer than two levels,
 * is no scale: the list filter adds no classification term for it.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/classification-clearance/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Rbac\ClassificationCaller;
use OCA\OpenRegister\Service\Rbac\ClassificationListTerm;
use OCA\OpenRegister\Service\Rbac\ClearanceResolver;
use OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation;
use OCA\OpenRegister\Service\Rbac\ClassificationScale;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(ClassificationListTerm::class)]
#[UsesClass(ClearanceResolver::class)]
#[UsesClass(ClassificationScale::class)]
#[UsesClass(ClassificationCaller::class)]
#[UsesClass(SchemaAnnotation::class)]
#[UsesClass(Schema::class)]
final class ClassificationListTermUnusableScaleTest extends TestCase {

	/**
	 * Blocks that are no usable scale.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function unusableBlocks(): array {
		return [
			'no property' => [['levels' => ['openbaar', 'geheim'], 'default' => 'openbaar']],
			'one level' => [['property' => 'rubricering', 'levels' => ['geheim'], 'default' => 'geheim']],
		];
	}//end unusableBlocks()

	#[DataProvider('unusableBlocks')]
	public function testAnUnusableScaleAddsNoTerm(array $block): void {
		$schema = new Schema();
		$schema->setConfiguration([Schema::CLASSIFICATION_ANNOTATION => $block]);

		$term = (new ClassificationListTerm(new ClearanceResolver(new NullLogger())))->matchBlock(
			$schema,
			new ClassificationCaller(userId: 'jan', groups: [], action: 'read', administrator: false)
		);

		$this->assertNull($term);
	}//end testAnUnusableScaleAddsNoTerm()
}//end class
