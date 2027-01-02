<?php

/**
 * Tail tests for the schema configuration rules: a blank preview URL and a disabled calendar provider.
 *
 * A `previewUrl` that is blank is not stored at all. A calendar provider that is
 * switched off is not asked for its start field or title template, so a
 * half-filled provider can be saved while it is off.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-a-draft-can-be-previewed-on-an-outside-site-through-an-expiring-link
 * @spec openspec/specs/calendar-provider/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\Schema;

use OCA\OpenRegister\Db\Schema\ConfigurationEntryRules;
use OCA\OpenRegister\Db\Schema\ConfigurationValueRules;
use OCA\OpenRegister\Db\Schema\PreviewUrlTemplate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConfigurationEntryRules::class)]
#[CoversClass(ConfigurationValueRules::class)]
#[UsesClass(PreviewUrlTemplate::class)]
#[UsesClass(\OCA\OpenRegister\Service\Calendar\CalendarDateDeclarationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Calendar\ObjectDateDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\TrimmedRequestParam::class)]
final class ConfigurationRulesTailTest extends TestCase {

	public function testABlankPreviewUrlIsNotStored(): void {
		$this->assertSame([], (new ConfigurationEntryRules(null))->validateConfigurationEntry('previewUrl', '   '));
	}

	public function testADisabledCalendarProviderIsNotAskedForItsRequiredFields(): void {
		$this->assertNull((new ConfigurationValueRules())->validateCalendarProviderConfig(['enabled' => false]));
	}
}
