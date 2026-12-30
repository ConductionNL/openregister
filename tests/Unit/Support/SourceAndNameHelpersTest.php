<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for static helpers no test called by name:
 * CacheHandler::objectNameSource, ShippedRegisterBaseline::shippedParts,
 * ApprovalChainAnnotationInstaller::templateVersionOf (form-less chains stay at
 * version 1, a chain with forms gets a stable version above 1 that fits a
 * signed 32-bit column), FolderBind::fromSelfData, ODataService::entitySetName
 * and PersonRegisterSource::submittedPersonRegister (a persons register without
 * a purpose is refused, not ignored).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\PersonRegisterPurposeMissingException;
use OCA\OpenRegister\Search\Service\OData\ODataService;
use OCA\OpenRegister\Service\Anonymisation\PersonRegisterSource;
use OCA\OpenRegister\Service\ApprovalChainAnnotationInstaller;
use OCA\OpenRegister\Service\Configuration\ShippedRegisterBaseline;
use OCA\OpenRegister\Service\Object\CacheHandler;
use OCA\OpenRegister\Service\Object\SaveObject\FolderBind;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Object\CacheHandler::class)]
#[CoversClass(\OCA\OpenRegister\Service\Configuration\ShippedRegisterBaseline::class)]
#[CoversClass(\OCA\OpenRegister\Service\ApprovalChainAnnotationInstaller::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\SaveObject\FolderBind::class)]
#[CoversClass(\OCA\OpenRegister\Search\Service\OData\ODataService::class)]
#[CoversClass(\OCA\OpenRegister\Service\Anonymisation\PersonRegisterSource::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class SourceAndNameHelpersTest extends TestCase {

	public function testObjectNameSourceNeedsTwoNumericIds(): void {
		$this->assertSame('3:7', CacheHandler::objectNameSource(3, 7));
		$this->assertSame('3:7', CacheHandler::objectNameSource('3', '7'));
		$this->assertNull(CacheHandler::objectNameSource('people', 7));
		$this->assertNull(CacheHandler::objectNameSource(3, 'person'));
		$this->assertNull(CacheHandler::objectNameSource(null, 7));
		$this->assertNull(CacheHandler::objectNameSource(3, ''));
	}

	public function testShippedPartsKeepsTheFourPartsThatArePresent(): void {
		$this->assertSame(
			['title' => 'T', 'authorization' => null, 'configuration' => []],
			ShippedRegisterBaseline::shippedParts(
				['slug' => 's', 'configuration' => [], 'title' => 'T', 'authorization' => null, 'schemas' => [1]]
			)
		);
		$this->assertSame([], ShippedRegisterBaseline::shippedParts(['slug' => 's']));
	}

	public function testAChainWithoutFormsKeepsVersionOne(): void {
		$this->assertSame(1, ApprovalChainAnnotationInstaller::templateVersionOf([]));
		$this->assertSame(1, ApprovalChainAnnotationInstaller::templateVersionOf([['order' => 1, 'role' => 'x'], ['order' => 2]]));
	}

	public function testAChainWithFormsGetsAStableVersionAboveOne(): void {
		$positions = [['order' => 2, 'form' => 'b'], ['order' => 1, 'form' => 'a'], ['order' => 3]];
		$version = ApprovalChainAnnotationInstaller::templateVersionOf($positions);

		$this->assertGreaterThan(1, $version);
		$this->assertLessThanOrEqual(0x3FFFFFFF + 2, $version);
		$this->assertSame($version, ApprovalChainAnnotationInstaller::templateVersionOf($positions));
		$this->assertSame(((crc32((string) json_encode([2 => 'b', 1 => 'a'])) & 0x3FFFFFFF) + 2), $version);
		$this->assertNotSame($version, ApprovalChainAnnotationInstaller::templateVersionOf([['order' => 2, 'form' => 'c'], ['order' => 1, 'form' => 'a']]));
		$this->assertNotSame($version, ApprovalChainAnnotationInstaller::templateVersionOf([['order' => 1, 'form' => 'b'], ['order' => 2, 'form' => 'a']]));
	}

	public function testFolderBindFromSelfData(): void {
		$user = $this->createMock(IUser::class);
		$bind = FolderBind::fromSelfData(['folder' => 42], $user);

		$this->assertNotNull($bind);
		$this->assertSame('42', $bind->folder);
		$this->assertSame($user, $bind->actingUser);
		$this->assertSame('/Cases/1', FolderBind::fromSelfData(['folder' => '/Cases/1'], null)?->folder);

		foreach ([[], ['folder' => null], ['folder' => ''], ['folder' => 0], ['folder' => '0'], ['folder' => []]] as $selfData) {
			$this->assertNull(FolderBind::fromSelfData($selfData, $user), var_export($selfData, true));
		}
	}

	private function register(?string $slug, int $id): Register {
		$register = new Register();
		$register->setSlug($slug);
		$register->setId($id);
		return $register;
	}

	private function schema(?string $slug, int $id): Schema {
		$schema = new Schema();
		$schema->setSlug($slug);
		$schema->setId($id);
		return $schema;
	}

	public function testEntitySetNameIsASafeIdentifier(): void {
		$this->assertSame('cases_zaak', ODataService::entitySetName($this->register('cases', 1), $this->schema('zaak', 2)));
		$this->assertSame('my_cases_zaak_type', ODataService::entitySetName($this->register('my-cases', 1), $this->schema('zaak.type', 2)));
		$this->assertSame('_5_9', ODataService::entitySetName($this->register(null, 5), $this->schema('', 9)));
		$this->assertSame('_2024_zaak', ODataService::entitySetName($this->register('2024', 1), $this->schema('zaak', 2)));
		$this->assertSame('_r_s', ODataService::entitySetName($this->register('_r', 1), $this->schema('s', 2)));
		// The replacement works on bytes: the two bytes of an é become two underscores.
		$this->assertSame('caf___s', ODataService::entitySetName($this->register('café', 1), $this->schema('s', 2)));
	}

	public function testSubmittedPersonRegisterWithAPurpose(): void {
		$this->assertSame(
			['type' => 'schema', 'register' => 'crm', 'schema' => 'person', 'nameProperty' => 'name', 'purpose' => 'case handling'],
			PersonRegisterSource::submittedPersonRegister(
				['type' => 'schema', 'register' => ' crm ', 'schema' => 'person', 'nameProperty' => ' ', 'purpose' => ' case handling ']
			)
		);
		$this->assertSame(
			['type' => 'contacts', 'addressBook' => 'clients', 'purpose' => 'p'],
			PersonRegisterSource::submittedPersonRegister(['type' => 'contacts', 'addressBook' => 'clients', 'purpose' => 'p'])
		);
	}

	public function testNoSourceSubmittedIsNull(): void {
		$values = [
			null, 'crm', [], ['type' => 'other'], ['type' => 'schema', 'register' => 'crm'],
			['type' => 'schema', 'schema' => 'person', 'purpose' => 'p'], ['type' => 'contacts', 'addressBook' => ' ', 'purpose' => 'p'],
		];
		foreach ($values as $value) {
			$this->assertNull(PersonRegisterSource::submittedPersonRegister($value), var_export($value, true));
		}
	}

	public function testASourceWithoutAPurposeIsRefused(): void {
		$values = [
			['type' => 'schema', 'register' => 'crm', 'schema' => 'person'],
			['type' => 'contacts', 'addressBook' => 'clients', 'purpose' => '  '],
		];
		foreach ($values as $value) {
			try {
				PersonRegisterSource::submittedPersonRegister($value);
				$this->fail('a persons register without a purpose should be refused');
			} catch (PersonRegisterPurposeMissingException $e) {
				$this->assertSame(
					'anonymisation.personRegister needs a purpose: the persons register is only read for a declared purpose',
					$e->getMessage()
				);
			}
		}
	}
}
