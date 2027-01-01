<?php

/**
 * The save path applies the draft rules: setSelfMetadata() stores the status the policy allows.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/form-destination/spec.md#requirement-an-object-must-be-able-to-carry-the-explicit-lifecycle-status-draft
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\SaveObject\SelfSubmission;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Service\Object\DraftStatusPolicy;
use OCA\OpenRegister\Service\Object\SaveObject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Asserted from the caller, so the policy cannot be a guard with no call site.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\SaveObject::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SaveLookups::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SaveCallFrame::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SaveCallStack::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferenceStrictness::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferenceEvents::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferenceExistence::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferenceRefusals::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferenceFilterGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferenceValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferencePropertyRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferenceText::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\RegisterReferenceLookup::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftStatusPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ValidationException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\FolderBind::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SelfSubmission::class)]
class SaveObjectDraftStatusTest extends TestCase {

	/**
	 * Call the private setSelfMetadata() on a SaveObject built without its many collaborators.
	 *
	 * @param array<string, mixed> $selfData The @self payload.
	 */
	private function apply(ObjectEntity $entity, array $selfData): void {
		$save = (new ReflectionClass(SaveObject::class))->newInstanceWithoutConstructor();
		$method = new \ReflectionMethod(SaveObject::class, 'setSelfMetadata');
		$method->invoke($save, $entity, new SelfSubmission(selfData: $selfData));
	}//end apply()

	protected function setUp(): void {
		DraftStatusPolicy::resetPromotions();
	}//end setUp()

	/**
	 * A create asking for draft stores draft.
	 */
	public function testACreateAskingForDraftStoresDraft(): void {
		$entity = new ObjectEntity();
		$entity->setUuid('u');

		$this->apply(entity: $entity, selfData: ['status' => 'draft']);

		$this->assertSame('draft', $entity->getStatus());
	}//end testACreateAskingForDraftStoresDraft()

	/**
	 * An ordinary update of a draft keeps it a draft; leaving it without the submit is refused.
	 *
	 * @spec openspec/specs/form-destination/spec.md#scenario-a-plain-save-still-cannot-leave-draft
	 */
	public function testAnUpdateKeepsTheDraftAndCannotLeaveIt(): void {
		$entity = new ObjectEntity();
		$entity->setId(3);
		$entity->setUuid('u');
		$entity->setStatus('draft');

		$this->apply(entity: $entity, selfData: []);
		$this->assertSame('draft', $entity->getStatus());

		try {
			$this->apply(entity: $entity, selfData: ['status' => 'active']);
			$this->fail('A plain save left draft.');
		} catch (ValidationException) {
			// Refused, as it must be.
		}

		$this->assertSame('draft', $entity->getStatus(), 'the refused save leaves the object a draft');
	}//end testAnUpdateKeepsTheDraftAndCannotLeaveIt()
}//end class
