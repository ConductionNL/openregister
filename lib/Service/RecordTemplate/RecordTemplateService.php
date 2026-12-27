<?php

/**
 * OpenRegister RecordTemplateService
 *
 * Who may use, change and delete a record template, and the checks a template
 * passes before it is stored.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\RecordTemplate
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/record-templates/spec.md#requirement-a-user-can-save-and-share-a-named-record-template
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\RecordTemplate;

use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Db\RecordTemplate;
use OCA\OpenRegister\Exception\RecordTemplateRefused;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ViewerReach;
use OCA\OpenRegister\Kernel\Contracts\Core\ViewerReachInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ViewShareRulesInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use Throwable;

/**
 * Lists, stores, changes and deletes record templates for one caller.
 *
 * USE NEEDS CREATE RIGHTS. A template is a way to start a record, so a caller
 * who may not create in its schema is not offered it, even when it is public
 * or shared with their group: the list leaves it out and a direct read answers
 * 404, never "it exists but you may not". CHANGE NEEDS OWNERSHIP: only the
 * owner or an administrator changes or deletes one (design D-4); a group share
 * is a way in to USE it, not to edit it.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Thirteen: the store, the schema read, the
 * create-rights check, the share rules and their refusals; each is one question this class asks.
 *
 * @spec openspec/specs/record-templates/spec.md#requirement-a-user-can-save-and-share-a-named-record-template
 */
class RecordTemplateService implements RecordTemplateStoreInterface {

	/**
	 * Checks and applies the writable fields.
	 *
	 * @var RecordTemplateInput
	 */
	private readonly RecordTemplateInput $input;

	/**
	 * Create rights per caller and schema, for this request.
	 *
	 * @var array<string, bool>
	 */
	private array $mayCreate = [];

	/**
	 * Constructor.
	 *
	 * @param RecordTemplateCollaborators $store       The template rows, the schema lookups and the log.
	 * @param PermissionCheckInterface    $permissions Answers whether a caller may create in a schema.
	 * @param ViewerReachInterface        $viewers     Validates shares against existing groups.
	 * @param ViewShareRulesInterface     $shares      Reads the shares the way a saved view does.
	 *
	 * @spec openspec/specs/record-templates/spec.md#requirement-a-user-can-save-and-share-a-named-record-template
	 */
	public function __construct(
		private readonly RecordTemplateCollaborators $store,
		private readonly PermissionCheckInterface $permissions,
		private readonly ViewerReachInterface $viewers,
		private readonly ViewShareRulesInterface $shares,
	) {
		$this->input = new RecordTemplateInput(shareFindings: $this->viewers->shareFindings(...));
	}//end __construct()

	/**
	 * The templates the caller may use, each with the access they hold on it.
	 *
	 * @param ViewerReach         $reach   The caller.
	 * @param TemplateListOptions $options Only templates for this register id and this schema id, where set.
	 *
	 * @return RecordTemplate[] The usable templates.
	 *
	 * @spec openspec/specs/record-templates/spec.md#requirement-a-user-can-save-and-share-a-named-record-template
	 */
	#[\Override]
	public function listFor(ViewerReach $reach, TemplateListOptions $options=new TemplateListOptions()): array {
		$scope      = ListQuery::unbounded(filters: ['register' => $options->register, 'schema' => $options->schema]);
		$candidates = $this->store->mapper->findCandidates(userId: $reach->userId, query: $scope);

		return array_values(array_filter($candidates, fn (RecordTemplate $template): bool => $this->resolveUse(template: $template, reach: $reach)));
	}//end listFor()

	/**
	 * One template the caller may use.
	 *
	 * @param string      $uuid  The template uuid.
	 * @param ViewerReach $reach The caller.
	 *
	 * @return RecordTemplate The template, with the caller's access.
	 *
	 * @throws RecordTemplateRefused 404 when it is absent or the caller may not use it.
	 *
	 * @spec openspec/specs/record-templates/spec.md#requirement-a-user-can-save-and-share-a-named-record-template
	 */
	#[\Override]
	public function get(string $uuid, ViewerReach $reach): RecordTemplate {
		$template = $this->find(uuid: $uuid);
		if ($this->resolveUse(template: $template, reach: $reach) === false) {
			throw new RecordTemplateRefused(status: 404, message: 'No such record template.');
		}

		return $template;
	}//end get()

	/**
	 * Store a new template owned by the caller.
	 *
	 * @param array<string, mixed> $data  `{name, description?, register, schema, values?, isPublic?, sharedWith?}`.
	 * @param ViewerReach          $reach The caller.
	 *
	 * @return RecordTemplate The stored template.
	 *
	 * @throws RecordTemplateRefused 400 when the input is unusable, 403 when the caller may not create in the schema.
	 *
	 * @spec openspec/specs/record-templates/spec.md#requirement-a-user-can-save-and-share-a-named-record-template
	 */
	#[\Override]
	public function create(array $data, ViewerReach $reach): RecordTemplate {
		$fields = $this->input->validated(data: $data, partial: false);
		$this->assertMayCreate(schema: (string)$fields['schema'], reach: $reach);

		$template = new RecordTemplate();
		$this->input->apply(template: $template, fields: $fields);
		$template->setOwner($reach->userId);

		$stored = $this->store->mapper->insert(entity: $template);
		$stored->setAccess(ViewShareRulesInterface::ACCESS_OWNER);

		return $stored;
	}//end create()

