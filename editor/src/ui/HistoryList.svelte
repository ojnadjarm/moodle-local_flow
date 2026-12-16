<script lang="ts">
  import type { Revision } from '../model/types';
  import { t } from '../strings';

  let { history }: { history: Revision[] } = $props();
  const when = (time: number): string =>
    new Date(time * 1000).toLocaleString(undefined, { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
</script>

{#if !history.length}
  <p class="lf-empty lf-empty--flush">{t('ui:historyempty')}</p>
{:else}
  <ol class="lf-history">
    {#each history as item (item.id)}
      <li class="lf-history__item" class:lf-history__item--undone={item.undone}>
        <span class="lf-history__summary">{item.summary}</span>
        <span class="lf-help">{when(item.time)}{#if item.undone} · {t('ui:undonelabel')}{/if}</span>
      </li>
    {/each}
  </ol>
{/if}
