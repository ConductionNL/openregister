<?php

/**
 * OpenRegister Draft Link Preview
 *
 * What a draft preview link shows: the draft it holds, and the live object with the draft on top.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-a-draft-can-be-previewed-on-an-outside-site-through-an-expiring-link
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Db\DraftVersion;
use OCA\OpenRegister\Db\DraftVersionMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\DraftPreviewInterface;

/**
 * The preview-link side of drafts, split from {@see DraftService}: a preview link is a
 * principal that already holds its draft, so nothing here checks a caller.
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-a-draft-can-be-previewed-on-an-outside-site-through-an-expiring-link
 */
final class DraftLinkPreview implements DraftPreviewInterface {

	/**
	 * Constructor.
	 *
	 * @param DraftVersionMapper $drafts The draft store.
	 */
	public function __construct(
		private readonly DraftVersionMapper $drafts,
	) {
	}//end __construct()

	/**
	 * A copy of the live object carrying the merged data; never saved.
	 *
	 * @param ObjectEntity $object The live object.
	 * @param DraftVersion $draft  The draft.
	 *
	 * @return ObjectEntity The copy.
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-a-draft-can-be-previewed-on-an-outside-site-through-an-expiring-link
	 */
	public function mergedCopy(ObjectEntity $object, DraftVersion $draft): ObjectEntity {
		$copy = clone $object;
		$copy->setObject((new DraftLiveData(object: $object))->merged(delta: ($draft->getDelta() ?? [])));

		return $copy;
	}//end mergedCopy()

	/**
	 * One draft by its own uuid, with no caller check.
	 *
	 * Only for a principal that already holds the draft by other means: a
	 * preview link, minted by someone who could see the draft, is that principal.
	 *
	 * @param string $uuid The draft's uuid.
	 *
	 * @return DraftVersion|null The draft, or null when it is gone.
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-a-draft-can-be-previewed-on-an-outside-site-through-an-expiring-link
	 */
	public function heldByLink(string $uuid): ?DraftVersion {
		$uuid = trim($uuid);
		if ($uuid === '') {
			return null;
		}

		return $this->drafts->findByUuid(uuid: $uuid);
	}//end heldByLink()

	/**
	 * The draft a preview link holds, as the link needs to mark it.
	 *
	 * @param string $draftUuid The draft's own uuid.
	 *
	 * @return array{objectUuid: string, key: string, name: string}|null The draft, or null when it is gone.
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-a-draft-can-be-previewed-on-an-outside-site-through-an-expiring-link
	 */
	#[\Override]
	public function previewedDraft(string $draftUuid): ?array {
		$draft = $this->heldByLink(uuid: $draftUuid);
		if ($draft === null) {
			return null;
		}

		return [
			'objectUuid' => (string) $draft->getObjectUuid(),
			'key'        => (string) $draft->getDraftKey(),
			'name'       => (string) $draft->getName(),
		];
	}//end previewedDraft()

	/**
	 * A copy of the live object carrying the draft's merged data; never saved.
	 *
	 * @param ObjectEntityInterface $object    The live object.
	 * @param string                $draftUuid The draft's own uuid.
	 *
	 * @return ObjectEntityInterface|null The copy, or null when the draft is gone or the object is not a stored one.
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-a-draft-can-be-previewed-on-an-outside-site-through-an-expiring-link
	 */
	#[\Override]
	public function previewCopy(ObjectEntityInterface $object, string $draftUuid): ?ObjectEntityInterface {
		$draft = $this->heldByLink(uuid: $draftUuid);
		if ($draft === null || $object instanceof ObjectEntity === false) {
			return null;
		}

		return $this->mergedCopy(object: $object, draft: $draft);
	}//end previewCopy()
}//end class
