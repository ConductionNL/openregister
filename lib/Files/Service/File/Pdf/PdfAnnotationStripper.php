<?php

/**
 * PdfAnnotationStripper
 *
 * Strips one page for {@see PdfPayloadStripper}: annotations go except form
 * field widgets, which keep their appearance but lose /AA and a JavaScript
 * /A; the page's own /AA goes too. Every removal is counted on the pass.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Files\Service\File\Pdf
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File\Pdf;

use ddn\sapp\PDFObject;
use ddn\sapp\pdfvalue\PDFValueList;

/**
 * Strips a page's annotations and actions, keeping disarmed form field widgets.
 */
final class PdfAnnotationStripper {

	/**
	 * Build the stripper.
	 *
	 * @param PdfValueReader $values Reads values out of the document.
	 */
	public function __construct(
		private readonly PdfValueReader $values = new PdfValueReader(),
	) {
	}//end __construct()

	/**
	 * Strip one page: non-widget annotations go, widgets lose their actions, /AA goes.
	 *
	 * @param PdfStripPass $pass The pass.
	 * @param PDFObject    $page The page.
	 *
	 * @return void
	 */
	public function stripPage(PdfStripPass $pass, PDFObject $page): void {
		$value   = $page->get_value();
		$changed = $pass->dropAdditionalActions(value: $value);
		if (isset($value['Annots']) === true) {
			$this->stripAnnotations(pass: $pass, value: $value);
			$changed = true;
		}

		if ($changed === true) {
			$pass->doc->add_object(pdf_object: $page);
		}

	}//end stripPage()

	/**
	 * Remove a page's annotations except form field widgets, which are disarmed and kept.
	 *
	 * @param PdfStripPass $pass  The pass.
	 * @param mixed        $value The page dictionary, changed in place; it carries /Annots.
	 *
	 * @return void
	 */
	private function stripAnnotations(PdfStripPass $pass, mixed $value): void {
		$widgets = $this->keptWidgets(pass: $pass, annots: $value['Annots']);
		if ($widgets === []) {
			unset($value['Annots']);
			return;
		}

		$value['Annots'] = new PDFValueList(array_map(static fn (int $oid): string => $oid . ' 0 R', $widgets));
	}//end stripAnnotations()

	/**
	 * Disarm the form field widgets among a page's annotations and count the others as removed.
	 *
	 * @param PdfStripPass $pass   The pass.
	 * @param mixed        $annots The page's /Annots value.
	 *
	 * @return array<int, int> The object ids of the widgets kept.
	 */
	private function keptWidgets(PdfStripPass $pass, mixed $annots): array {
		$widgets = [];
		foreach ($this->values->references(value: $annots) as $oid) {
			$annotation = $pass->doc->get_object($oid);
			if ($annotation instanceof PDFObject && $this->isWidget(annotation: $annotation) === true) {
				$this->disarmWidget(pass: $pass, widget: $annotation);
				$widgets[] = $oid;
				continue;
			}

			$pass->count(kind: 'annotationsRemoved');
		}

		return $widgets;
	}//end keptWidgets()

	/**
	 * Whether an annotation object is a form field widget.
	 *
	 * @param PDFObject $annotation The annotation object.
	 *
	 * @return bool
	 */
	private function isWidget(PDFObject $annotation): bool {
		return $this->values->name(value: $annotation->get_value()['Subtype'] ?? null) === 'Widget';
	}//end isWidget()

	/**
	 * A form field widget keeps its appearance but loses /AA and a JavaScript /A.
	 *
	 * @param PdfStripPass $pass   The pass.
	 * @param PDFObject    $widget The widget annotation.
	 *
	 * @return void
	 */
	private function disarmWidget(PdfStripPass $pass, PDFObject $widget): void {
		$value        = $widget->get_value();
		$actions      = $pass->dropAdditionalActions(value: $value);
		$javaScript   = $this->dropJavaScriptAction(pass: $pass, value: $value);
		if ($actions === true || $javaScript === true) {
			$pass->doc->add_object(pdf_object: $widget);
		}

	}//end disarmWidget()

	/**
	 * Remove a JavaScript /A action, counting it; any other action stays.
	 *
	 * @param PdfStripPass $pass  The pass.
	 * @param mixed        $value The annotation dictionary, changed in place.
	 *
	 * @return bool Whether the action was removed.
	 */
	private function dropJavaScriptAction(PdfStripPass $pass, mixed $value): bool {
		if (isset($value['A']) === false) {
			return false;
		}

		[$action] = $this->values->dictionary(doc: $pass->doc, value: $value['A']);
		if ($action === null || $this->values->name(value: $action['S'] ?? null) !== 'JavaScript') {
			return false;
		}

		unset($value['A']);
		$pass->count(kind: 'javascriptRemoved');
		return true;
	}//end dropJavaScriptAction()
}//end class
