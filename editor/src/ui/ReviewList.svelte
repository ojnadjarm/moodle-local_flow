<script lang="ts">
  import ActivityIcon from './ActivityIcon.svelte';
  import type { Loaded, PlannedWrite, Scope } from '../model/types';
  import { iconOf } from './viewmodel';
  import { t } from '../strings';

  let { writes, scope, loaded, turningoff }: { writes: PlannedWrite[]; scope: Scope; loaded: Loaded; turningoff: boolean } = $props();

  const groups = $derived.by(() => {
    if (scope !== 'path') return [{ name: '', writes }];
    const by = new Map<number, PlannedWrite[]>();
    for (const w of writes) by.set(w.courseid, [...(by.get(w.courseid) ?? []), w]);
    return [...by].map(([id, list]) => ({ name: loaded.courses?.find((c) => c.id === id)?.name ?? '', writes: list }));
  });
  const lose = $derived(writes.reduce((n, w) => n + (w.conflict || w.refused ? 0 : w.lose), 0));
  const count = $derived(writes.filter((w) => !w.conflict && !w.refused).length);
</script>

{#if turningoff}
  <p class="lf-note lf-note--flush">{t('ui:turnoff')}</p>
{:else if !writes.length}
  <p class="lf-empty lf-empty--flush">{t('ui:nochanges')}</p>
{:else}
  <p class="lf-review__sum">
    <strong>{t(count === 1 ? 'ui:reviewone' : 'ui:reviewcount', count)}</strong>
    {#if lose}<span class="lf-review__lose">{t('ui:lose', lose)}</span>{/if}
  </p>
  {#each groups as group (group.name)}
    {#if group.name}<h3 class="lf-review__group">{group.name}</h3>{/if}
    <ul class="lf-changes">
      {#each group.writes as w (w.kind + w.targetid)}
        <li class="lf-change" class:lf-change--skip={w.conflict || w.refused}>
          <p class="lf-change__label">
            {#if w.kind === 'availability_cm' || w.kind === 'cm_completion'}<ActivityIcon icon={iconOf(loaded, `cm:${w.targetid}`)} size={18} />{/if}{w.label}
          </p>
          <dl class="lf-change__diff">
            <dt>{t('ui:now')}</dt><dd>{w.now}</dd>
            <dt>{t('ui:willbe')}</dt><dd>{w.after}</dd>
          </dl>
          {#if w.conflict}
            <p class="lf-change__warn">{t('ui:conflictskip')}</p>
          {:else if w.refused}
            <p class="lf-change__warn">{w.refused}</p>
          {:else}
            {#if w.lose}<p class="lf-review__lose">{t(w.sampled ? 'ui:losesampled' : 'ui:lose', w.lose)}</p>{/if}
            {#if w.gain}<p class="lf-help">{t(w.sampled ? 'ui:gainsampled' : 'ui:gain', w.gain)}</p>{/if}
          {/if}
        </li>
      {/each}
    </ul>
  {/each}
{/if}
