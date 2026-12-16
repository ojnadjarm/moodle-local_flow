<script lang="ts">
  import Icon from './Icon.svelte';
  import type { Status } from './viewmodel';

  let { status, words }: { status: Status; words: string } = $props();
  const icons: Record<Status, string> = {
    open: 'open', opens: 'calendar', locked: 'lock', custom: 'custom', broken: 'warn', needsupdate: 'warn', conflict: 'warn', issue: 'warn',
    hidden: 'eye',
  };
</script>

<span class="lf-chip lf-chip--{status}" title={words}>
  <Icon name={icons[status]} size={12} />
  <span class="lf-chip__text">{words}</span>
</span>

<style>
  .lf-chip {
    display: inline-flex; align-items: center; gap: 4px; max-width: 100%;
    padding: 1px 7px; border: 1px solid var(--lf-line); border-radius: 999px;
    font-size: 12px; line-height: 18px; color: var(--lf-muted); background: var(--lf-bg); white-space: nowrap;
  }
  .lf-chip__text { overflow: hidden; text-overflow: ellipsis; }
  .lf-chip--locked, .lf-chip--opens { color: var(--lf-text); }
  .lf-chip--custom { border-style: dashed; }
  .lf-chip--needsupdate, .lf-chip--conflict { color: var(--lf-warn); border-color: #e7c983; background: #fff9eb; }
  .lf-chip--issue, .lf-chip--broken { color: var(--lf-danger); border-color: #f0b7ba; background: #fff5f5; }
</style>
