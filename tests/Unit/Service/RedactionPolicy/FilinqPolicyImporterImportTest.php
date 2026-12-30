<?php

/**
 * FilinqPolicyImporter: the import run and the term rule each filinq object becomes.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\RedactionPolicy;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\RedactionPolicy\FilinqPolicyImporter;
use OCA\OpenRegister\Service\RedactionPolicy\ObjectTermRuleSource;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\RedactionPolicy\FilinqPolicyImporter::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\LockTerms::class)]
#[UsesClass(\OCA\OpenRegister\Db\SoftDeletion::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
final class FilinqPolicyImporterImportTest extends TestCase {

	/**
	 * An importer over an object service that serves the given objects per schema and records saves.
	 *
	 * @param array<string, array<int, mixed>> $bySchema The objects per schema slug.
	 * @param array<int, array>                $saves    Receives [object, uuid] per save.
	 * @param bool                             $exists   Whether the filinq register exists.
	 *
	 * @return FilinqPolicyImporter
	 */
	private function importer(array $bySchema, array &$saves, bool $exists=true): FilinqPolicyImporter {
		$service = $this->createMock(ObjectOperationsInterface::class);
		$service->method('runAsSystem')->willReturnCallback(static fn (callable $op): mixed => $op());
		if ($exists === false) {
			$service->method('setRegister')->willThrowException(new DoesNotExistException('none'));
		} else {
			$service->method('setRegister')->willReturnSelf();
		}

		$service->method('findAll')->willReturnCallback(
			static function (array $config, bool $_rbac, bool $_multitenancy) use ($bySchema): array {
				TestCase::assertFalse($_rbac);
				TestCase::assertFalse($_multitenancy);
				TestCase::assertSame(0, $config['offset']);
				return ($bySchema[$config['filters']['schema']] ?? []);
			}
		);
		$service->method('saveObject')->willReturnCallback(
			static function (array $object, ObjectSaveOptions $options) use (&$saves): ObjectEntity {
				$saves[] = [$object, $options->uuid];
				return new ObjectEntity();
			}
		);

		return new FilinqPolicyImporter($service);
	}//end importer()

	/**
	 * Without a filinq register nothing is read or written.
	 *
	 * @return void
	 */
	public function testNoFilinqRegisterImportsNothing(): void {
		$saves  = [];
		$result = $this->importer([], $saves, false)->import();

		$this->assertSame(['filinq' => false, 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => []], $result);
		$this->assertSame([], $saves);
	}//end testNoFilinqRegisterImportsNothing()

	/**
	 * Prohibitions and entity consents are created, updated or left; unusable ones and document consents are not.
	 *
	 * @return void
	 */
	public function testImportCreatesUpdatesLeavesAndSkips(): void {
		$existingSame = ['list' => 'never', 'entityType' => null, 'matchRules' => [['type' => 'exact', 'value' => 'Pietersen']],
			'active' => true, 'scope' => 'organisation', 'layer' => 'local', 'source' => 'c-1', '@self' => ['id' => 'r-1']];
		$existingSame = array_filter($existingSame, static fn ($v): bool => $v !== null);

		$saves  = [];
		$result = $this->importer(
			[
				FilinqPolicyImporter::PROHIBITION => [
					['@self' => ['id' => 'p-1'], 'primaryName' => 'Jansen', 'reason' => 'threat', 'legalAuthority' => 'art. 5'],
					['@self' => ['id' => 'p-2'], 'primaryName' => '  '],
					['id' => 'p-3', 'primaryName' => 'De Vries', 'active' => false],
				],
				FilinqPolicyImporter::CONSENT => [
					['@self' => ['id' => 'c-1'], 'scope' => 'entity', 'entityText' => 'Pietersen'],
					['@self' => ['id' => 'c-2'], 'scope' => 'document', 'entityText' => 'Bakker'],
					['@self' => ['id' => 'c-3'], 'scope' => 'entity', 'entityText' => 'Visser', 'notes' => 'ok'],
				],
				ObjectTermRuleSource::SCHEMA => [
					$existingSame,
					['source' => 'p-3', 'list' => 'always', '@self' => ['id' => 'r-3']],
					['source' => '', '@self' => ['id' => 'r-x']],
				],
			],
			$saves
		)->import();

		$this->assertSame(['filinq' => true, 'created' => 2, 'updated' => 1, 'unchanged' => 1, 'skipped' => ['p-2']], $result);
		$this->assertSame(['p-1', 'p-3', 'c-3'], array_map(static fn (array $s): string => $s[0]['source'], $saves));
		$this->assertSame([null, 'r-3', null], array_map(static fn (array $s): ?string => $s[1], $saves));
		$this->assertFalse($saves[1][0]['active']);
	}//end testImportCreatesUpdatesLeavesAndSkips()

	/**
	 * An entity object served as an ObjectEntity is read through its serialisation.
	 *
	 * @return void
	 */
	public function testObjectEntitiesAreReadAsArrays(): void {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn(['@self' => ['id' => 'p-9'], 'primaryName' => 'Smit']);

		$saves  = [];
		$result = $this->importer([FilinqPolicyImporter::PROHIBITION => [$entity, 'junk']], $saves)->import();

		$this->assertSame(1, $result['created']);
		$this->assertSame('p-9', $saves[0][0]['source']);
	}//end testObjectEntitiesAreReadAsArrays()

	/**
	 * A prohibition maps its name, authority and reason onto an always rule.
	 *
	 * @return void
	 */
	public function testRuleForAProhibition(): void {
		$rule = FilinqPolicyImporter::ruleFor(
			[
				'@self' => ['id' => 'p-1'], 'primaryName' => 'Jansen', 'entityText' => 'ignored',
				'legalAuthority' => 'art. 5', 'legalBasis' => 'ignored', 'reason' => 'threat', 'notes' => 'ignored',
				'entityType' => 'person', 'bases' => ['5.1.2e', 3], 'validFrom' => '2026-01-01', 'validUntil' => '',
			],
			'always'
		);

		$this->assertSame(
			[
				'list' => 'always', 'entityType' => 'person', 'matchRules' => [['type' => 'exact', 'value' => 'Jansen']],
				'reason' => 'threat', 'legalAuthority' => 'art. 5', 'bases' => ['5.1.2e'], 'validFrom' => '2026-01-01',
				'active' => true, 'scope' => 'organisation', 'layer' => 'local', 'source' => 'p-1',
			],
			$rule
		);
	}//end testRuleForAProhibition()

	/**
	 * A consent maps its entity text, legal basis and notes onto a never rule; its own match rules win.
	 *
	 * @return void
	 */
	public function testRuleForAConsent(): void {
		$rule = FilinqPolicyImporter::ruleFor(
			[
				'id' => 'c-1', 'primaryName' => 'ignored', 'entityText' => 'Visser', 'legalBasis' => 'consent',
				'legalAuthority' => 'ignored', 'notes' => 'signed', 'reason' => 'ignored',
				'matchRules' => [['type' => 'kvk', 'value' => '12345678'], ['type' => 'regex', 'value' => '.*']],
			],
			'never'
		);

		$this->assertSame(
			[
				'list' => 'never', 'matchRules' => [['type' => 'kvk', 'value' => '12345678']], 'reason' => 'signed',
				'legalAuthority' => 'consent', 'active' => true, 'scope' => 'organisation', 'layer' => 'local', 'source' => 'c-1',
			],
			$rule
		);
	}//end testRuleForAConsent()

	/**
	 * No rule without a source uuid or without any usable match value; a long value is cut.
	 *
	 * @return void
	 */
	public function testRuleForRefusesAndCuts(): void {
		$this->assertNull(FilinqPolicyImporter::ruleFor(['primaryName' => 'Jansen'], 'always'));
		$this->assertNull(FilinqPolicyImporter::ruleFor(['id' => 'x', 'matchRules' => 'junk'], 'never'));

		$rule = FilinqPolicyImporter::ruleFor(['id' => 'x', 'primaryName' => str_repeat('a', 600)], 'always');
		$this->assertSame(500, mb_strlen($rule['matchRules'][0]['value']));
	}//end testRuleForRefusesAndCuts()
}//end class
