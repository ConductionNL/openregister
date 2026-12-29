<?php

/**
 * OpenRegister Form Submitter
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Form
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Form;

use OCA\OpenRegister\Service\Object\DraftOwner;
use OCP\IUser;

/**
 * Who a submit is by and where it lands: the subject, the form scope, the draft and its owner.
 *
 * @spec openspec/specs/form-destination/spec.md#requirement-a-submit-must-create-the-destination-in-one-request-and-return-its-reference
 */
final readonly class FormSubmitter {

	/**
	 * Bundle the submitter.
	 *
	 * @param IUser|null      $subject The signed-in subject; null for anonymous.
	 * @param string          $scope   The form id the key and upload tokens belong to.
	 * @param string|null     $draftId The draft saved into or left, or null.
	 * @param DraftOwner|null $owner   The draft's asserted owner; null takes the subject.
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-a-submit-must-create-the-destination-in-one-request-and-return-its-reference
	 */
	public function __construct(
		public ?IUser $subject = null,
		public string $scope = '',
		public ?string $draftId = null,
		public ?DraftOwner $owner = null,
	) {
	}//end __construct()

	/**
	 * This submitter for another scope and draft, keeping its subject and owner.
	 *
	 * @param string      $scope   The form or journey id the key and upload tokens belong to.
	 * @param string|null $draftId The draft saved into or left, or null.
	 *
	 * @return self The rescoped submitter.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-run-must-be-resumable-without-becoming-an-oracle
	 */
	public function rescoped(string $scope, ?string $draftId): self {
		return new self(subject: $this->subject, scope: $scope, draftId: $draftId, owner: $this->owner);
	}//end rescoped()

	/**
	 * This submitter with its draft owned by `<scope>:<reference>`; without a reference, this submitter unchanged.
	 *
	 * @param string      $scope     The scope of the asserted owner.
	 * @param string|null $reference The asserted owner's reference; null asserts none.
	 *
	 * @return self The submitter with the asserted owner.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-run-must-be-resumable-without-becoming-an-oracle
	 */
	public function ownedBy(string $scope, ?string $reference): self {
		if ($reference === null) {
			return $this;
		}

		$owner = DraftOwner::scoped(scope: $scope, reference: $reference);

		return new self(subject: $this->subject, scope: $this->scope, draftId: $this->draftId, owner: $owner);
	}//end ownedBy()

	/**
	 * The owner value a scoped owner `<scope>:<reference>` is stored under.
	 *
	 * @param string $scope     The owner scope.
	 * @param string $reference The owner reference.
	 *
	 * @return string The stored owner value.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-run-must-be-resumable-without-becoming-an-oracle
	 */
	public static function scopedOwnerValue(string $scope, string $reference): string {
		return DraftOwner::scoped(scope: $scope, reference: $reference)->value();
	}//end scopedOwnerValue()

	/**
	 * Who submits, as one stable string: the signed-in user, else the asserted owner, else anonymous.
	 *
	 * @return string `user:<uid>`, `owner:<value>` or `anonymous`.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-run-must-be-resumable-without-becoming-an-oracle
	 */
	public function identity(): string {
		if ($this->subject !== null) {
			return 'user:' . $this->subject->getUID();
		}

		if ($this->owner !== null) {
			return 'owner:' . $this->owner->value();
		}

		return 'anonymous';
	}//end identity()
}//end class
