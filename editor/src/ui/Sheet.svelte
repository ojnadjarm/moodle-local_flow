<script lang="ts">
  import type { Snippet } from 'svelte';
  import Icon from './Icon.svelte';
  import { t } from '../strings';

  let { title, onclose, children, footer }: { title: string; onclose: () => void; children: Snippet; footer?: Snippet } = $props();
  let heading = $state<HTMLHeadingElement>();

  $effect(() => { heading?.focus(); });
</script>

<!-- svelte-ignore a11y_click_events_have_key_events, a11y_no_static_element_interactions -->
<div class="lf-scrim" onclick={onclose}></div>
<div class="lf-sheet" role="dialog" aria-modal="true" aria-labelledby="lf-sheet-title" tabindex="-1"
  onkeydown={(e) => { if (e.key === 'Escape') { e.stopPropagation(); onclose(); } }}>
  <header class="lf-sheet__head">
    <h2 class="lf-sheet__title" id="lf-sheet-title" tabindex="-1" bind:this={heading}>{title}</h2>
    <button type="button" class="lf-iconbtn" aria-label={t('ui:close')} onclick={onclose}><Icon name="x" /></button>
  </header>
  <div class="lf-sheet__body">{@render children()}</div>
  {#if footer}<footer class="lf-sheet__foot">{@render footer()}</footer>{/if}
</div>
