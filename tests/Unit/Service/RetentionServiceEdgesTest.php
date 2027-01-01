<?php

/**
 * RetentionService edges: action dates without an archive or source property, the selectielijst lookup, and bron references.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Compliance\ArchivalSettingsInterface;
use OCA\OpenRegister\Service\Archival\DestructionListTally;
use OCA\OpenRegister\Service\Archival\ArchiveActionDateCalculator;
use OCA\OpenRegister\Service\Archival\RetentionRowScanner;
use OCA\OpenRegister\Service\Archival\SelectielijstResolver;
use OCA\OpenRegister\Service\RecordUpdate;
use OCA\OpenRegister\Service\RetentionRules;
use OCA\OpenRegister\Service\RetentionService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\RetentionService::class)]
#[UsesClass(\OCA\OpenRegister\Service\RetentionRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\RecordUpdate::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\DestructionListTally::class)]
final class RetentionServiceEdgesTest extends TestCase {

	/**
	 * The service, built without its stores; the rules are set when given.
	 *
	 * @param RetentionRules|null $rules The rules
	 *
	 * @return RetentionService
	 */
	private function service(?RetentionRules $rules=null): RetentionService {
		$service = (new \ReflectionClass(RetentionService::class))->newInstanceWithoutConstructor();
		if ($rules !== null) {
			(function (RetentionRules $rules): void {
				$this->rules = $rules;
			})->call($service, $rules);
		}

		return $service;
	}//end service()

	/**
	 * Rules over the given calculator and resolver.
	 *
	 * @param ArchiveActionDateCalculator $calculator The calculator
	 * @param SelectielijstResolver       $resolver   The resolver
	 *
	 * @return RetentionRules
	 */
	private function rules(ArchiveActionDateCalculator $calculator, SelectielijstResolver $resolver): RetentionRules {
		return new RetentionRules(
			$this->createMock(ArchivalSettingsInterface::class),
			$this->createMock(RetentionRowScanner::class),
			$calculator,
			$resolver
		);
	}//end rules()

	/**
	 * Without an enabled archive the action date is left alone.
	 *
	 * @return void
	 */
	public function testNoArchiveLeavesTheObject(): void {
		$object = new ObjectEntity();

		$this->assertSame($object, $this->service()->recalculateActionDate(new RecordUpdate(object: $object, schema: new Schema(), previousData: [])));
	}//end testNoArchiveLeavesTheObject()

	/**
	 * An archive without a source property for the date leaves the object alone.
	 *
	 * @return void
	 */
	public function testNoSourcePropertyLeavesTheObject(): void {
		$calculator = $this->createMock(ArchiveActionDateCalculator::class);
		$calculator->expects($this->once())->method('sourcePropertyOf')->with(['enabled' => true])->willReturn(null);

		$schema = new Schema();
		$schema->setArchive(['enabled' => true]);
		$object = new ObjectEntity();

		$service = $this->service($this->rules($calculator, $this->createMock(SelectielijstResolver::class)));

		$this->assertSame($object, $service->recalculateActionDate(new RecordUpdate(object: $object, schema: $schema, previousData: [])));
	}//end testNoSourcePropertyLeavesTheObject()

	/**
	 * The selectielijst lookup is the resolver's.
	 *
	 * @return void
	 */
	public function testTheSelectielijstLookupIsTheResolvers(): void {
		$resolver = $this->createMock(SelectielijstResolver::class);
		$resolver->expects($this->once())->method('lookupSelectielijstEntry')->with('1.1')->willReturn(['category' => '1.1']);

		$service = $this->service($this->rules($this->createMock(ArchiveActionDateCalculator::class), $resolver));

		$this->assertSame(['category' => '1.1'], $service->lookupSelectielijstEntry('1.1'));
	}//end testTheSelectielijstLookupIsTheResolvers()

	/**
	 * The bron references of a destruction list are its objects' distinct sources.
	 *
	 * @return void
	 */
	public function testBronReferencesAreDistinct(): void {
		$bronnen = (new DestructionListTally())->selectionListSources(
			destructionList: ['objects' => [['selectielijstBron' => 'sl-2020'], [], ['selectielijstBron' => 'sl-2020'], ['selectielijstBron' => 'sl-2017']]]
		);

		$this->assertSame(['sl-2020', 'sl-2017'], $bronnen);
	}//end testBronReferencesAreDistinct()
}//end class
