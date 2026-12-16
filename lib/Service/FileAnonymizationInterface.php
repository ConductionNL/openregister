<?php

/**
 * FileAnonymizationInterface: document anonymization of FileService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Kernel\Contracts\StructurePreservation;
use OCA\OpenRegister\Service\File\DocumentAnonymization;
use OCP\Files\Node;

/**
 * Anonymizing a document, and what the last run left behind, preserved and verified.
 *
 * A role of {@see FileServiceInterface}, which extends it.
 */
interface FileAnonymizationInterface {

	/**
	 * Anonymize a document by replacing detected entities (DELEGATED to DocumentProcessingHandler).
	 *
	 * This is a convenience method that creates replacement mappings
	 * from entity detection results and applies them to a document.
	 *
	 * @param Node                  $node         The file node to anonymize.
	 * @param DocumentAnonymization $anonymization The entities, the placeholder scope and the PDF structure option.
	 *
	 * @throws \Exception If anonymization fails.
	 *
	 * @return Node The anonymized file node.
	 *
	 * @spec exclude One-line delegation to DocumentProcessingHandler::anonymizeDocument; no facade-owned logic.
	 */
	public function anonymizeDocument(Node $node, DocumentAnonymization $anonymization): Node;

	/**
	 * Residual entities from the most recent anonymizeDocument() call.
	 *
	 * Best-effort policy: the anonymised file is produced even when some entity
	 * text could not be removed (e.g. ExApp NER over-capture across table
	 * cells); these records describe what remains so the caller can warn the
	 * operator. Empty when the last run fully redacted everything.
	 *
	 * @return array<int, array{text: string, type: string, id: string}> Residual records.
	 *
	 * @spec exclude One-line delegation to DocumentProcessingHandler::getLastResidualEntities.
	 */
	public function getLastResidualEntities(): array;

	/**
	 * The `structurePreservation` result block from the most recent PDF
	 * redaction (best-effort accessibility-structure preservation).
	 *
	 * @return StructurePreservation|null The result block, or null when the
	 *                                    last redaction did not take the PDF
	 *                                    branch.
	 *
	 * @spec exclude One-line delegation to DocumentProcessingHandler::getLastStructurePreservation.
	 */
	public function getLastStructurePreservation(): ?StructurePreservation;

	/**
	 * The irreversibility verdict of the copy the most recent anonymizeDocument() call wrote.
	 *
	 * @return array<string, mixed>|null The verdict, or null when no copy was verified.
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-release-safeguards/tasks.md#task-1.2
	 */
	public function getLastVerification(): ?array;
}//end interface
