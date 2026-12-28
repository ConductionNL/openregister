<?php

/**
 * Unit test for update from source, the check half (L1.8 source-update).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Check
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

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Check;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\SchemaImportException;
use OCA\OpenRegister\Service\SchemaImport\Check\LastCheck;
use OCA\OpenRegister\Service\SchemaImport\Check\SourceCheckInputs;
use OCA\OpenRegister\Service\SchemaImport\Check\SourceUpdateCheck;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderPresets;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderStore;
use OCA\OpenRegister\Service\SchemaImport\ProviderPreview;
use PHPUnit\Framework\TestCase;

/**
 * The check maps the source fresh, merges three ways, classifies safe or breaking, keeps local
 * properties and writes only importSource.lastCheck; the schema's properties stay as they are.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
 */
class SourceUpdateCheckTest extends TestCase {

	/**
	 * The schemas the mapper saved.
	 *
	 * @var array<int, Schema>
	 */
	private array $saved = [];

	/**
	 * A DON-imported schema with one local property.
	 *
	 * @param string $provider The provider id in its importSource.
	 *
	 * @return Schema The schema.
	 */
	private function schema(string $provider = 'don'): Schema {
		$schema = new Schema();
		$schema->setProperties(['name' => ['type' => 'string'], 'local' => ['type' => 'string']]);
		$schema->setConfiguration(['importSource' => ['provider' => $provider, 'reference' => 'api', 'baseline' => ['name' => ['type' => 'string']]]]);
		return $schema;
	}//end schema()

	/**
	 * The check over a preview that answers the given fresh properties.
	 *
	 * @param array<string, mixed> $fresh    The fresh properties.
	 * @param array<string, string> $upstream The upstream facts the preview answers.
	 *
	 * @return SourceUpdateCheck The check.
	 */
	private function check(array $fresh, array $upstream=['version' => '2026-12-20', 'fetchedAt' => '2026-12-23T03:00:00+00:00', 'commit' => 'aaaaaaa']): SourceUpdateCheck {
		$mapper = $this->createMock(SchemaMapperInterface::class);
		$mapper->method('update')->willReturnCallback(function (Schema $schema): Schema {
			$this->saved[] = $schema;
			return $schema;
		});
		$store = $this->createMock(SchemaProviderStore::class);
		$store->method('get')->willReturnCallback(static fn (string $id) => (new SchemaProviderPresets())->get($id));

		$preview = $this->createMock(ProviderPreview::class);
		$preview->method('draft')->willReturn(['properties' => $fresh, 'upstream' => $upstream]);

		return new SourceUpdateCheck(new SourceCheckInputs($mapper, $store, new \OCA\OpenRegister\Service\Schema\SchemaDiffService()), $preview);
	}//end check()

	/**
	 * An added property is a safe update; unchanged and local properties are kept; only lastCheck is written.
	 *
	 * @return void
	 */
	public function testAnAddedPropertyIsASafeUpdate(): void {
		$schema = $this->schema();
		$result = $this->check(['name' => ['type' => 'string'], 'email' => ['type' => 'string']])->check($schema, new LastCheck('now'));

		$this->assertSame(['version' => '2026-12-20', 'fetchedAt' => '2026-12-23T03:00:00+00:00', 'changed' => true], $result['upstream']);
		$this->assertSame(['added' => ['email'], 'removed' => [], 'changed' => [], 'keptLocal' => ['name', 'local'], 'conflicts' => []], $result['diff']);
		$this->assertSame('safe', $result['classification']);
		$this->assertSame([], $result['breaking']);
		$this->assertCount(1, $this->saved);
		$this->assertSame(['at' => 'now', 'upstreamVersion' => '2026-12-20', 'updateAvailable' => true], $schema->getConfiguration()['importSource']['lastCheck']);
		$this->assertSame(['name' => ['type' => 'string'], 'local' => ['type' => 'string']], $schema->getProperties());
	}//end testAnAddedPropertyIsASafeUpdate()

	/**
	 * A property the source dropped is a breaking update and is listed.
	 *
	 * @return void
	 */
	public function testARemovedPropertyIsBreaking(): void {
		$result = $this->check(['email' => ['type' => 'string']])->check($this->schema(), new LastCheck('now'));

		$this->assertSame(['name'], $result['diff']['removed']);
		$this->assertSame('breaking', $result['classification']);
		$this->assertSame(['name'], array_column($result['breaking'], 'property'));
	}//end testARemovedPropertyIsBreaking()

