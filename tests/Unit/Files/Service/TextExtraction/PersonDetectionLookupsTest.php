<?php

/**
 * PersonDetectionLookupsTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionPeople;
use OCA\OpenRegister\Files\Service\TextExtraction\PersonDetectionLookups;
use OCA\OpenRegister\Kernel\Contracts\CapacityPolicy;
use OCA\OpenRegister\Kernel\Contracts\Files\RedactionSettingsInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Tests the person register and capacity lookups for detected persons.
 */
class PersonDetectionLookupsTest extends TestCase {

	/**
	 * Build the lookups without a person register or an officials directory.
	 *
	 * @param RedactionSettingsInterface|null $settings The redaction settings, when configured.
	 *
	 * @return PersonDetectionLookups
	 */
	private function lookups(?RedactionSettingsInterface $settings=null): PersonDetectionLookups {
		return new PersonDetectionLookups(fileSettings: $settings, people: new EntityRecognitionPeople(), logger: new NullLogger());
	}//end lookups()

	/**
	 * No capacity is looked up when the chunk detected no person.
	 *
	 * @return void
	 */
	public function testNoCapacityRunWithoutAPerson(): void {
		$this->assertNull($this->lookups()->capacityRun(detectedEntities: [['type' => 'EMAIL']]));
	}//end testNoCapacityRunWithoutAPerson()

	/**
	 * A person without settings gets the default policy and an empty officials list.
	 *
	 * @return void
	 */
	public function testCapacityRunForAPersonWithoutSettings(): void {
		$run = $this->lookups()->capacityRun(detectedEntities: [['type' => 'PERSON']]);

		$this->assertInstanceOf(CapacityPolicy::class, $run['policy']);
		$this->assertSame([], $run['officials']);
	}//end testCapacityRunForAPersonWithoutSettings()

	/**
	 * A role word in the context sets the person's capacity; a non-person is left alone.
	 *
	 * @return void
	 */
	public function testSuggestCapacityReadsTheRoleWordForAPersonOnly(): void {
		$lookups = $this->lookups();
		$run     = $lookups->capacityRun(detectedEntities: [['type' => 'PERSON']]);

		$person = new EntityRelation();
		$lookups->suggestCapacity(
			relation: $person,
			detected: ['type' => 'PERSON', 'value' => 'A. Jansen'],
			context: 'burgemeester A. Jansen opende de raad',
			capacity: $run
		);
		$this->assertSame(CapacityPolicy::PUBLIC_OFFICE, $person->getCapacity());

		$other = new EntityRelation();
		$lookups->suggestCapacity(
			relation: $other,
			detected: ['type' => 'EMAIL', 'value' => 'a@b.nl'],
			context: 'burgemeester',
			capacity: $run
		);
		$this->assertNull($other->getCapacity());
	}//end testSuggestCapacityReadsTheRoleWordForAPersonOnly()

	/**
	 * Without a person register or a person in the chunk the register run is "not configured".
	 *
	 * @return void
	 */
	public function testRegisterRunIsNotConfiguredWithoutARegister(): void {
		$run = $this->lookups()->registerRun(detectedEntities: [['type' => 'PERSON']]);

		$this->assertSame(\OCA\OpenRegister\Service\Anonymisation\PersonRegisterRun::notConfigured()->summary(), $run->summary());
	}//end testRegisterRunIsNotConfiguredWithoutARegister()

}//end class
