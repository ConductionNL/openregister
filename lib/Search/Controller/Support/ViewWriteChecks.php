<?php

/**
 * ViewWriteChecks
 *
 * The checks a saved-view write passes before it is stored.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Controller
 * @package   OCA\OpenRegister\Search\Controller\Support
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\Core\ReachedView;
use OCA\OpenRegister\Kernel\Contracts\Core\ViewerReachInterface;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Judges a view write: the body, the share list, the fields the caller owns and the recipients.
 *
 * @spec openspec/specs/saved-search-views/spec.md
 */
final class ViewWriteChecks {
	/**
	 * The view properties a write may name; refuseForbiddenViewFields() judges only these.
	 *
	 * @var list<string>
	 */
	private const VIEW_FIELDS = [
		'name',
		'description',
		'owner',
		'isPublic',
		'isDefault',
		'query',
		'presentation',
		'alert',
		'sharedWith',
	];

	/**
	 * Constructor.
	 *
	 * @param ViewerReachInterface   $viewers   Who is asking, and how far they reach over views.
	 * @param ViewResponsesInterface $responses The refusal answers.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	public function __construct(
		private readonly ViewerReachInterface $viewers,
		private readonly ViewResponsesInterface $responses,
	) {
	}//end __construct()

	/**
	 * Refuse a share list that names a group that does not exist, or is malformed.
	 *
	 * Absent `sharedWith` is not refused: it leaves the shares as they are.
	 *
	 * @param array $data The request body.
	 *
	 * @return JSONResponse|null A 400 naming the findings, or null when the shares may be stored.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	public function refuseInvalidShares(array $data): ?JSONResponse {
		if (array_key_exists('sharedWith', $data) === false) {
			return null;
		}

		$findings = $this->viewers->shareFindings(sharedWith: $data['sharedWith']);
		if ($findings === []) {
			return null;
		}

		return $this->responses->invalidShares(findings: $findings);
	}//end refuseInvalidShares()

	/**
	 * Refuse a write without its required field, or with a share list that cannot be stored.
	 *
	 * @param ViewPatch $write The request body.
	 *
	 * @return JSONResponse|null The 400, or null when the write may proceed.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	public function refuseInvalidWrite(ViewPatch $write): ?JSONResponse {
		$missing = $write->missingField();
		if ($missing !== null) {
			return new JSONResponse(data: ['error' => $missing], statusCode: 400);
		}

		return $this->refuseInvalidShares(data: $write->data);
	}//end refuseInvalidWrite()

	/**
	 * Refuse an update that changes fields this caller does not own.
	 *
	 * Answers a response to RETURN, or null when the update may proceed. The refusal
	 * NAMES the fields, because a member needs to know which field was refused.
	 *
	 * Only fields whose VALUE changes are judged: the edit screen sends the whole view.
	 *
	 * @param ViewPatch $write  The stored view and the request body.
	 * @param string    $userId The caller.
	 *
	 * @return JSONResponse|null The refusal, or null when allowed.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	public function refuseForbiddenViewFields(ViewPatch $write, string $userId): ?JSONResponse {
		// Only keys that name a view property are judged, so a `_limit` or
		// routing key on the body cannot refuse an update a member may make.
		$fields = array_intersect_key($write->data, array_flip(self::VIEW_FIELDS));

		$refused = $this->viewers->refusedFields(
			reached: $this->reachedBy(write: $write, userId: $userId),
			update: $fields
		);

		if ($refused === []) {
			return null;
		}

		return $this->responses->forbiddenFields(refused: $refused);
	}//end refuseForbiddenViewFields()

	/**
	 * Assert the caller may name the recipients of the body as a patch writes it.
	 *
	 * @param ViewPatch $write  The stored view and the request body.
	 * @param string    $userId The caller.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	public function assertMayNameRecipientsOf(ViewPatch $write, string $userId): void {
		$this->viewers->assertMayNameRecipients(
			reached: $this->reachedBy(write: $write, userId: $userId),
			data: $write->data
		);
	}//end assertMayNameRecipientsOf()

	/**
	 * Assert the caller may name the recipients of a full update (an absent `isPublic` is false).
	 *
	 * @param ViewPatch $update The stored view and the request body.
	 * @param string    $userId The caller.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	public function assertUpdateRecipients(ViewPatch $update, string $userId): void {
		$this->viewers->assertMayNameRecipients(
			reached: $this->reachedBy(write: $update, userId: $userId),
			data: ($update->data + ['isPublic' => false])
		);
	}//end assertUpdateRecipients()

	/**
	 * The stored view as this caller reaches it.
	 *
	 * @param ViewPatch $write  The stored view and the request body.
	 * @param string    $userId The caller.
	 *
	 * @return ReachedView The view and the caller's reach.
	 */
	private function reachedBy(ViewPatch $write, string $userId): ReachedView {
		return new ReachedView(view: $write->view->jsonSerialize(), reach: $this->viewers->reachOf(userId: $userId));
	}//end reachedBy()
}//end class
