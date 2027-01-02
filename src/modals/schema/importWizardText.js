/**
 * The sentences of the schema import wizard, kept out of the component so
 * they can be tested without mounting: the licence line of the target step
 * and the count line of the result step.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
 */
import { translate as t } from '@nextcloud/l10n'

/**
 * The licence of the preview, else of the provider, when it names one.
 *
 * @param {object|null} preview The preview.
 * @param {object|null} provider The provider.
 * @return {object|null} The licence, or null.
 */
function namedLicence(preview, provider) {
	const license = preview?.license || provider?.license
	return license && (license.spdx || license.name) ? license : null
}

/**
 * Who the licence credits: its attribution, its holder, the provider, or "the source".
 *
 * @param {object} license The licence.
 * @param {object|null} provider The provider.
 * @return {string} The holder.
 */
function licenceHolder(license, provider) {
	return license.attribution || license.holder || provider?.title || t('openregister', 'the source')
}

/**
 * The licence sentence on the target step, or '' without a named licence.
 *
 * @param {object|null} preview The preview.
 * @param {object|null} provider The provider.
 * @return {string} The sentence.
 */
export function licenceSentence(preview, provider) {
	const license = namedLicence(preview, provider)
	if (license === null) {
		return ''
	}
	return t(
		'openregister',
		'Licensed {licence} by {holder}. The licence and attribution are stored with the schema.',
		{ licence: license.spdx || license.name, holder: licenceHolder(license, provider) },
	)
}

/**
 * The count-in, count-out line of the result step.
 *
 * @param {object|null} result The import result.
 * @return {string} The line.
 */
export function resultLine(result) {
	const counts = result || {}
	const size = (list) => (list || []).length
	return t(
		'openregister',
		'{requested} requested, {created} created, {skipped} skipped, {dropped} dropped',
		{
			requested: counts.requested ?? 0,
			created: size(counts.created),
			skipped: size(counts.skipped),
			dropped: size(counts.dropped),
		},
	)
}
