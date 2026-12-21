<?php

/**
 * OpenRegister draft preview link
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;


use DateTime;
use InvalidArgumentException;
use OCA\OpenRegister\Db\AccessLink;
use OCA\OpenRegister\Db\Schema\PreviewUrlTemplate;
use OCA\OpenRegister\Service\Sharing\AccessLinkServiceInterface;
use OCA\OpenRegister\Service\Sharing\AccessLinkTerms;
use OCA\OpenRegister\Service\Sharing\LinkMintRequest;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Mints a draft's read-only preview link and fills the schema's preview URL.
 *
 * @spec openspec/changes/archive/2026-11-30-records-draft-versions
 */
final class DraftPreviewLink {
	/**
	 * How long a preview link lives when the request names no expiry.
	 *
	 * @var string
	 */
	private const PREVIEW_LIFETIME = '+24 hours';

	/**
	 * Constructor.
	 *
	 * @param AccessLinkServiceInterface $links Mints the link.
	 *
	 * @spec openspec/changes/archive/2026-11-30-records-draft-versions
	 */
	public function __construct(
		private readonly AccessLinkServiceInterface $links,
	) {
	}//end __construct()

	/**
	 * Mint the draft's preview link and fill the schema's preview URL.
	 *
	 * @param DraftTarget $found     The draft and its object.
	 * @param string      $expiresAt The requested expiry; empty for the default lifetime.
	 *
	 * @return JSONResponse 201 with the link; 400 for an unusable expiry.
	 *
	 * @spec openspec/changes/archive/2026-11-30-records-draft-versions
	 */
	public function answer(DraftTarget $found, string $expiresAt): JSONResponse {
		try {
			$link = $this->links->mint($this->previewRequest(found: $found, expiresAt: $expiresAt));
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		$link['previewUrl'] = $this->previewUrl(found: $found, token: (string)($link['anchor'] ?? ''));

		return new JSONResponse($link, Http::STATUS_CREATED);
	}//end answer()

	/**
	 * The read-only link a preview mints: this draft, expiring at `expiresAt` or after the default lifetime.
	 *
	 * @param DraftTarget $found     The draft and its object.
	 * @param string      $expiresAt The requested expiry; empty for the default lifetime.
	 *
	 * @return LinkMintRequest
	 */
	private function previewRequest(DraftTarget $found, string $expiresAt): LinkMintRequest {
		$expiresAt = trim($expiresAt);
		if ($expiresAt === '') {
			$expiresAt = (new DateTime(self::PREVIEW_LIFETIME))->format(DateTime::ATOM);
		}

		$draft = $found->draft;
		$label = 'Preview ' . (string)$draft->getDraftKey();

		return new LinkMintRequest(
			minter: $found->target->caller,
			subjectType: AccessLink::SUBJECT_OBJECT_DRAFT,
			subjectId: (string)$draft->getUuid(),
			terms: new AccessLinkTerms(capabilities: [AccessLink::CAP_READ], expiresAt: $expiresAt, label: $label)
		);
	}//end previewRequest()

	/**
	 * The schema's preview URL filled for this draft and link, or null when the schema declares none.
	 *
	 * @param DraftTarget $found The draft and its object.
	 * @param string      $token The minted link's anchor.
	 *
	 * @return string|null
	 */
	private function previewUrl(DraftTarget $found, string $token): ?string {
		$template = $found->target->schema->getPreviewUrl();
		if ($template === null) {
			return null;
		}

		return PreviewUrlTemplate::fill(
			template: $template,
			uuid: (string)$found->target->object->getUuid(),
			version: (string)$found->draft->getDraftKey(),
			token: $token
		);
	}//end previewUrl()
}//end class
