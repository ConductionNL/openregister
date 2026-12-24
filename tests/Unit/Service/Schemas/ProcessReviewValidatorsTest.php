<?php

/**
 * The factory the schema save's reversibility and review checks build their
 * validators through
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schemas
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

use OCA\OpenRegister\Service\BulkJob\ReversibilityAnnotationValidatorInterface;
use OCA\OpenRegister\Service\Decision\ReviewAnnotationValidatorInterface;
use OCA\OpenRegister\Service\Schemas\ProcessReviewValidators;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Each factory method answers a fresh validator of its interface.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
final class ProcessReviewValidatorsTest extends TestCase {

	/**
	 * Every factory method with the interface it answers.
	 *
	 * @return array<string, array{0: string, 1: class-string}>
	 */
	public static function factories(): array {
		return [
			'reversibility' => ['reversibility', ReversibilityAnnotationValidatorInterface::class],
			'review'        => ['review', ReviewAnnotationValidatorInterface::class],
		];
	}//end factories()

	/**
	 * A factory answers its interface and a new instance on every call.
	 *
	 * @param string       $method    The factory method.
	 * @param class-string $interface The interface it answers.
	 *
	 * @return void
	 */
	#[DataProvider('factories')]
	public function testEachCallAnswersAFreshValidator(string $method, string $interface): void {
		$first  = ProcessReviewValidators::$method();
		$second = ProcessReviewValidators::$method();

		$this->assertInstanceOf($interface, $first);
		$this->assertInstanceOf($interface, $second);
		$this->assertNotSame($first, $second);
	}//end testEachCallAnswersAFreshValidator()
}//end class
