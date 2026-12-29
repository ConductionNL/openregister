<?php

/**
 * The key lists and messages ArchivalAnnotationValidator reads from archival-annotation-rules.json.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Service\Archival\ArchivalAnnotationValidator;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * @spec exclude refactor: the tables moved out of ArchivalAnnotationValidator unchanged, no capability of their own
 */
final class ArchivalAnnotationRulesFileTest extends TestCase {
	/**
	 * One table as the validator reads it.
	 *
	 * @param string $name The table.
	 *
	 * @return array<int|string, string>
	 */
	private static function table(string $name): array {
		return (new ReflectionMethod(ArchivalAnnotationValidator::class, 'tables'))->invoke(null, $name);
	}

	public function testTheKeyListsAreTheOnesTheValidatorUsedToDeclare(): void {
		$this->assertSame(
			['retention', 'aggregationLevel', 'useRestriction', 'temporalCoverage', 'category', 'categoryProperty', 'action', 'parties', 'containment'],
			self::table('annotationKeys')
		);
		$this->assertSame(['default', 'rules', 'dateProperty', 'countFrom'], self::table('retentionKeys'));
	}

	public function testTheMessagesAreTheOnesTheValidatorUsedToDeclare(): void {
		$this->assertSame(
			[
				'archival-not-object' => 'x-openregister-archival must be an object.',
				'archival-retention-missing' => 'x-openregister-archival.retention is required and must be an object.',
				'archival-retention-default-missing' => 'x-openregister-archival.retention.default is required (ISO-8601 duration, e.g. "P30D").',
				'archival-retention-date-property-malformed' => 'x-openregister-archival.retention.dateProperty must name a property of the object '
					.'(a non-empty string).',
				'archival-retention-count-from-unknown' => 'x-openregister-archival.retention.countFrom must be one of: created, monthEnd, quarterEnd, yearEnd.',
				'archival-rules-not-array' => 'x-openregister-archival.retention.rules must be an array of rule objects.',
			],
			self::table('messages')
		);
	}

	public function testEveryCodeTheValidatorRaisesByMessageHasOne(): void {
		$source = (string)file_get_contents(__DIR__ . '/../../../../lib/Service/Archival/ArchivalAnnotationValidator.php');
		preg_match_all("/annotationFinding\\(code: '([a-z-]+)'\\)/", $source, $found);

		$this->assertNotEmpty($found[1]);
		$this->assertSame([], array_values(array_diff($found[1], array_keys(self::table('messages')))));
	}
}
