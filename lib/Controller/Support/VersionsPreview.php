<?php

/**
 * OpenRegister VersionsController draft preview
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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

namespace OCA\OpenRegister\Controller\Support;

use DateTime;
use InvalidArgumentException;
use OCA\OpenRegister\Db\AccessLink;
use OCA\OpenRegister\Db\Schema\PreviewUrlTemplate;
use OCA\OpenRegister\Kernel\Contracts\Value\AccessLinkTerms;
use OCA\OpenRegister\Service\Sharing\LinkMintRequest;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Mint the read-only, expiring link that previews a draft on an outside site.
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-a-draft-can-be-previewed-on-an-outside-site-through-an-expiring-link
 */
final class VersionsPreview {
	/**
	 * How long a preview link lives when the request names no expiry.
	 *
	 * @var string
	 */
	private const PREVIEW_LIFETIME = '+24 hours';

	/**
	 * Name what the preview works with.
	 *
	 * @param VersionsControllerServices $services Drafts, promotion and preview links.
	 * @param IRequest                   $request  The request the expiry comes from.
	 */
	public function __construct(
		private readonly VersionsControllerServices $services,
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * Mint the draft's preview link and fill the schema's preview URL.
	 *
	 * @param DraftTarget $found The draft and its object.
	 *
	 * @return JSONResponse 201 with the link; 400 for an unusable expiry.
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-a-draft-can-be-previewed-on-an-outside-site-through-an-expiring-link
	 */
	public function preview(DraftTarget $found): JSONResponse {
		try {
			$link = $this->services->links->mint($this->previewRequest(found: $found));
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		$link['previewUrl'] = self::previewUrl(found: $found, token: (string)($link['anchor'] ?? ''));

		return new JSONResponse($link, Http::STATUS_CREATED);
	}//end preview()

	/**
	 * The read-only link a preview mints: this draft, expiring at `expiresAt` or after the default lifetime.
	 *
	 * @param DraftTarget $found The draft and its object.
	 *
	 * @return LinkMintRequest
	 */
	private function previewRequest(DraftTarget $found): LinkMintRequest {
		$expiresAt = trim((string)$this->request->getParam('expiresAt', ''));
		if ($expiresAt === '') {
			$expiresAt = (new DateTime(self::PREVIEW_LIFETIME))->format(DateTime::ATOM);
		}

		$draft = $found->draft;

		return new LinkMintRequest(
			minter: $found->target->caller,
			subjectType: AccessLink::SUBJECT_OBJECT_DRAFT,
			subjectId: (string)$draft->getUuid(),
			terms: new AccessLinkTerms(capabilities: [AccessLink::CAP_READ], expiresAt: $expiresAt, label: 'Preview ' . (string)$draft->getDraftKey())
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
	private static function previewUrl(DraftTarget $found, string $token): ?string {
		$template = $found->target->schema->getPreviewUrl();
		if ($template === null) {
			return null;
		}

		return PreviewUrlTemplate::fill(
			template: $template,
			values: [
				'uuid'    => (string)$found->target->object->getUuid(),
				'version' => (string)$found->draft->getDraftKey(),
				'token'   => $token,
			]
		);
	}//end previewUrl()
}//end class
