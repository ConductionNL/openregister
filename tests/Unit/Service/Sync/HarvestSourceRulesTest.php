<?php

/**
 * HarvestSourceRulesTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Sync
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sync;

use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Service\Sync\HarvestSourceRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The fields a harvested record may not set itself: protected fields and the provenance properties.
 *
 * The run limit (maxItemsPerRun) is covered by HarvestSourceRulesMaxItemsTest.
 */
#[CoversClass(HarvestSourceRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Source::class)]
class HarvestSourceRulesTest extends TestCase {

	private static function source(?array $protectedFields=null, ?array $provenance=null): Source {
		$source = new Source();
		$source->setUuid('source-uuid');
		$source->setProtectedFields($protectedFields);
		$source->setProvenance($provenance);

		return $source;
	}//end source()

	public function testOnlyNonEmptyStringsAreProtectedFields(): void {
		$source = self::source(protectedFields: ['owner', '', 7, null, 'status']);

		$this->assertSame(['owner', 'status'], HarvestSourceRules::protectedFieldsOf($source));
		$this->assertSame([], HarvestSourceRules::protectedFieldsOf(self::source()));
	}//end testOnlyNonEmptyStringsAreProtectedFields()

	public function testProtectedFieldsAreDroppedFromTheHarvestedRecord(): void {
		$payload = ['title' => 'A', 'owner' => 'mallory', 'status' => 'closed'];

		$this->assertSame(
			['title' => 'A'],
			HarvestSourceRules::guarded(self::source(protectedFields: ['owner', 'status']), $payload, 'ext-1')
		);
	}//end testProtectedFieldsAreDroppedFromTheHarvestedRecord()

	public function testProvenancePropertiesGetTheExternalIdAndTheSource(): void {
		$source  = self::source(provenance: ['externalIdProperty' => 'externalId', 'sourceProperty' => 'harvestedFrom']);
		$payload = ['title' => 'A', 'externalId' => 'spoofed', 'harvestedFrom' => 'spoofed'];

		$this->assertSame(
			['title' => 'A', 'externalId' => 'ext-1', 'harvestedFrom' => 'source-uuid'],
			HarvestSourceRules::guarded($source, $payload, 'ext-1')
		);
	}//end testProvenancePropertiesGetTheExternalIdAndTheSource()

	public function testEmptyOrNonStringProvenanceNamesAreIgnored(): void {
		$source = self::source(provenance: ['externalIdProperty' => '', 'sourceProperty' => 12]);

		$this->assertSame(['title' => 'A'], HarvestSourceRules::guarded($source, ['title' => 'A'], 'ext-1'));
		$this->assertSame(['title' => 'A'], HarvestSourceRules::guarded(self::source(), ['title' => 'A'], 'ext-1'));
	}//end testEmptyOrNonStringProvenanceNamesAreIgnored()
}//end class
