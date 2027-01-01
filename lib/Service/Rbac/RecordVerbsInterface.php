<?php

/**
 * The canonical verbs that act on a record itself, and the app that owns them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

/**
 * The first half of PermissionCatalogueInterface::CANONICAL: the verbs on one record or one schema's records.
 *
 * `destroy` is a second, narrower right than `delete`: deleting puts an object in the trash, where it can
 * come back, and destroying ends it (`delete-window-and-recorded-destruction`, task 8.5, decision D10).
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
interface RecordVerbsInterface {

	/**
	 * The app that owns the canonical verbs.
	 *
	 * @var string
	 */
	public const CORE_APP = 'openregister';

	/**
	 * The record verbs, with the sentence each one is offered by.
	 *
	 * @var array<string, string>
	 */
	public const RECORD_VERBS = [
		'read' => 'Open one object and read its contents.',
		'create' => 'Add a new object to the schema.',
		'update' => 'Change an object that already exists.',
		'delete' => 'Remove an object.',
		'destroy' => 'End a deleted object for good, before its recovery window closes.',
		'list' => 'See the objects of a schema as a list, with totals and facets.',
	];
}//end interface
