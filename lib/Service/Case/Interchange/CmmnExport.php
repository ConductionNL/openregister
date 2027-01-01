<?php

/**
 * OpenRegister CmmnExport
 *
 * Writes a case plan as a CMMN 1.1 document, for interchange only.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Case\Interchange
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

namespace OCA\OpenRegister\Service\Case\Interchange;

use DOMDocument;
use DOMElement;

/**
 * A case plan (stages, human and process tasks, milestones) as CMMN 1.1 XML.
 *
 * The plan is the one `CasePlanService::getPlan()` returns: flat items with
 * `id`, `parentItemId`, `position`, `key`, `type`, `name`, `description`,
 * `required`, `discretionary`, `repetition` and criteria. Each item becomes a
 * plan item definition in its parent stage plus a plan item, or a
 * discretionary item in the stage's planning table when it is discretionary.
 * Required and repeatable items carry a `requiredRule` / `repetitionRule`.
 *
 * Entry and exit criteria are written in the system's own vocabulary
 * (events and if-parts), which has no CMMN sentry equivalent; they ride in
 * `extensionElements` so nothing is dropped. CMMN is never read back here:
 * interchange out only, and never an execution semantic.
 *
 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-a-case-types-plan-exports-to-cmmn-11-xml-req-dmnx-003
 */
final class CmmnExport {

	/**
	 * The CMMN 1.1 model namespace.
	 *
	 * @var string
	 */
	public const NS_CMMN = 'http://www.omg.org/spec/CMMN/20151109/MODEL';

	/**
	 * The namespace of the criteria copy in `extensionElements`.
	 *
	 * @var string
	 */
	public const NS_EXTENSION = 'https://www.openregister.app/schema/cmmn/1.0';

	/**
	 * The CMMN document for one plan.
	 *
	 * @param array<string, mixed> $plan The plan: objectUuid and items.
	 * @param string               $name The case's name, the anchoring object's uuid when empty.
	 *
	 * @return string The CMMN 1.1 XML.
	 *
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-a-case-types-plan-exports-to-cmmn-11-xml-req-dmnx-003
	 */
	public function export(array $plan, string $name=''): string {
		$anchor = (string)($plan['objectUuid'] ?? 'plan');
		if (trim($name) === '') {
			$name = $anchor;
		}

		$model  = $this->planModel(anchor: $anchor, name: $name);
		$writer = new CmmnPlanWriter(items: (array)($plan['items'] ?? []));
		$writer->writeStage(stage: $model, children: $writer->childrenOf(parent: null));

		return (string)$model->ownerDocument?->saveXML();
	}//end export()

	/**
	 * The empty case plan model of a new document: definitions, its case and the case's plan model.
	 *
	 * @param string $anchor The anchoring object's uuid, or 'plan'.
	 * @param string $name   The case's name.
	 *
	 * @return DOMElement The casePlanModel, in its document.
	 */
	private function planModel(string $anchor, string $name): DOMElement {
		$root = $this->definitions(anchor: $anchor, name: $name);

		$case = CmmnPlanWriter::element(name: 'case', parent: $root);
		$case->setAttribute('id', CmmnPlanWriter::identifier(value: 'case-' . $anchor));
		$case->setAttribute('name', $name);

		$model = CmmnPlanWriter::element(name: 'casePlanModel', parent: $case);
		$model->setAttribute('id', CmmnPlanWriter::identifier(value: 'plan-' . $anchor));
		$model->setAttribute('name', $name);

		return $model;
	}//end planModel()

	/**
	 * The definitions element of a new CMMN document.
	 *
	 * @param string $anchor The anchoring object's uuid, or 'plan'.
	 * @param string $name   The case's name.
	 *
	 * @return DOMElement The root element, appended to its document.
	 */
	private function definitions(string $anchor, string $name): DOMElement {
		$doc = new DOMDocument(version: '1.0', encoding: 'UTF-8');
		$doc->formatOutput = true;

		$root = $doc->createElementNS(self::NS_CMMN, 'definitions');
		$root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:openregister', self::NS_EXTENSION);
		$root->setAttribute('id', CmmnPlanWriter::identifier(value: 'definitions-' . $anchor));
		$root->setAttribute('name', $name);
		$root->setAttribute('targetNamespace', self::NS_EXTENSION . '/' . rawurlencode($anchor));
		$doc->appendChild($root);

		return $root;
	}//end definitions()
}//end class
