<?php

/**
 * Direct tests for HarvestSourceRules::guarded.
 *
 * The payload a harvest may write: the source's protected fields dropped,
 * the external id and the source's uuid stamped into the provenance
 * properties the source names, whatever the remote payload carried there.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Sync
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md#requirement-protected-fields-and-provenance-are-never-taken-from-the-source-req-haf-008
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sync;

use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Service\Sync\HarvestSourceRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Sync\HarvestSourceRules::class)]
#[CoversMethod(\OCA\OpenRegister\Service\Sync\HarvestSourceRules::class, 'guarded')]
#[CoversMethod(\OCA\OpenRegister\Service\Sync\HarvestSourceRules::class, 'protectedFieldsOf')]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\Source::class)]
final class HarvestGuardedDirectTest extends TestCase {

	/**
	 * A source with these protected fields and provenance.
	 *
	 * @param array<int, mixed>|null    $protected  The protected fields.
	 * @param array<string, mixed>|null $provenance The provenance declaration.
	 *
	 * @return Source
	 */
	private function source(?array $protected, ?array $provenance): Source {
		$source = new Source();
		$source->setUuid('src-uuid-1');
		$source->setProtectedFields($protected);
		$source->setProvenance($provenance);
		return $source;
	}//end source()

	/**
	 * Protected fields are dropped from the payload, everything else stays as it came.
	 *
	 * @return void
	 */
	public function testProtectedFieldsAreDropped(): void {
		$payload = HarvestSourceRules::guarded(
			source: $this->source(['status', 'notes'], null),
			payload: ['title' => 'Permit', 'status' => 'closed', 'notes' => 'remote', 'amount' => 12],
			externalId: 'ext-9'
		);

		$this->assertSame(['title' => 'Permit', 'amount' => 12], $payload);
	}//end testProtectedFieldsAreDropped()

	/**
	 * The external id and the source's uuid are written into the provenance properties, over what the remote sent.
	 *
	 * @return void
	 */
	public function testProvenanceIsStampedOverTheRemoteValues(): void {
		$payload = HarvestSourceRules::guarded(
			source: $this->source(null, ['externalIdProperty' => 'externalId', 'sourceProperty' => 'harvestedFrom']),
			payload: ['title' => 'Permit', 'externalId' => 'forged', 'harvestedFrom' => 'elsewhere'],
			externalId: 'ext-9'
		);

		$this->assertSame(['title' => 'Permit', 'externalId' => 'ext-9', 'harvestedFrom' => 'src-uuid-1'], $payload);
	}//end testProvenanceIsStampedOverTheRemoteValues()

	/**
	 * A provenance property that is also protected still carries the stamped value: stamping comes after dropping.
	 *
	 * @return void
	 */
	public function testAProtectedProvenancePropertyIsStampedNotDropped(): void {
		$payload = HarvestSourceRules::guarded(
			source: $this->source(['externalId'], ['externalIdProperty' => 'externalId']),
			payload: ['externalId' => 'forged'],
			externalId: 'ext-9'
		);

		$this->assertSame(['externalId' => 'ext-9'], $payload);
	}//end testAProtectedProvenancePropertyIsStampedNotDropped()

	/**
	 * Blank or non-string provenance names stamp nothing; no provenance leaves the payload alone.
	 *
	 * @return void
	 */
	public function testBlankOrNonStringProvenanceNamesStampNothing(): void {
		$payload = ['title' => 'Permit'];

		foreach ([null, [], ['externalIdProperty' => '', 'sourceProperty' => ''], ['externalIdProperty' => 7, 'sourceProperty' => ['x']]] as $provenance) {
			$this->assertSame(
				$payload,
				HarvestSourceRules::guarded(source: $this->source(null, $provenance), payload: $payload, externalId: 'ext-9'),
				'provenance '.json_encode($provenance)
			);
		}
	}//end testBlankOrNonStringProvenanceNamesStampNothing()
}//end class