	/**
	 * A format the source adds to an imported property tightens it, so the real classifier calls the update breaking.
	 *
	 * @return void
	 */
	public function testAnUpstreamFormatAdditionIsBreaking(): void {
		$schema = new Schema();
		$schema->setProperties(['postcode' => ['type' => 'string']]);
		$schema->setConfiguration(['importSource' => ['provider' => 'don', 'reference' => 'api', 'baseline' => ['postcode' => ['type' => 'string']]]]);

		$result = $this->check(['postcode' => ['type' => 'string', 'format' => 'regex']])->check($schema, new LastCheck('now'));

		$this->assertSame(['postcode'], $result['diff']['changed']);
		$this->assertSame('breaking', $result['classification']);
		$this->assertSame(['postcode'], array_column($result['breaking'], 'property'));
		$this->assertSame(['postcode' => ['type' => 'string']], $schema->getProperties());
	}//end testAnUpstreamFormatAdditionIsBreaking()

	/**
	 * An unchanged source reports no change and leaves the mark off.
	 *
	 * @return void
	 */
	public function testAnUnchangedSourceIsNotMarked(): void {
		$schema = $this->schema();
		$result = $this->check(['name' => ['type' => 'string']])->check($schema, new LastCheck('now'));

		$this->assertFalse($result['upstream']['changed']);
		$this->assertSame('safe', $result['classification']);
		$this->assertFalse($schema->getConfiguration()['importSource']['lastCheck']['updateAvailable']);
	}//end testAnUnchangedSourceIsNotMarked()

	/**
	 * A schema without a known provider is refused with 422 and nothing is written.
	 *
	 * @return void
	 */
	public function testASchemaWithoutAProviderIsRefused(): void {
		try {
			$this->check([])->check($this->schema('gone'), new LastCheck('now'));
			$this->fail('Expected a refusal.');
		} catch (SchemaImportException $e) {
			$this->assertSame(422, $e->getHttpStatus());
		}

		$this->assertSame([], $this->saved);
	}//end testASchemaWithoutAProviderIsRefused()

	/**
	 * Scenario: Check for updates compares the migrated release to live.
	 *
	 * A schema the snapshot repair step migrated to `upstream.version` 27.01
	 * keeps its baseline; the check against live 30.1 marks it changed and
	 * diffs against that kept baseline, not against the local properties.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md
	 *
	 * @return void
	 */
	public function testCheckForUpdatesComparesTheMigratedReleaseToLive(): void {
		$schema = new Schema();
		$schema->setProperties(['name' => ['type' => 'string'], 'birthDate' => ['type' => 'string']]);
		$schema->setConfiguration(
			[
				'importSource' => [
					'dialect' => 'schema.org',
					'provider' => 'schemaorg',
					'reference' => 'https://schema.org/Person',
					'snapshotVersion' => 'schemaorg-current-https-27.01',
					'upstream' => ['version' => '27.01'],
					'baseline' => ['name' => ['type' => 'string'], 'birthDate' => ['type' => 'string']],
				],
			]
		);

		$fresh  = ['name' => ['type' => 'string'], 'birthDate' => ['type' => 'string'], 'pronouns' => ['type' => 'string']];
		$result = $this->check(fresh: $fresh, upstream: ['version' => '30.1', 'fetchedAt' => '2026-12-24T03:00:00+00:00'])->check($schema, new LastCheck('now'));

		$this->assertSame(['version' => '30.1', 'fetchedAt' => '2026-12-24T03:00:00+00:00', 'changed' => true], $result['upstream']);
		$this->assertSame(['pronouns'], $result['diff']['added']);
		$this->assertSame([], $result['diff']['removed']);
		$this->assertSame('safe', $result['classification']);
		$this->assertSame(['name' => ['type' => 'string'], 'birthDate' => ['type' => 'string']], $schema->getConfiguration()['importSource']['baseline']);
		$this->assertSame(['at' => 'now', 'upstreamVersion' => '30.1', 'updateAvailable' => true], $schema->getConfiguration()['importSource']['lastCheck']);
	}//end testCheckForUpdatesComparesTheMigratedReleaseToLive()
}//end class
