<?php

/**
 * Tests for ODataEntityShaper: one search result row as an OData entity.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\OData
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\OData;

use DateTime;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ExplicitRevealMaskerInterface;
use OCA\OpenRegister\Kernel\Contracts\PropertyReadRulesInterface;
use OCA\OpenRegister\Kernel\Contracts\SchemaPermissionCheckInterface;
use OCA\OpenRegister\Search\Service\OData\ODataEntityShaper;
use OCA\OpenRegister\Search\Service\OData\ODataQueryTranslator;
use OCA\OpenRegister\Search\Service\OData\ODataReadRules;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ODataEntityShaper.
 */
class ODataEntityShaperTest extends TestCase {

	private ODataEntityShaper $shaper;

	protected function setUp(): void {
		parent::setUp();
		$properties = $this->createMock(PropertyReadRulesInterface::class);
		$properties->method('filterReadableProperties')->willReturnCallback(
			static function (Schema $schema, array $object): array {
				unset($object['bsn']);
				return $object;
			}
		);
		$masks = $this->createMock(ExplicitRevealMaskerInterface::class);
		$masks->method('masked')->willReturnCallback(
			static function (?Schema $schema, array $object): array {
				if (isset($object['iban']) === true) {
					$object['iban'] = '***';
				}

				return $object;
			}
		);
		$this->shaper = new ODataEntityShaper(
			rules: new ODataReadRules(
				permissions: $this->createMock(SchemaPermissionCheckInterface::class),
				propertyRbac: $properties,
				masks: $masks
			)
		);
	}

	public function testAnObjectBecomesItsReadableMaskedPropertiesKeyedByItsUuid(): void {
		$object = new ObjectEntity();
		$object->setUuid('u-1');
		$object->setObject(['status' => 'open', 'bsn' => '123', 'iban' => 'NL01']);
		$object->setCreated(new DateTime('2026-01-02T03:04:05+00:00'));

		$entity = $this->shaper->entity(
			schema: new Schema(),
			item: $object,
			translator: new ODataQueryTranslator(properties: ['status', 'bsn', 'iban']),
			select: null
		);

		$this->assertSame('u-1', $entity['id']);
		$this->assertSame('open', $entity['status']);
		$this->assertSame('***', $entity['iban']);
		$this->assertArrayNotHasKey('bsn', $entity);
		$this->assertSame('2026-01-02T03:04:05+00:00', $entity['created']);
	}

	public function testAnArrayRowTakesItsIdFromSelfAndASelectNarrowsIt(): void {
		$entity = $this->shaper->entity(
			schema: new Schema(),
			item: ['status' => 'open', 'naam' => 'A', '@self' => ['id' => 'u-2', 'owner' => 'alice']],
			translator: new ODataQueryTranslator(properties: ['status', 'naam']),
			select: ['naam', 'owner']
		);

		$this->assertSame(['id' => 'u-2', 'naam' => 'A', 'owner' => 'alice'], $entity);
	}
}
