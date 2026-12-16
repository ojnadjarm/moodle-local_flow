<script lang="ts">
  import Icon from './Icon.svelte';
  import type { ModIcon } from '../model/types';

  let { icon, fallback = 'cm', size = 20 }: { icon: ModIcon | null | undefined; fallback?: string; size?: number } = $props();
</script>

{#if icon}
  <span class="lf-modicon activity-icon activityiconcontainer {icon.purpose}" class:isbranded={icon.branded} style:--lf-modicon="{size}px"
    title={icon.title}><img src={icon.url} class={icon.iconclass} alt="" /></span>
{:else}
  <Icon name={fallback} />
{/if}

<style>
  .lf-modicon {
    flex: none; display: inline-flex; width: var(--lf-modicon); height: var(--lf-modicon);
    max-width: var(--lf-modicon); max-height: var(--lf-modicon); margin: 0; vertical-align: middle;
  }
  .lf-modicon img { display: block; width: 100%; height: 100%; margin: 0; }
</style>