	/**
	 * Change a template the caller owns, or any template for an administrator.
	 *
	 * @param TemplateChange $change The template uuid, the fields to set and whether only those are set (PATCH) or all (PUT).
	 * @param ViewerReach    $reach  The caller.
	 *
	 * @return RecordTemplate The stored template.
	 *
	 * @throws RecordTemplateRefused 404, 403 or 400.
	 *
	 * @spec openspec/specs/record-templates/spec.md#requirement-a-user-can-save-and-share-a-named-record-template
	 */
	#[\Override]
	public function change(TemplateChange $change, ViewerReach $reach): RecordTemplate {
		$template = $this->administered(uuid: $change->uuid, reach: $reach);
		$fields = $this->input->validated(data: $change->data, partial: $change->partial);
		if (isset($fields['schema']) === true && $fields['schema'] !== $template->getSchema()) {
			$this->assertMayCreate(schema: (string)$fields['schema'], reach: $reach);
		}

		$this->input->apply(template: $template, fields: $fields);
		$stored = $this->store->mapper->update(entity: $template);
		$this->resolveUse(template: $stored, reach: $reach);

		return $stored;
	}//end change()

	/**
	 * Delete a template the caller owns, or any template for an administrator.
	 *
	 * @param string      $uuid  The template uuid.
	 * @param ViewerReach $reach The caller.
	 *
	 * @return void
	 *
	 * @throws RecordTemplateRefused 404 or 403.
	 *
	 * @spec openspec/specs/record-templates/spec.md#requirement-a-user-can-save-and-share-a-named-record-template
	 */
	#[\Override]
	public function delete(string $uuid, ViewerReach $reach): void {
		$this->store->mapper->delete(entity: $this->administered(uuid: $uuid, reach: $reach));
	}//end delete()

	/**
	 * Whether the caller may use the template; sets their access when they may.
	 *
	 * @param RecordTemplate $template The template.
	 * @param ViewerReach    $reach    The caller.
	 *
	 * @return bool True when they may use it.
	 */
	private function resolveUse(RecordTemplate $template, ViewerReach $reach): bool {
		$access = $this->shares->accessOf(view: $template->jsonSerialize(), reach: $reach);
		if ($access === null && $reach->isAdmin === true) {
			$access = ViewShareRulesInterface::ACCESS_WRITE;
		}

		if ($access === null || $this->mayCreateIn(schema: (string)$template->getSchema(), reach: $reach) === false) {
			return false;
		}

		$template->setAccess($access);

		return true;
	}//end resolveUse()

	/**
	 * The template, when the caller may change it.
	 *
	 * @param string      $uuid  The template uuid.
	 * @param ViewerReach $reach The caller.
	 *
	 * @return RecordTemplate The template.
	 *
	 * @throws RecordTemplateRefused 404 when they may not even use it, 403 when they may use but not change it.
	 */
	private function administered(string $uuid, ViewerReach $reach): RecordTemplate {
		$template = $this->get(uuid: $uuid, reach: $reach);
		if ($this->shares->mayAdministerAs(view: $template->jsonSerialize(), reach: $reach) === false) {
			throw new RecordTemplateRefused(status: 403, message: 'Only the owner or an administrator may change this record template.');
		}

		return $template;
	}//end administered()

	/**
	 * The stored template.
	 *
	 * @param string $uuid The template uuid.
	 *
	 * @return RecordTemplate The template.
	 *
	 * @throws RecordTemplateRefused 404 when it is absent.
	 */
	private function find(string $uuid): RecordTemplate {
		try {
			return $this->store->mapper->findByUuid(uuid: $uuid);
		} catch (DoesNotExistException $e) {
			throw new RecordTemplateRefused(status: 404, message: 'No such record template.');
		}
	}//end find()

	/**
	 * Refuse a caller who may not create in the schema.
	 *
	 * @param string      $schema The schema id.
	 * @param ViewerReach $reach  The caller.
	 *
	 * @return void
	 *
	 * @throws RecordTemplateRefused 403 when they may not create there.
	 */
	private function assertMayCreate(string $schema, ViewerReach $reach): void {
		if ($this->mayCreateIn(schema: $schema, reach: $reach) === false) {
			throw new RecordTemplateRefused(status: 403, message: 'You may not create records in this schema, so you may not keep a template for it.');
		}
	}//end assertMayCreate()

	/**
	 * Whether the caller may create records in the schema.
	 *
	 * A schema that cannot be read is no right to create: the template is then
	 * left out, never offered on a guess.
	 *
	 * @param string      $schema The schema id.
	 * @param ViewerReach $reach  The caller.
	 *
	 * @return bool True when they may.
	 */
	private function mayCreateIn(string $schema, ViewerReach $reach): bool {
		if ($schema === '') {
			return false;
		}

		$key = $reach->userId . '|' . $schema;
		if (array_key_exists($key, $this->mayCreate) === false) {
			$this->mayCreate[$key] = $this->askCreateRight(schema: $schema, reach: $reach);
		}

		return $this->mayCreate[$key];
	}//end mayCreateIn()

	/**
	 * Ask the permission handler whether the caller may create records in the schema.
	 *
	 * A schema that no longer exists answers no without a warning; any other
	 * failure answers no and is logged, so a template is never offered on a guess.
	 *
	 * @param string      $schema The schema id.
	 * @param ViewerReach $reach  The caller.
	 *
	 * @return bool True when they may.
	 */
	private function askCreateRight(string $schema, ViewerReach $reach): bool {
		try {
			$ask = new PermissionAsk(schema: $this->store->schemas->find(id: $schema, _rbac: false), action: 'create');
			return $this->permissions->hasPermission(ask: $ask->askedBy(userId: $reach->userId, objectOwner: null));
		} catch (DoesNotExistException $e) {
			return false;
		} catch (Throwable $e) {
			$this->store->logger->warning(
				'[RecordTemplateService] Could not read create rights; the template is not offered.',
				['schema' => $schema, 'exception' => $e->getMessage()]
			);
			return false;
		}
	}//end askCreateRight()
}//end class
