<script lang="ts">
  import Chip from './Chip.svelte';
  import ActivityIcon from './ActivityIcon.svelte';
  import Icon from './Icon.svelte';
  import type { Row } from './viewmodel';
  import { t } from '../strings';

  let { rows, selected, path = false, readonly = false, onselect, onmove }: {
    rows: Row[]; selected: string; path?: boolean; readonly?: boolean;
    onselect: (key: string) => void; onmove?: (key: string, by: number) => void;
  } = $props();
</script>

<ol class="lf-list" class:lf-list--path={path}>
  {#each rows as row, i (row.key)}
    <li class="lf-list__item" style:--depth={row.depth}>
      <button type="button" class="lf-row" class:lf-row--selected={row.key === selected} aria-current={row.key === selected ? 'true' : undefined}
        data-key={row.key} onclick={() => onselect(row.key)}>
        <span class="lf-row__icon"><ActivityIcon icon={row.icon} fallback={row.kind} /></span>
        <span class="lf-row__main">
          <span class="lf-row__name" class:lf-row__name--section={row.kind !== 'cm'}>{row.name}</span>
          {#if row.status !== 'open'}<span class="lf-row__chip"><Chip status={row.status} words={row.words} /></span>
          {:else if row.note}<span class="lf-row__note">{row.note}</span>{/if}
        </span>
      </button>
      {#if path && onmove && !readonly}
        <span class="lf-row__move">
          <button type="button" class="lf-iconbtn" aria-label={t('ui:moveup', row.name)} disabled={i === 0} onclick={() => onmove(row.key, -1)}><Icon name="up" /></button>
          <button type="button" class="lf-iconbtn" aria-label={t('ui:movedown', row.name)} disabled={i === rows.length - 1} onclick={() => onmove(row.key, 1)}><Icon name="down" /></button>
        </span>
      {/if}
    </li>
  {/each}
</ol>

<style>
  .lf-list { list-style: none; margin: 0; padding: 4px 0; }
  .lf-list__item { position: relative; display: flex; align-items: stretch; }
  .lf-row {
    flex: 1; min-width: 0; display: grid; grid-template-columns: 20px minmax(0, 1fr); align-items: center; gap: 8px;
    min-height: var(--lf-row); padding: 6px 12px 6px calc(12px + var(--depth) * 20px); border: 0; border-left: 2px solid transparent;
    background: transparent; color: var(--lf-text); text-align: left; font: inherit; cursor: pointer;
    transition: background var(--lf-motion);
  }
  .lf-row:hover { background: #f1f3f5; }
  .lf-row:focus-visible { outline: 2px solid var(--lf-accent); outline-offset: -2px; }
  .lf-row--selected { background: var(--lf-accent-soft); border-left-color: var(--lf-accent); }
  .lf-row__icon { color: var(--lf-muted); display: flex; justify-content: center; }
  .lf-row__main { display: flex; flex-direction: column; min-width: 0; }
  .lf-row__name { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .lf-row__name--section { font-weight: 600; }
  .lf-row__note { font-size: 12px; color: var(--lf-muted); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .lf-row__chip { display: flex; min-width: 0; margin-top: 2px; }
  .lf-list--path .lf-row { padding-right: 4px; }
  .lf-row__move { display: flex; flex-direction: column; justify-content: center; padding-right: 6px; }
</style>
