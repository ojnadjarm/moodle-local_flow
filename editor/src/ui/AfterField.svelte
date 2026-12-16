<script lang="ts">
  import ActivityIcon from './ActivityIcon.svelte';
  import Icon from './Icon.svelte';
  import type { Command } from '../model/commands';
  import type { Gate, GateMode, Loaded, Step } from '../model/types';
  import { stepKey } from '../model/types';
  import { sourceKey } from '../model/graph';
  import { iconOf, nameOf } from './viewmodel';
  import { t } from '../strings';

  let { loaded, step, choices, path, readonly, dispatch }: {
    loaded: Loaded; step: Step; choices: { key: string; name: string }[]; path: boolean; readonly: boolean; dispatch: (c: Command) => void;
  } = $props();

  const key = $derived(stepKey(step));
  const after = $derived(step.gates.map((g, i) => ({ g, i })).filter(({ g }) => g.type === 'after'));
  const used = $derived(new Set(after.flatMap(({ g }) => (g.sources ?? []).map(sourceKey))));
  const emptySection = (g: Gate): string => {
    const source = g.sources?.length === 1 && g.sources[0]?.kind === 'section' ? g.sources[0] : undefined;
    if (!source || loaded.targets?.some((x) => x.kind === 'cm' && x.sectionid === source.id && x.tracked)) return '';
    return nameOf(loaded, sourceKey(source));
  };
  const setShow = (index: number, show: boolean): void =>
    dispatch({ type: 'gates', key, gates: step.gates.map((g, i) => (i === index ? { ...g, show } : g)) });
  const graded = (g: Gate): boolean => (g.sources ?? []).every((s) => loaded.targets?.find((x) => x.key === sourceKey(s))?.graded);

  const setMode = (index: number, mode: GateMode, min?: number): void => {
    const gates = step.gates.map((g, i) => {
      if (i !== index) return g;
      const next: Gate = { ...g, mode };
      if (mode === 'score') next.min = min ?? g.min ?? 50; else delete next.min;
      return next;
    });
    dispatch({ type: 'gates', key, gates });
  };
</script>

<fieldset class="lf-field lf-after">
  <legend>{t('ui:afterfield')}</legend>
  <p class="lf-help" id="lf-after-help-{key}">{t('ui:afterhelp')}</p>
  {#each after as { g, i } (i)}
    <div class="lf-gate">
      <span class="lf-gate__sources">
        {#each g.sources ?? [] as s (sourceKey(s))}
          <span class="lf-token">
            {#if iconOf(loaded, sourceKey(s))}<ActivityIcon icon={iconOf(loaded, sourceKey(s))} size={14} />{/if}
            {nameOf(loaded, sourceKey(s))}
            {#if !readonly}
              <button type="button" class="lf-token__x" aria-label={t('ui:remove', nameOf(loaded, sourceKey(s)))}
                onclick={() => dispatch({ type: 'disconnect', from: sourceKey(s), to: key })}><Icon name="x" size={10} /></button>
            {/if}
          </span>
        {/each}
      </span>
      {#if path}
        <span class="lf-gate__mode">{t('ui:finished')}</span>
      {:else}
        <span class="lf-gate__mode">
          <select aria-label={t('ui:afterfield')} disabled={readonly} value={g.mode} onchange={(e) => setMode(i, e.currentTarget.value as GateMode)}>
            <option value="done">{t('ui:done')}</option>
            {#if graded(g)}
              <option value="passed">{t('ui:passed')}</option>
              <option value="score">{t('ui:score')}</option>
            {/if}
          </select>
          {#if g.mode === 'score'}
            <input class="lf-num" type="number" min="0" max="100" aria-label="%" value={g.min} disabled={readonly}
              onchange={(e) => setMode(i, 'score', Number(e.currentTarget.value))} />%
          {/if}
        </span>
        {#if emptySection(g)}<p class="lf-help lf-gate__note">{t('ui:sectionempty', emptySection(g))}</p>{/if}
        <span class="lf-gate__show">
          <label for="lf-show-{key.replace(':', '-')}-{i}">{t('ui:whilelocked')}</label>
          <select id="lf-show-{key.replace(':', '-')}-{i}" disabled={readonly} value={g.show ? 'show' : 'hide'}
            onchange={(e) => setShow(i, e.currentTarget.value === 'show')}>
            <option value="show">{t('ui:whilelocked:show')}</option>
            <option value="hide">{t('ui:whilelocked:hide')}</option>
          </select>
        </span>
      {/if}
    </div>
  {/each}
  {#if !readonly}
    <select class="lf-add" aria-label={t('ui:addsource')} aria-describedby="lf-after-help-{key}"
      onchange={(e) => { const from = e.currentTarget.value; e.currentTarget.value = ''; if (from) dispatch({ type: 'connect', from, to: key }); }}>
      <option value="">{t('ui:addsource')}</option>
      {#each choices.filter((c) => !used.has(c.key)) as c (c.key)}
        <option value={c.key}>{c.name}</option>
      {/each}
    </select>
  {/if}
</fieldset>
