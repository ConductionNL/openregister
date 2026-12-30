<?php

/**
 * Tests for ODataReadablePairs: which register/schema pairs an OData caller may read.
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

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ExplicitRevealMaskerInterface;
use OCA\OpenRegister\Kernel\Contracts\PropertyReadRulesInterface;
use OCA\OpenRegister\Kernel\Contracts\ReadPurposeCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\SchemaPermissionCheckInterface;
use OCA\OpenRegister\Search\Service\OData\ODataReadablePairs;
use OCA\OpenRegister\Search\Service\OData\ODataEntityReads;
use OCA\OpenRegister\Search\Service\OData\ODataReadRules;
use OCA\OpenRegister\Search\Service\OData\ODataRefusal;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Tests for ODataReadablePairs.
 */
class ODataReadablePairsTest extends TestCase {

	private Register $register;
	private Schema $open;
	private Schema $closed;

	protected function setUp(): void {
		parent::setUp();
		$this->register = new Register();
		$this->register->setId(4);
		$this->register->setSchemas([12, 13]);
		$this->open = new Schema();
		$this->open->setId(12);
		$this->open->setSlug('open');
		$this->closed = new Schema();
		$this->closed->setId(13);
		$this->closed->setSlug('closed');
	}

	/**
	 * The pairs under test: schema `closed` may not be read, and an optional purpose guard.
	 *
	 * @param ReadPurposeCheckInterface|null $purpose The purpose guard, or null for none.
	 *
	 * @return ODataReadablePairs The pairs.
	 */
	private function pairs(?ReadPurposeCheckInterface $purpose = null): ODataReadablePairs {
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('findAll')->willReturn([$this->register]);
		$registers->method('find')->willReturnCallback(
			fn (string|int $id): Register => (string)$id === '4' ? $this->register : throw new RuntimeException('no')
		);
		$byId    = [12 => $this->open, 13 => $this->closed];
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturnCallback(fn (string|int $id): Schema => $byId[(int)$id] ?? throw new RuntimeException('no'));
		$schemas->method('findBySlugInIds')->willReturnCallback(fn (string $slug): ?Schema => ['open' => $this->open, 'closed' => $this->closed][$slug] ?? null);

		$permissions = $this->createMock(SchemaPermissionCheckInterface::class);
		$permissions->method('checkPermission')->willReturnCallback(
			static function (Schema $schema): void {
				if ($schema->getSlug() === 'closed') {
					throw new RuntimeException('no');
				}
			}
		);
		$rules = new ODataReadRules(
			permissions: $permissions,
			propertyRbac: $this->createMock(PropertyReadRulesInterface::class),
			masks: $this->createMock(ExplicitRevealMaskerInterface::class),
			purposeGuard: $purpose
		);

		return new ODataReadablePairs(registers: $registers, schemas: $schemas, reads: new ODataEntityReads(rules: $rules));
	}

	public function testOnlyTheSchemasTheCallerMayReadAreListed(): void {
		$this->assertSame([[$this->register, $this->open]], $this->pairs()->readablePairs());
	}

	public function testAPurposeGuardThatRefusesHidesThePair(): void {
		$purpose = $this->createMock(ReadPurposeCheckInterface::class);
		$purpose->method('allows')->willReturn(false);

		$this->assertSame([], $this->pairs(purpose: $purpose)->readablePairs());
	}

	public function testAReadablePairResolvesByRegisterIdAndSchemaSlug(): void {
		$this->assertSame([$this->register, $this->open], $this->pairs()->readablePair(registerRef: '4', schemaRef: 'open'));
	}

	public function testAnUnreadableSchemaIsNotFoundRatherThanForbidden(): void {
		try {
			$this->pairs()->readablePair(registerRef: '4', schemaRef: 'closed');
			$this->fail('expected a refusal');
		} catch (ODataRefusal $refusal) {
			$this->assertSame(404, $refusal->status);
		}
	}

	public function testAnUnknownRegisterIsNotFound(): void {
		$this->expectException(ODataRefusal::class);
		$this->pairs()->readablePair(registerRef: '99', schemaRef: 'open');
	}
}
