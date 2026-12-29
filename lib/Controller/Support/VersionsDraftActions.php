<?php

/**
 * OpenRegister VersionsController draft actions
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

use InvalidArgumentException;
use OCA\OpenRegister\Db\DraftVersion;
use OCA\OpenRegister\Kernel\Contracts\Value\NewDraft;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * List, create, read, update and discard the drafts of an object the caller may reach.
 *
 * @spec openspec/changes/archive/2026-11-30-records-draft-versions
 */
final class VersionsDraftActions {
	/**
	 * Name what the actions work with.
	 *
	 * @param VersionsControllerServices $services Drafts, promotion and preview links.
	 * @param IRequest                   $request  The request the changes come from.
	 */
	public function __construct(
		private readonly VersionsControllerServices $services,
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * The drafts of the object the caller may see, as listed.
	 *
	 * @param VersionsTarget $target The object, schema and caller.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-11-30-records-draft-versions
	 */
	public function visible(VersionsTarget $target): JSONResponse {
		$drafts = $this->services->drafts->visibleDrafts(access: $target->access());

		return new JSONResponse(['results' => array_map([self::class, 'summary'], $drafts)]);
	}//end visible()

	/**
	 * Create a draft on the object from the request's key, name and changes.
	 *
	 * @param VersionsTarget $target The object, schema and caller.
	 *
	 * @return JSONResponse 201 with the draft; 403 without the right to change the object; 422 for a bad or taken key.
	 *
	 * @spec openspec/changes/archive/2026-11-30-records-draft-versions
	 */
	public function create(VersionsTarget $target): JSONResponse {
		if ($this->services->drafts->mayCreate(access: $target->access()) === false) {
			return new JSONResponse(
				['error' => 'Creating a draft needs the right to change this object.'],
				Http::STATUS_FORBIDDEN
			);
		}

		try {
			$draft = $this->services->drafts->create(object: $target->object, new: $this->newDraft(actor: $target->caller));
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_UNPROCESSABLE_ENTITY);
		}

		return new JSONResponse(self::summary(draft: $draft), Http::STATUS_CREATED);
	}//end create()

	/**
	 * The object with the draft applied, marked with the draft key the route names.
	 *
	 * @param DraftTarget $found The draft and its object.
	 * @param string      $key   The draft key from the route.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-11-30-records-draft-versions
	 */
	public function show(DraftTarget $found, string $key): JSONResponse {
		$object = $found->target->object;
		$self   = ['@self' => ['id' => (string)$object->getUuid(), '_version' => $key]];

		return new JSONResponse($this->services->drafts->merged(object: $object, draft: $found->draft) + $self);
	}//end show()

	/**
	 * Save the request's changes into the draft.
	 *
	 * @param DraftTarget $found The draft and its object.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-11-30-records-draft-versions
	 */
	public function update(DraftTarget $found): JSONResponse {
		$saved = $this->services->drafts->update(draft: $found->draft, access: $found->target->access(), changes: $this->changes());

		return new JSONResponse(self::summary(draft: $saved));
	}//end update()

	/**
	 * Discard the draft.
	 *
	 * @param DraftTarget $found The draft and its object.
	 *
	 * @return JSONResponse 204.
	 *
	 * @spec openspec/changes/archive/2026-11-30-records-draft-versions
	 */
	public function discard(DraftTarget $found): JSONResponse {
		$this->services->drafts->discard(draft: $found->draft, access: $found->target->access());

		return new JSONResponse(null, Http::STATUS_NO_CONTENT);
	}//end discard()

	/**
	 * The draft the request asks to create: its key, name and changed fields.
	 *
	 * @param string $actor The user making the draft.
	 *
	 * @return NewDraft
	 */
	private function newDraft(string $actor): NewDraft {
		return new NewDraft(
			key: (string)$this->request->getParam('key', ''),
			name: (string)$this->request->getParam('name', ''),
			changes: $this->changes(),
			actor: $actor
		);
	}//end newDraft()

	/**
	 * The changed fields the request carries in `object`.
	 *
	 * @return array<string, mixed>
	 */
	private function changes(): array {
		$changes = $this->request->getParam('object');
		if (is_array($changes) === false) {
			return [];
		}

		return $changes;
	}//end changes()

	/**
	 * A draft as listed: no delta, only what identifies it and the names of the fields it changes.
	 *
	 * @param DraftVersion $draft The draft.
	 *
	 * @return array<string, mixed>
	 */
	private static function summary(DraftVersion $draft): array {
		return [
			'key' => $draft->getDraftKey(),
			'name' => $draft->getName(),
			'createdBy' => $draft->getCreatedBy(),
			'baseVersion' => $draft->getBaseVersion(),
			'created' => $draft->getCreated()?->format('c'),
			'updated' => $draft->getUpdated()?->format('c'),
			'changedFields' => array_map('strval', array_keys($draft->getDelta() ?? [])),
		];
	}//end summary()
}//end class
