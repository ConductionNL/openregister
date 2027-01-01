<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct test of ConfigurationValueRules: draft lifetime (false, whole days,
 * digit strings), string and bool config values, allowedTags, the
 * absent-config check and the mail object template.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\Schema;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Db\Schema\ConfigurationValueRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\Schema\ConfigurationValueRules::class)]
final class ConfigurationValueRulesTest extends TestCase {

	private function refusal(callable $call): string {
		try {
			$call();
		} catch (InvalidArgumentException $e) {
			return $e->getMessage();
		}

		$this->fail('Expected an InvalidArgumentException.');
	}//end refusal()

	public function testDraftLifetimeIsFalseOrWholeDaysFromOne(): void {
		$rules = new ConfigurationValueRules();
		$this->assertFalse($rules->validateDraftLifetimeValue(false));
		$this->assertSame(1, $rules->validateDraftLifetimeValue(1));
		$this->assertSame(30, $rules->validateDraftLifetimeValue(30));
		$this->assertSame(7, $rules->validateDraftLifetimeValue('7'));
		$this->assertSame(120, $rules->validateDraftLifetimeValue('120'));

		$message = 'draftLifetimeDays must be a whole number of days, 1 or more, or false to keep drafts';
		foreach ([0, -3, '0', '07', ' 7', "7\n", '1.5', 1.0, true, null, ''] as $value) {
			$this->assertSame($message, $this->refusal(fn () => $rules->validateDraftLifetimeValue($value)), var_export($value, true));
		}
	}//end testDraftLifetimeIsFalseOrWholeDaysFromOne()

	public function testStringConfigValueBlankBecomesNull(): void {
		$rules = new ConfigurationValueRules();
		$this->assertNull($rules->validateStringConfigValue('slug', ''));
		$this->assertNull($rules->validateStringConfigValue('slug', null));
		$this->assertSame('zaak', $rules->validateStringConfigValue('slug', 'zaak'));
		$this->assertSame(' ', $rules->validateStringConfigValue('slug', ' '));
		$this->assertSame("Configuration 'slug' must be a string or null", $this->refusal(fn () => $rules->validateStringConfigValue('slug', 5)));
		$this->assertSame("Configuration 'slug' must be a string or null", $this->refusal(fn () => $rules->validateStringConfigValue('slug', false)));
	}//end testStringConfigValueBlankBecomesNull()

	public function testBoolConfigValueIsBoolOrNull(): void {
		$rules = new ConfigurationValueRules();
		$rules->validateBoolConfigValue('locking', true);
		$rules->validateBoolConfigValue('locking', false);
		$rules->validateBoolConfigValue('locking', null);
		foreach ([1, 0, 'true', ''] as $value) {
			$this->assertSame(
				"Configuration 'locking' must be a boolean or null",
				$this->refusal(fn () => $rules->validateBoolConfigValue('locking', $value))
			);
		}
	}//end testBoolConfigValueIsBoolOrNull()

	public function testAbsentConfigIsNullAndAnythingElseMustBeAnArray(): void {
		$rules = new ConfigurationValueRules();
		$this->assertTrue($rules->isAbsentConfig(null, 'nope'));
		$this->assertFalse($rules->isAbsentConfig([], 'nope'));
		$this->assertFalse($rules->isAbsentConfig(['a' => 1], 'nope'));
		$this->assertSame('nope', $this->refusal(fn () => $rules->isAbsentConfig('', 'nope')));
		$this->assertSame('nope', $this->refusal(fn () => $rules->isAbsentConfig(false, 'nope')));
	}//end testAbsentConfigIsNullAndAnythingElseMustBeAnArray()

	public function testAllowedTagsAreStrings(): void {
		$rules = new ConfigurationValueRules();
		$rules->validateAllowedTagsValue(null);
		$rules->validateAllowedTagsValue([]);
		$rules->validateAllowedTagsValue(['urgent', 'intern']);
		$this->assertSame(
			"Configuration 'allowedTags' must be an array or null",
			$this->refusal(fn () => $rules->validateAllowedTagsValue('urgent'))
		);
		$this->assertSame("All values in 'allowedTags' must be strings", $this->refusal(fn () => $rules->validateAllowedTagsValue(['urgent', 3])));
	}//end testAllowedTagsAreStrings()

	public function testMailObjectTemplateKeysAreNamesAndValuesScalars(): void {
		$rules = new ConfigurationValueRules();
		$rules->validateMailObjectTemplateValue(null);
		$rules->validateMailObjectTemplateValue([]);
		$rules->validateMailObjectTemplateValue(['title' => '{subject}', 'priority' => 2, 'urgent' => false]);

		$this->assertSame(
			"Configuration 'mailObjectTemplate' must be an object or null",
			$this->refusal(fn () => $rules->validateMailObjectTemplateValue('x'))
		);
		$this->assertSame(
			"All keys in 'mailObjectTemplate' must be non-empty property names",
			$this->refusal(fn () => $rules->validateMailObjectTemplateValue(['{subject}']))
		);
		$this->assertSame(
			"All keys in 'mailObjectTemplate' must be non-empty property names",
			$this->refusal(fn () => $rules->validateMailObjectTemplateValue(['' => 'x']))
		);
		$this->assertSame(
			"Value for 'title' in 'mailObjectTemplate' must be a scalar",
			$this->refusal(fn () => $rules->validateMailObjectTemplateValue(['title' => ['a']]))
		);
		$this->assertSame(
			"Value for 'title' in 'mailObjectTemplate' must be a scalar",
			$this->refusal(fn () => $rules->validateMailObjectTemplateValue(['title' => null]))
		);
	}//end testMailObjectTemplateKeysAreNamesAndValuesScalars()
}//end class
