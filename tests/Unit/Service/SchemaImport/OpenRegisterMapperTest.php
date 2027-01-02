<?php

/**
 * Unit test for the mapping guard rails (L1.6).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport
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

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport;

use OCA\OpenRegister\Service\SchemaImport\ImportBatchResult;
use OCA\OpenRegister\Service\SchemaImport\OpenRegisterMapper;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderPresets;
use OCA\OpenRegister\Service\Schemas\PropertyValidatorHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * REQ-SIE-004: no unions, formats from the validator's allowlist, no presentation, required from the source,
 * prefixed slugs, count in and count out.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
 */
#[CoversClass(\OCA\OpenRegister\Service\SchemaImport\OpenRegisterMapper::class)]
#[CoversClass(\OCA\OpenRegister\Service\SchemaImport\GuardedSchema::class)]
#[CoversClass(\OCA\OpenRegister\Service\SchemaImport\ImportBatchResult::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderPresets::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\PresetDialectAliases::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\GgmUploadImport::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\BrowseQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\BrowseResult::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\UpstreamVersion::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\SnapshotDialectImporter::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\SourceReference::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\ProbeResult::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\PropertyValidatorHandler::class)]
class OpenRegisterMapperTest extends TestCase {

	private OpenRegisterMapper $mapper;

	protected function setUp(): void {
		parent::setUp();
		$this->mapper = new OpenRegisterMapper();
	}

	private function preset(string $id): SchemaProvider {
		$provider = (new SchemaProviderPresets())->get($id);
		$this->assertNotNull($provider);
		return $provider;
	}

	public function testANullableUnionDoesNotDropTheSchema(): void {
		$guarded = $this->mapper->guard(['name' => ['type' => ['string', 'null']], 'age' => ['type' => 'integer', 'nullable' => true]]);

		$this->assertSame(['type' => 'string'], $guarded->properties['name']);
		$this->assertSame(['type' => 'integer'], $guarded->properties['age']);
		$this->assertSame(
			[['path' => 'name', 'message' => OpenRegisterMapper::NULLABLE_WARNING], ['path' => 'age', 'message' => OpenRegisterMapper::NULLABLE_WARNING]],
			$guarded->warnings
		);
	}

	public function testAUnionOfOnlyNullBecomesAString(): void {
		$this->assertSame(['type' => 'string'], $this->mapper->guard(['x' => ['type' => ['null']]])->properties['x']);
	}

	public function testWarningsBelongToOneGuardCall(): void {
		$this->mapper->guard(['x' => ['type' => ['string', 'null']]]);

		$this->assertSame([], $this->mapper->guard(['y' => ['type' => 'string']])->warnings);
	}

	public function testAnUnknownFormatIsKeptAsASourceNote(): void {
		$guarded = $this->mapper->guard(['group' => ['type' => 'string', 'format' => 'nc-group'], 'born' => ['type' => 'string', 'format' => 'date']]);

		$this->assertSame(['type' => 'string', 'x-source-format' => 'nc-group'], $guarded->properties['group']);
		$this->assertSame(['type' => 'string', 'format' => 'date'], $guarded->properties['born']);
		$this->assertSame('group', $guarded->warnings[0]['path']);
		$this->assertStringContainsString('nc-group', $guarded->warnings[0]['message']);
	}

	/**
	 * The property validator accepts a schema whose unknown format became a source note.
	 *
	 * Scenario "An unknown format is kept as a source note", last line: checked with the real handler.
	 *
	 * @return void
	 */
	public function testASourceNoteFormatIsAcceptedByThePropertyValidator(): void {
		$validator = new PropertyValidatorHandler();
		$guarded   = $this->mapper->guard(['group' => ['type' => 'string', 'format' => 'nc-group']]);

		$this->assertTrue($validator->validateProperties($guarded->properties));

		try {
			$validator->validateProperties(['group' => ['type' => 'string', 'format' => 'nc-group']]);
			$refused = false;
		} catch (\Exception $e) {
			$refused = true;
		}

		$this->assertTrue($refused, 'The unguarded property should be refused, or this test proves nothing.');
	}//end testASourceNoteFormatIsAcceptedByThePropertyValidator()

	public function testANonStringFormatIsDroppedWithAWarning(): void {
		$guarded = $this->mapper->guard(['x' => ['type' => 'string', 'format' => ['date']]]);

		$this->assertSame(['type' => 'string'], $guarded->properties['x']);
		$this->assertCount(1, $guarded->warnings);
	}

	public function testPresentationHintsAndPropertyLevelRequiredAreDropped(): void {
		$guarded = $this->mapper->guard(['body' => ['type' => 'string', 'widget' => 'textarea', 'ui:widget' => 'x', 'required' => true]]);

		$this->assertSame(['type' => 'string'], $guarded->properties['body']);
		$this->assertSame(['body', 'body'], array_column($guarded->warnings, 'path'));
	}

