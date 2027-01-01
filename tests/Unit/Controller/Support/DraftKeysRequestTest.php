<?php

/**
 * DraftKeysRequest reads whether a list request asks for draft keys.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-drafts-never-appear-as-objects-in-lists-or-search
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\DraftKeysRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\DraftKeysRequest::class)]
final class DraftKeysRequestTest extends TestCase {

	public function testTrueLikeValuesAsk(): void {
		foreach ([true, 'true', '1', 'yes', 'on', 1] as $value) {
			$this->assertTrue(DraftKeysRequest::asked(params: ['_drafts' => $value]), var_export($value, true));
		}
	}

	public function testAbsentOrFalseLikeValuesDoNotAsk(): void {
		$this->assertFalse(DraftKeysRequest::asked(params: []));
		foreach ([false, 'false', '0', 'no', '', 'maybe', null] as $value) {
			$this->assertFalse(DraftKeysRequest::asked(params: ['_drafts' => $value]), var_export($value, true));
		}
	}

	public function testOtherParametersDoNotAsk(): void {
		$this->assertFalse(DraftKeysRequest::asked(params: ['drafts' => 'true', '_limit' => 10]));
	}
}//end class
