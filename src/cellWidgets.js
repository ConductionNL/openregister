/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * OpenRegister's own cell widgets, handed to CnAppRoot as `cellWidgets`.
 * A manifest column names one as `columns[].widget`; nc-vue's built-in
 * widgets (`badge`, `link`, …) need no entry here.
 *
 * @spec openspec/changes/declarative-pages-own-gap-1/specs/openregister-app-manifest/spec.md
 */

import { defineAsyncComponent, markRaw } from 'vue'

export default {
	organisationQuota: markRaw(defineAsyncComponent(() => import('./components/organisation/OrganisationQuotaCell.vue'))),
}
