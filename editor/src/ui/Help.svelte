<script lang="ts">
  import QuickStarts from './QuickStarts.svelte';
  import type { QuickStart } from '../model/quickstarts';
  import { t } from '../strings';

  let { path, readonly, fresh, onpick }: { path: boolean; readonly: boolean; fresh: boolean; onpick: (start: QuickStart) => void } = $props();
  const steps = $derived(path
    ? ['ui:help:path', 'ui:help:save', 'ui:help:keys', 'ui:help:pathkeys']
    : ['ui:help:pick', 'ui:order:none', 'ui:order:order', 'ui:help:sections', 'ui:help:map', 'ui:help:save', 'ui:help:keys', 'ui:help:back']);
</script>

{#if !path && !readonly}
  <QuickStarts {onpick} />
  {#if !fresh}<p class="lf-help lf-helpsheet__note">{t('ui:help:replaces')}</p>{/if}
{/if}
<section class="lf-helpsheet" aria-labelledby="lf-howto-title">
  <h3 class="lf-kicker" id="lf-howto-title">{t('ui:help:howto')}</h3>
  <ul class="lf-helpsheet__list">
    {#each steps as key (key)}<li>{t(key)}</li>{/each}
  </ul>
</section>
