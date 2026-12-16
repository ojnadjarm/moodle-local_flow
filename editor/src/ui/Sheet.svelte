<script lang="ts">
  import type { Snippet } from 'svelte';
  import Icon from './Icon.svelte';
  import { t } from '../strings';

  let { title, onclose, children, footer, kicker = '', icon, card = false }: {
    title: string; onclose: () => void; children: Snippet; footer?: Snippet; kicker?: string; icon?: Snippet; card?: boolean;
  } = $props();
  let heading = $state<HTMLHeadingElement>();
  let box = $state<HTMLDivElement>();

  $effect(() => {
    const opener = document.activeElement as HTMLElement | null;
    heading?.focus();
    return () => opener?.focus?.();
  });

  const onkeydown = (e: KeyboardEvent): void => {
    if (e.key === 'Escape') { e.stopPropagation(); (document.activeElement as HTMLElement | null)?.blur(); onclose(); return; }
    if (e.key !== 'Tab' || !box) return;
    const focusable = [...box.querySelectorAll<HTMLElement>('button:not([disabled]), a[href], input:not([disabled]), select:not([disabled]), [tabindex="0"]')];
    const first = focusable[0];
    const last = focusable[focusable.length - 1];
    if (!first || !last) return;
    if (e.shiftKey && (document.activeElement === first || document.activeElement === heading)) { e.preventDefault(); last.focus(); }
    else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
  };
</script>

<!-- svelte-ignore a11y_click_events_have_key_events, a11y_no_static_element_interactions -->
<div class="lf-scrim" onclick={onclose}></div>
<div class="lf-sheet" class:lf-sheet--card={card} role="dialog" aria-modal="true" aria-labelledby="lf-sheet-title" tabindex="-1" bind:this={box} {onkeydown}>
  <header class="lf-sheet__head">
    <div class="lf-sheet__titles">
      {#if kicker}<p class="lf-kicker">{kicker}</p>{/if}
      <h2 class="lf-sheet__title" id="lf-sheet-title" tabindex="-1" bind:this={heading}>{@render icon?.()}{title}</h2>
    </div>
    <button type="button" class="lf-iconbtn" aria-label={t('ui:close')} onclick={onclose}><Icon name="x" /></button>
  </header>
  <div class="lf-sheet__body">{@render children()}</div>
  {#if footer}<footer class="lf-sheet__foot">{@render footer()}</footer>{/if}
</div>