	public function testItemsAndNestedPropertiesAreGuardedWithTheirPath(): void {
		$guarded = $this->mapper->guard([
			'tags' => ['type' => 'array', 'items' => ['type' => ['string', 'null']]],
			'address' => ['type' => 'object', 'properties' => ['zip' => ['type' => 'string', 'format' => 'postcode'], 'note' => 'free']],
		]);

		$this->assertSame(['type' => 'string'], $guarded->properties['tags']['items']);
		$this->assertSame(['type' => 'string', 'x-source-format' => 'postcode'], $guarded->properties['address']['properties']['zip']);
		$this->assertSame('free', $guarded->properties['address']['properties']['note']);
		$this->assertSame(['tags.items', 'address.zip'], array_column($guarded->warnings, 'path'));
	}

	public function testANestedRequiredFlagSurvivesAndAFlagThatIsNotTrueDoesNot(): void {
		$guarded = $this->mapper->guard([
			'contact' => ['type' => 'object', 'properties' => [
				'email' => ['type' => 'string', 'required' => true],
				'name'  => ['type' => 'string', 'required' => false],
				'url'   => ['type' => 'string'],
			]],
			'servers' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['url' => ['type' => 'string', 'required' => true]]]],
		]);

		$contact = $guarded->properties['contact']['properties'];
		$this->assertTrue($contact['email']['required']);
		$this->assertArrayNotHasKey('required', $contact['name']);
		$this->assertArrayNotHasKey('required', $contact['url']);
		$this->assertTrue($guarded->properties['servers']['items']['properties']['url']['required']);
		$this->assertArrayNotHasKey('required', $guarded->properties['contact']);
	}

	public function testRequiredComesOnlyFromTheSourceAndOnlyForPropertiesThatExist(): void {
		$guarded = $this->mapper->guard(['a' => ['type' => 'string'], 'b' => ['type' => 'string']], ['b', 'missing', 3, 'b']);

		$this->assertSame(['b'], $guarded->required);
		$this->assertSame([], $this->mapper->guard(['a' => ['type' => 'string']])->required);
	}

	public function testThePresetPrefixIsProposedAndCanBeChanged(): void {
		$this->assertSame('ggm-nummeraanduiding', $this->mapper->proposeSlug($this->preset('ggm'), 'Nummeraanduiding'));
		$this->assertSame('ggm-adresseerbaar-object', $this->mapper->proposeSlug($this->preset('ggm'), 'AdresseerbaarObject'));
		$this->assertSame('nummeraanduiding', $this->mapper->chosenSlug(' Nummeraanduiding '));
		$this->assertNull($this->mapper->chosenSlug('   '));
		$this->assertNull($this->mapper->chosenSlug(null));
		$this->assertSame('don-api', $this->mapper->proposeSlug($this->preset('don'), 'api'));
		$this->assertSame('schemaorg-person', $this->mapper->proposeSlug($this->preset('schemaorg'), 'Person'));
	}

	public function testACustomProviderHasNoPrefixByDefaultAndAnEmptyTitleStillGetsASlug(): void {
		$custom = new SchemaProvider(['id' => 'trees', 'preset' => null, 'kind' => 'json-schema-url', 'dialect' => 'json-schema', 'title' => 'Trees', 'enabled' => true, 'config' => [], 'license' => []]);

		$this->assertSame('boom-soort', $this->mapper->proposeSlug($custom, 'Boom soort'));
		$this->assertSame('schema', $this->mapper->proposeSlug($custom, '!!!'));
		$this->assertSame('ggm-schema', $this->mapper->proposeSlug($this->preset('ggm'), ''));
	}

	public function testASlugCollisionIsFoundWhateverTheCase(): void {
		$this->assertTrue($this->mapper->collides('ggm-buurt', ['GGM-Buurt', 'other']));
		$this->assertFalse($this->mapper->collides('ggm-buurt', ['ggm-buurt-2']));
	}

	public function testABatchReportsWhatItDropped(): void {
		$result = new ImportBatchResult([
			'requested' => 3,
			'created' => [['reference' => 'a', 'slug' => 'a'], ['reference' => 'b', 'slug' => 'b']],
			'dropped' => [['reference' => 'c', 'reason' => 'validation_failed', 'path' => 'x']],
		]);

		$this->assertSame(207, $result->httpStatus());
		$this->assertSame(3, $result->toArray()['requested']);
		$this->assertCount(1, $result->toArray()['dropped']);
		$this->assertSame(200, (new ImportBatchResult(['requested' => 1, 'created' => [['reference' => 'a']]]))->httpStatus());
		$this->assertSame(422, (new ImportBatchResult(['requested' => 1, 'skipped' => [['reference' => 'a', 'reason' => 'x']]]))->httpStatus());
		$this->assertSame(207, (new ImportBatchResult(['requested' => 2, 'updated' => [['reference' => 'a']], 'skipped' => [['reference' => 'b', 'reason' => 'x']]]))->httpStatus());
	}
}
