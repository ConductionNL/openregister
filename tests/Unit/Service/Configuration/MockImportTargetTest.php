<?php

/**
 * Unit tests for MockImportTarget.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Configuration\MockImportTarget;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/data-import-export/spec.md
 */
#[CoversClass(MockImportTarget::class)]
#[UsesClass(Register::class)]
#[UsesClass(Schema::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Register\RegisterSchemaIds::class)]
class MockImportTargetTest extends TestCase {

	private Register $register;

	private Schema $template;

	private MockImportTarget $target;

	/** @var list<array{string, list<int>}> The findBySlugInIds calls. */
	private array $lookups = [];

	protected function setUp(): void {
		parent::setUp();
		$this->register = new Register();
		$this->register->setSlug('filinq');
		$this->register->setSchemas([7, '9']);
		$this->template = new Schema();
		$this->template->setSlug('template');

		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('find')->willReturnCallback(
			function (string|int $id, bool $_rbac = true, bool $_multitenancy = true): Register {
				if ($id === 'filinq') {
					return $this->register;
				}

				throw new DoesNotExistException('no ' . $id);
			}
		);
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('findBySlugInIds')->willReturnCallback(
			function (string $slug, array $schemaIds): ?Schema {
				$this->lookups[] = [$slug, $schemaIds];
				return ($slug === 'template') ? $this->template : null;
			}
		);
		$this->target = new MockImportTarget(registerMapper: $registers, schemaMapper: $schemas);
	}//end setUp()

	/**
	 * @param array<string, mixed> $registers The registers component.
	 * @param string|null          $type      The configuration type.
	 *
	 * @return array<string, mixed>
	 */
	private function payload(array $registers, ?string $type = 'mock'): array {
		$data = ['components' => ['registers' => $registers, 'schemas' => ['template' => ['slug' => 'template'], 'Other' => []]]];
		if ($type !== null) {
			$data['x-openregister'] = ['type' => $type];
		}

		return $data;
	}//end payload()

	public function testAConfigurationThatIsNotMockIsLeftToTheNormalImport(): void {
		$this->assertNull($this->target->resolve(data: $this->payload(['filinq' => ['slug' => 'filinq']], 'application')));
		$this->assertNull($this->target->resolve(data: $this->payload(['filinq' => ['slug' => 'filinq']], null)));
	}//end testAConfigurationThatIsNotMockIsLeftToTheNormalImport()

	public function testAMockForARegisterThatDoesNotExistIsLeftToTheNormalImport(): void {
		$this->assertNull($this->target->resolve(data: $this->payload(['filinq' => [], 'petstore-demo' => []])));
		$this->assertNull($this->target->resolve(data: $this->payload([])));
	}//end testAMockForARegisterThatDoesNotExistIsLeftToTheNormalImport()

	public function testAMockOntoAnInstalledRegisterFindsItsSchemasAmongTheRegistersOwn(): void {
		$found = $this->target->resolve(data: $this->payload(['FILINQ' => ['title' => 'Filinq']]));

		$this->assertSame(['filinq' => $this->register], $found['registers']);
		$this->assertSame(['template' => $this->template], $found['schemas']);
		$this->assertSame(['Other'], $found['missing']);
		$this->assertSame([['template', [7, 9]], ['Other', [7, 9]]], $this->lookups);
	}//end testAMockOntoAnInstalledRegisterFindsItsSchemasAmongTheRegistersOwn()

	public function testARegisterWithoutSchemasHoldsNone(): void {
		$this->register->setSchemas([]);
		$found = $this->target->resolve(data: $this->payload(['filinq' => []]));

		$this->assertSame([], $found['schemas']);
		$this->assertSame(['template', 'Other'], $found['missing']);
		$this->assertSame([], $this->lookups);
	}//end testARegisterWithoutSchemasHoldsNone()

	public function testObjectsOfMissingSchemasAreLeftOut(): void {
		$data = [
			'components' => ['objects' => [
				['@self' => ['schema' => 'template', 'slug' => 'a']],
				['@self' => ['schema' => 'other', 'slug' => 'b']],
				'not-an-object',
			]],
			'objects' => ['x' => ['@self' => ['schema' => 'Other']], 'y' => ['@self' => ['schema' => 'template']]],
		];

		$without = $this->target->withoutObjectsOf(data: $data, missing: ['Other']);

		$this->assertSame(2, $without['removed']);
		$this->assertSame([['@self' => ['schema' => 'template', 'slug' => 'a']], 'not-an-object'], $without['data']['components']['objects']);
		$this->assertSame(['y' => ['@self' => ['schema' => 'template']]], $without['data']['objects']);
	}//end testObjectsOfMissingSchemasAreLeftOut()

	public function testNothingMissingChangesNothing(): void {
		$data = ['components' => ['objects' => [['@self' => ['schema' => 'template']]]]];
		$this->assertSame(['data' => $data, 'removed' => 0], $this->target->withoutObjectsOf(data: $data, missing: []));
	}//end testNothingMissingChangesNothing()
}//end class
