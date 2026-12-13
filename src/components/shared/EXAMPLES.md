# Shared Components - Usage Examples

This document provides examples of how to use the shared components in different Conduction Nextcloud apps.

## Table of Contents

1. [OpenRegister](#openregister)
2. [OpenConnector](#openconnector)
3. [OpenCatalogi](#opencatalogi)

---

## OpenRegister

### Version Information Example

```vue
<!-- src/views/settings/Settings.vue -->
<template>
  <div id="openregister_settings" class="section">
    <h2>{{ t('openregister', 'OpenRegister Settings') }}</h2>

    <!-- Version Information -->
    <VersionInfoCard
      :app-name="settingsStore.versionInfo.appName || 'Open Register'"
      :app-version="settingsStore.versionInfo.appVersion || 'Unknown'"
      :loading="settingsStore.loadingVersionInfo"
      title="Version Information"
      description="Information about the current OpenRegister installation"
    />

    <!-- Other sections... -->
  </div>
</template>

<script>
import VersionInfoCard from '../../components/shared/VersionInfoCard.vue'
import { useSettingsStore } from '../../store/settings.js'

export default {
  name: 'Settings',
  components: {
    VersionInfoCard,
  },
  computed: {
    settingsStore() {
      return useSettingsStore()
    },
  },
}
</script>
```

### Settings Section Example

```vue
<!-- src/views/settings/sections/RbacConfiguration.vue -->
<template>
  <SettingsSection
    name="Access Control"
    description="Configure role-based access control"
    :loading="loading"
    :error="error"
    :error-message="errorMessage"
    :on-retry="loadData">

    <!-- Your settings content -->
    <div class="rbac-settings">
      <!-- ... -->
    </div>
  </SettingsSection>
</template>

<script>
import SettingsSection from '../../components/shared/SettingsSection.vue'
import { NcButton } from '@nextcloud/vue'

export default {
  name: 'RbacConfiguration',
  components: {
    SettingsSection,
    NcButton,
  },
  // ...
}
</script>
```

---

## OpenConnector

### Version Information Example

```vue
<!-- openconnector/src/views/Settings.vue -->
<template>
  <div id="openconnector_settings" class="section">
    <h2>{{ t('openconnector', 'OpenConnector Settings') }}</h2>

    <!-- Version Information -->
    <VersionInfoCard
      app-name="Open Connector"
      :app-version="version"
      :loading="loadingVersion"
      :additional-items="additionalVersionInfo"
      title="Version Information"
      description="Information about the current OpenConnector installation"
    />
  </div>
</template>

<script>
import VersionInfoCard from '../components/shared/VersionInfoCard.vue'

export default {
  name: 'Settings',
  components: {
    VersionInfoCard,
  },
  data() {
    return {
      version: '1.0.5',
      loadingVersion: false,
      additionalVersionInfo: [
        { label: 'API Version', value: 'v2' },
        { label: 'Endpoints', value: '156' },
      ],
    }
  },
}
</script>
```

### Connector Settings Section Example

```vue
<!-- openconnector/src/views/sections/EndpointsConfiguration.vue -->
<template>
  <SettingsSection
    name="Endpoints Configuration"
    description="Manage API endpoints and connections"
    :loading="loading"
    :empty="endpoints.length === 0"
    empty-message="No endpoints configured yet. Add your first endpoint to get started.">
    
    <template #actions>
      <NcButton type="primary" @click="addEndpoint">
        <template #icon>
          <Plus :size="20" />
        </template>
        Add Endpoint
      </NcButton>
      
      <NcActions>
        <NcActionButton @click="importEndpoints">
          <template #icon>
            <Import :size="20" />
          </template>
          Import from File
        </NcActionButton>
        <NcActionButton @click="exportEndpoints">
          <template #icon>
            <Export :size="20" />
          </template>
          Export to File
        </NcActionButton>
      </NcActions>
    </template>

    <div class="endpoints-list">
      <!-- Endpoints list -->
    </div>
  </SettingsSection>
</template>

<script>
import SettingsSection from '../../components/shared/SettingsSection.vue'
import { NcButton, NcActions, NcActionButton } from '@nextcloud/vue'
import Plus from 'vue-material-design-icons/Plus.vue'
import Import from 'vue-material-design-icons/Import.vue'
import Export from 'vue-material-design-icons/Export.vue'

export default {
  name: 'EndpointsConfiguration',
  components: {
    SettingsSection,
    NcButton,
    NcActions,
    NcActionButton,
    Plus,
    Import,
    Export,
  },
  // ...
}
</script>
```

---

## OpenCatalogi

### Version Information Example

```vue
<!-- opencatalogi/src/views/Settings.vue -->
<template>
  <div id="opencatalogi_settings" class="section">
    <h2>{{ t('opencatalogi', 'OpenCatalogi Settings') }}</h2>

    <!-- Version Information with extra cards -->
    <VersionInfoCard
      app-name="Open Catalogi"
      :app-version="catalogiVersion"
      :loading="loadingVersion">
      
      <!-- Add catalog statistics as additional card -->
      <template #extra-cards>
        <div class="version-card">
          <h4>📊 Catalog Statistics</h4>
          <div class="version-details">
            <div class="version-item">
              <span class="version-label">Total Catalogs:</span>
              <span class="version-value">{{ catalogCount }}</span>
            </div>
            <div class="version-item">
              <span class="version-label">Total Publications:</span>
              <span class="version-value">{{ publicationCount }}</span>
            </div>
          </div>
        </div>
      </template>
    </VersionInfoCard>
  </div>
</template>

<script>
import VersionInfoCard from '../components/shared/VersionInfoCard.vue'

export default {
  name: 'Settings',
  components: {
    VersionInfoCard,
  },
  data() {
    return {
      catalogiVersion: '2.1.0',
      loadingVersion: false,
      catalogCount: 42,
      publicationCount: 1337,
    }
  },
}
</script>
```

---

## Tips and Best Practices

### 1. Loading States

Always provide feedback when data is loading:

```vue
<VersionInfoCard
  :loading="loading"
  app-name="My App"
  :app-version="version"
/>
```

### 2. Error Handling

Use the built-in error state with retry:

```vue
<SettingsSection
  :error="error"
  :error-message="errorMsg"
  :on-retry="retryLoad"
>
  <!-- content -->
</SettingsSection>
```

### 3. Empty States

Provide helpful empty states:

```vue
<SettingsSection
  :empty="items.length === 0"
  empty-message="No items found. Click 'Add Item' to get started."
>
  <template #empty>
    <!-- Custom empty state -->
  </template>
</SettingsSection>
```

### 4. Consistent Styling

Use Nextcloud CSS variables for consistency:

```css
color: var(--color-main-text);
background: var(--color-background-hover);
border: 1px solid var(--color-border);
border-radius: var(--border-radius-large);
```

### 5. Responsive Design

Components are responsive by default, but test on mobile devices.

---

## Migration Checklist

When migrating an existing settings page to use these components:

- [ ] Copy `components/shared/` directory to your app
- [ ] Import `VersionInfoCard` in Settings.vue
- [ ] Replace version block with `<VersionInfoCard>`
- [ ] Remove old version styles
- [ ] Import `SettingsSection` in section components
- [ ] Wrap settings sections with `<SettingsSection>`
- [ ] Move action buttons to `#actions` slot
- [ ] Test on desktop and mobile
- [ ] Update documentation
- [ ] Check for linter errors

---

## Support

For questions or issues:
- Email: info@conduction.nl
- Documentation: https://www.conduction.nl

